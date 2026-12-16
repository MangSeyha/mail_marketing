<?php

namespace App\Console\Commands;

use App\Models\AutomationStep;
use App\Models\Campaign;
use App\Models\Template;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Moves builder images from storage/app/public/uploads (served via the /storage symlink) to
 * public/uploads (served directly as /uploads), then rewrites the saved image URLs in
 * campaigns, templates and automation emails.
 *
 *   php artisan marketing:move-uploads --dry-run   # show what would change, change nothing
 *   php artisan marketing:move-uploads             # do it
 */
class MoveUploads extends Command
{
    protected $signature = 'marketing:move-uploads
        {--dry-run : Only report what would be moved and rewritten}
        {--keep-originals : Copy files instead of moving them}';

    protected $description = 'Move builder images from storage/app/public/uploads to public/uploads and update saved URLs';

    private const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    // Any old upload URL: absolute (any host, e.g. localhost or the live domain), protocol-relative
    // or relative. Group 1 = path below uploads/.
    private const OLD_URL = '~(?:https?:)?(?://[^/"\'\s<>()\\\\]+)?/storage/uploads/([A-Za-z0-9._\-/]+)~';

    private bool $dry = false;

    /** @var array<string, true> relative paths that exist (or will exist) in public/uploads */
    private array $available = [];

    /** @var array<string, string> missing url => where */
    private array $missing = [];

    public function handle(): int
    {
        $this->dry = (bool) $this->option('dry-run');
        $source = rtrim((string) config('filesystems.disks.public.root'), '/\\').DIRECTORY_SEPARATOR.'uploads';
        $target = rtrim((string) config('filesystems.disks.uploads.root'), '/\\');

        $this->line($this->dry ? '<fg=yellow>DRY RUN - nothing will be changed.</>' : '<fg=green>Moving images and updating the database.</>');
        $this->line('From: '.$source);
        $this->line('To:   '.$target);
        $this->line('New URLs: '.Storage::disk('uploads')->url('YYYY/MM/name.jpg'));
        $this->newLine();

        $files = $this->moveFiles($source, $target);
        if ($files === null) {
            return self::FAILURE;
        }
        $rows = $this->rewriteDatabase();

        $this->newLine();
        $this->table(['Result', 'Count'], [
            ['Images '.($this->dry ? 'to move' : 'moved'), $files['moved']],
            ['Already in public/uploads (same file)', $files['same']],
            ['Skipped: name exists with different content', $files['conflict']],
            ['Skipped: not an image (left in place)', $files['notImage']],
            ['Failed to copy', $files['failed']],
            ['Saved emails '.($this->dry ? 'to update' : 'updated'), $rows],
            ['Image links with no file (re-upload)', count($this->missing)],
        ]);

        if ($this->missing) {
            $this->warn('These images were not found on this server. Re-upload them in the builder:');
            foreach ($this->missing as $url => $where) {
                $this->line("  - {$where}: {$url}");
            }
        }

        if ($this->dry) {
            $this->info('Dry run finished. Run again without --dry-run to apply.');
        } else {
            $this->info('Done. Old /storage/uploads/... links redirect to /uploads/... (see .htaccess).');
        }

        return $files['failed'] ? self::FAILURE : self::SUCCESS;
    }

    /** @return array{moved:int,same:int,conflict:int,notImage:int,failed:int}|null */
    private function moveFiles(string $source, string $target): ?array
    {
        $stats = ['moved' => 0, 'same' => 0, 'conflict' => 0, 'notImage' => 0, 'failed' => 0];

        if (is_dir($target)) {
            foreach ($this->filesIn($target) as $rel => $path) {
                $this->available[$rel] = true;
            }
        } elseif (! $this->dry && ! @mkdir($target, 0755, true)) {
            $this->error("Cannot create {$target}. Check folder permissions.");

            return null;
        }

        if (! is_dir($source)) {
            $this->line('No old uploads folder found - nothing to move.');

            return $stats;
        }

        foreach ($this->filesIn($source) as $rel => $path) {
            $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
            if (! in_array($ext, self::IMAGE_EXT, true) || ! @getimagesize($path)) {
                $stats['notImage']++;
                $this->line("  <fg=yellow>skip</> {$rel} (not a JPG/PNG/GIF/WebP image)");

                continue;
            }

            $dest = $target.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);

            if (is_file($dest)) {
                if (hash_file('sha256', $dest) === hash_file('sha256', $path)) {
                    $stats['same']++;
                    $this->available[$rel] = true;
                    if (! $this->dry && ! $this->option('keep-originals')) {
                        @unlink($path);
                    }
                } else {
                    $stats['conflict']++;
                    $this->line("  <fg=red>conflict</> {$rel} (a different file already has this name - left in place)");
                }

                continue;
            }

            if ($this->dry) {
                $stats['moved']++;
                $this->available[$rel] = true;

                continue;
            }

            $dir = dirname($dest);
            if (! is_dir($dir) && ! @mkdir($dir, 0755, true)) {
                $stats['failed']++;
                $this->error("  cannot create folder {$dir}");

                continue;
            }
            $this->chmodTree($target, $dir);

            if (! @copy($path, $dest) || hash_file('sha256', $dest) !== hash_file('sha256', $path)) {
                @unlink($dest);
                $stats['failed']++;
                $this->error("  copy failed: {$rel}");

                continue;
            }
            @chmod($dest, 0644);
            $this->available[$rel] = true;
            $stats['moved']++;

            if (! $this->option('keep-originals')) {
                @unlink($path);
            }
        }

        return $stats;
    }

    private function rewriteDatabase(): int
    {
        $changed = 0;

        $run = function () use (&$changed) {
            foreach ([Campaign::class => 'Campaign', Template::class => 'Template', AutomationStep::class => 'Automation email'] as $class => $label) {
                $class::query()->orderBy('id')->each(function ($model) use ($label, &$changed) {
                    $where = "{$label} #{$model->id}".($model->name ?? $model->subject ?? null ? ' "'.($model->name ?? $model->subject).'"' : '');

                    $html = is_string($model->html) ? $this->rewrite($model->html, $where) : $model->html;
                    $design = is_array($model->design) ? $this->rewriteArray($model->design, $where) : $model->design;

                    if ($html === $model->html && $design === $model->design) {
                        return;
                    }

                    $changed++;
                    $this->line("  update {$where}");

                    if (! $this->dry) {
                        $model->timestamps = false;
                        $model->forceFill(['html' => $html, 'design' => $design])->saveQuietly();
                    }
                });
            }
        };

        $this->dry ? $run() : DB::transaction($run);

        return $changed;
    }

    private function rewriteArray(array $data, string $where): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->rewriteArray($value, $where);
            } elseif (is_string($value)) {
                $data[$key] = $this->rewrite($value, $where);
            }
        }

        return $data;
    }

    private function rewrite(string $text, string $where): string
    {
        return preg_replace_callback(self::OLD_URL, function ($m) use ($where) {
            $rel = $m[1];
            if (isset($this->available[$rel])) {
                return Storage::disk('uploads')->url($rel);
            }
            $this->missing[$m[0]] = $where;

            return $m[0];
        }, $text);
    }

    /** @return array<string, string> relative path (with /) => absolute path */
    private function filesIn(string $root): array
    {
        $out = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (! $file->isFile() || str_starts_with($file->getFilename(), '.')) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $out[$rel] = $file->getPathname();
        }
        ksort($out);

        return $out;
    }

    private function chmodTree(string $root, string $dir): void
    {
        while (strlen($dir) > strlen($root)) {
            @chmod($dir, 0755);
            $dir = dirname($dir);
        }
    }
}
