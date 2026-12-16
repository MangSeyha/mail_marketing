<?php

namespace App\Http\Controllers;

use App\Jobs\ImportContacts;
use App\Models\Audience;
use App\Models\ContactImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImportController extends Controller
{
    public function create(Audience $audience)
    {
        return view('imports.create', [
            'audience' => $audience,
            'imports' => $audience->imports()->take(10)->get(),
        ]);
    }

    public function upload(Request $request, Audience $audience)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:51200', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel,text/x-csv'],
        ], ['file.mimetypes' => 'Please upload a .csv file (in Excel/Sheets: File → Save as / Download → CSV).']);

        $file = $request->file('file');
        $path = $file->storeAs('imports', Str::uuid().'.csv', 'local');

        $import = ContactImport::create([
            'audience_id' => $audience->id,
            'user_id' => $request->user()->id,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'status' => 'pending',
        ]);

        return redirect()->route('imports.map', $import);
    }

    public function map(ContactImport $import)
    {
        abort_unless($import->status === 'pending', 404);

        [$headers, $sample] = $this->preview($import);

        $guesses = collect($headers)->map(fn ($h) => $this->guess((string) $h))->all();

        return view('imports.map', [
            'import' => $import,
            'audience' => $import->audience,
            'headers' => $headers,
            'sample' => $sample,
            'guesses' => $guesses,
            'tags' => $import->audience->tags()->get(),
        ]);
    }

    public function start(Request $request, ContactImport $import)
    {
        abort_unless($import->status === 'pending', 404);

        $data = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:80'],
            'tag_ids' => ['array'],
            'tag_ids.*' => ['integer'],
            'update_existing' => ['boolean'],
        ]);

        $mapping = collect($data['mapping'])->map(function ($target) {
            if (! $target) {
                return '';
            }
            if (in_array($target, ['email', 'first_name', 'last_name', 'phone', 'tags'], true)) {
                return $target;
            }
            if (str_starts_with($target, 'field:')) {
                $key = preg_replace('/[^A-Za-z0-9_]/', '_', substr($target, 6));

                return $key ? 'field:'.$key : '';
            }

            return '';
        });

        if (! $mapping->contains('email')) {
            return back()->withErrors(['mapping' => 'Map one column to “Email address”.'])->withInput();
        }

        $import->update([
            'mapping' => $mapping->all(),
            'tag_ids' => $data['tag_ids'] ?? [],
            'update_existing' => $request->boolean('update_existing'),
        ]);

        ImportContacts::dispatch($import->id);

        return redirect()->route('imports.show', $import);
    }

    public function show(ContactImport $import)
    {
        return view('imports.show', ['import' => $import, 'audience' => $import->audience]);
    }

    /** @return array{0: array<int,string>, 1: array<int,array<int,string>>} */
    private function preview(ContactImport $import): array
    {
        $handle = fopen(Storage::disk('local')->path($import->file_path), 'r');
        $first = (string) fgets($handle);
        $delims = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($delims);
        $delimiter = (string) array_key_first($delims);
        rewind($handle);

        $headers = array_map(fn ($h) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)), fgetcsv($handle, null, $delimiter) ?: []);
        $sample = [];
        while (count($sample) < 5 && ($row = fgetcsv($handle, null, $delimiter)) !== false) {
            $sample[] = $row;
        }
        fclose($handle);

        return [$headers, $sample];
    }

    private function guess(string $header): string
    {
        $h = Str::of($header)->lower()->replaceMatches('/[^a-z]/', '')->toString();

        return match (true) {
            in_array($h, ['email', 'emailaddress', 'mail', 'email1'], true) => 'email',
            in_array($h, ['firstname', 'first', 'givenname', 'fname', 'name'], true) => 'first_name',
            in_array($h, ['lastname', 'last', 'surname', 'familyname', 'lname'], true) => 'last_name',
            in_array($h, ['phone', 'phonenumber', 'mobile', 'tel', 'telephone'], true) => 'phone',
            in_array($h, ['tags', 'tag', 'labels'], true) => 'tags',
            $h === '' => '',
            default => 'field:'.(Str::limit(Str::snake(preg_replace('/[^A-Za-z0-9 ]/', '', $header)), 40, '') ?: 'column'),
        };
    }
}
