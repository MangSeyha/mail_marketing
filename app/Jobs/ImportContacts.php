<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\Tag;
use App\Services\EmailTypoChecker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use SplFileObject;
use Throwable;

/**
 * Imports a mapped CSV file into an audience.
 * mapping = [csvColumnIndex => 'email'|'first_name'|'last_name'|'phone'|'tags'|'field:<key>'|'' ]
 */
class ImportContacts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public int $importId)
    {
    }

    public function handle(): void
    {
        $import = ContactImport::find($this->importId);
        if (! $import || $import->status !== 'pending') {
            return;
        }

        $import->update(['status' => 'processing']);

        $mapping = collect($import->mapping ?? [])->filter()->all();
        $emailCol = array_search('email', $mapping, true);
        if ($emailCol === false) {
            $import->update(['status' => 'failed', 'errors' => ['No column was mapped to Email address.']]);

            return;
        }

        $file = new SplFileObject(Storage::disk('local')->path($import->file_path));
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);
        $delimiter = $this->detectDelimiter($import);
        $file->setCsvControl($delimiter);

        $counts = ['total' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0];
        $errors = [];
        $tagCache = [];
        $staticTagIds = array_map('intval', $import->tag_ids ?? []);
        $line = 0;

        try {
            foreach ($file as $row) {
                $line++;
                if ($line === 1 || ! is_array($row) || $row === [null]) {
                    continue; // header
                }

                $counts['total']++;
                $row = array_map(fn ($v) => is_string($v) ? trim($this->toUtf8($v)) : $v, $row);
                $email = mb_strtolower((string) ($row[$emailCol] ?? ''));

                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $counts['skipped']++;
                    if (count($errors) < 50) {
                        $errors[] = "Row {$line}: invalid email “".mb_substr($email, 0, 80).'”';
                    }

                    continue;
                }

                if ($suggestion = EmailTypoChecker::suggest($email)) {
                    $counts['skipped']++;
                    if (count($errors) < 50) {
                        $errors[] = "Row {$line}: “{$email}” looks mistyped (did you mean {$suggestion}?), skipped";
                    }

                    continue;
                }

                $attrs = [];
                $fields = [];
                $tagNames = [];
                foreach ($mapping as $col => $target) {
                    $value = $row[$col] ?? null;
                    if ($value === null || $value === '' || $target === 'email') {
                        continue;
                    }
                    if (in_array($target, ['first_name', 'last_name', 'phone'], true)) {
                        $attrs[$target] = mb_substr($value, 0, $target === 'phone' ? 50 : 190);
                    } elseif ($target === 'tags') {
                        $tagNames = array_merge($tagNames, array_filter(array_map('trim', preg_split('/[,;|]/', $value))));
                    } elseif (str_starts_with($target, 'field:')) {
                        $fields[substr($target, 6)] = mb_substr($value, 0, 500);
                    }
                }

                DB::transaction(function () use ($import, $email, $attrs, $fields, $tagNames, $staticTagIds, &$counts, &$tagCache) {
                    $contact = Contact::where('audience_id', $import->audience_id)->where('email', $email)->first();

                    if ($contact) {
                        if (! $import->update_existing) {
                            $counts['skipped']++;

                            return;
                        }
                        $contact->fill($attrs);
                        if ($fields) {
                            $contact->fields = array_merge($contact->fields ?? [], $fields);
                        }
                        $contact->save();
                        $counts['updated']++;
                    } else {
                        $contact = Contact::create($attrs + [
                            'audience_id' => $import->audience_id,
                            'email' => $email,
                            'fields' => $fields ?: null,
                            'status' => 'subscribed',
                            'source' => 'import',
                            'subscribed_at' => now(),
                        ]);
                        $counts['created']++;
                    }

                    $tagIds = $staticTagIds;
                    foreach ($tagNames as $name) {
                        $name = mb_substr($name, 0, 100);
                        $tagCache[$name] ??= Tag::firstOrCreate(['audience_id' => $import->audience_id, 'name' => $name])->id;
                        $tagIds[] = $tagCache[$name];
                    }
                    if ($tagIds) {
                        // Plain insert: imports do not fire "tag added" automations.
                        DB::table('contact_tag')->insertOrIgnore(array_map(fn ($id) => [
                            'contact_id' => $contact->id, 'tag_id' => $id, 'created_at' => now(),
                        ], array_unique($tagIds)));
                    }
                });

                if ($counts['total'] % 500 === 0) {
                    $import->update([
                        'total' => $counts['total'], 'created_count' => $counts['created'],
                        'updated_count' => $counts['updated'], 'skipped_count' => $counts['skipped'],
                    ]);
                }
            }

            $import->update([
                'status' => 'completed',
                'total' => $counts['total'], 'created_count' => $counts['created'],
                'updated_count' => $counts['updated'], 'skipped_count' => $counts['skipped'],
                'errors' => $errors ?: null,
            ]);
        } catch (Throwable $e) {
            $errors[] = 'Import stopped: '.$e->getMessage();
            $import->update([
                'status' => 'failed',
                'total' => $counts['total'], 'created_count' => $counts['created'],
                'updated_count' => $counts['updated'], 'skipped_count' => $counts['skipped'],
                'errors' => $errors,
            ]);

            throw $e;
        } finally {
            $file = null;
        }

        Storage::disk('local')->delete($import->file_path);
    }

    private function detectDelimiter(ContactImport $import): string
    {
        $first = (string) fgets(fopen(Storage::disk('local')->path($import->file_path), 'r'));
        $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function toUtf8(string $value): string
    {
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value); // BOM

        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }
}
