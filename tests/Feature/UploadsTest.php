<?php

namespace Tests\Feature;

use App\Models\Audience;
use App\Models\Campaign;
use App\Models\Template;
use App\Models\User;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Builder images stored on this server in public/uploads.
 * (Sample "bad" files are harmless text, so antivirus does not quarantine this test.)
 */
class UploadsTest extends TestCase
{
    use RefreshDatabase;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mk-uploads-'.uniqid();
        config([
            'app.url' => 'https://mailmk.example.com',
            'marketing.image_disk' => 'uploads',
            'filesystems.disks.uploads.root' => $this->tmp.DIRECTORY_SEPARATOR.'public-uploads',
            'filesystems.disks.uploads.url' => 'https://mailmk.example.com/uploads',
            'filesystems.disks.public.root' => $this->tmp.DIRECTORY_SEPARATOR.'storage-public',
        ]);
        Storage::forgetDisk(['uploads', 'public']);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->tmp);
        parent::tearDown();
    }

    private function png(): string
    {
        // 1x1 transparent PNG
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    }

    public function test_upload_is_saved_in_public_uploads_with_absolute_url(): void
    {
        $this->assertSame('uploads', config('marketing.image_disk'));
        $this->actingAs(User::factory()->create());

        $res = $this->post(route('builder.upload'), ['image' => UploadedFile::fake()->createWithContent('photo.png', $this->png())], ['Accept' => 'application/json']);

        $res->assertOk()->assertJsonPath('public', true);
        $url = $res->json('url');
        $this->assertMatchesRegularExpression('~^https://mailmk\.example\.com/uploads/\d{4}/\d{2}/[A-Za-z0-9]{40}\.png$~', $url);

        $file = $this->tmp.'/public-uploads/'.substr($url, strlen('https://mailmk.example.com/uploads/'));
        $this->assertFileExists($file);
        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame('0644', substr(sprintf('%o', fileperms($file)), -4));
        }
    }

    public function test_non_images_and_disguised_files_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $bad = [
            'text renamed .jpg' => UploadedFile::fake()->createWithContent('note.jpg', 'just some text, not an image'),
            'image named .php' => UploadedFile::fake()->createWithContent('note.php', $this->png()),
            'svg' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>'),
            'png header only' => UploadedFile::fake()->createWithContent('broken.png', "\x89PNG\r\n\x1a\n".'not really a png'),
            'over 5 MB' => UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg'),
        ];

        foreach ($bad as $label => $file) {
            $status = $this->post(route('builder.upload'), ['image' => $file], ['Accept' => 'application/json'])->status();
            $this->assertSame(422, $status, "Expected {$label} to be rejected");
        }
        $this->assertDirectoryDoesNotExist($this->tmp.'/public-uploads/'.now()->format('Y'));
    }

    public function test_move_command_dry_run_then_moves_files_and_rewrites_urls(): void
    {
        $old = $this->tmp.'/storage-public/uploads/2026/12';
        mkdir($old, 0755, true);
        file_put_contents($old.'/abc.png', $this->png());
        file_put_contents($old.'/notes.txt', 'not an image');

        $oldUrl = 'https://mailmk.example.com/storage/uploads/2026/12/abc.png';
        $newUrl = 'https://mailmk.example.com/uploads/2026/12/abc.png';
        $audience = Audience::create(['name' => 'N', 'from_name' => 'T', 'from_email' => 't@example.com', 'company' => 'c', 'address' => 'a']);
        $campaign = Campaign::create([
            'audience_id' => $audience->id, 'name' => 'Dec', 'subject' => 'Hi', 'status' => 'draft',
            'html' => '<img src="'.$oldUrl.'"><img src="http://localhost:8000/storage/uploads/2026/12/gone.jpg">',
            'design' => ['blocks' => [['type' => 'image', 'src' => 'http://localhost:8000/storage/uploads/2026/12/abc.png']]],
        ]);
        $template = Template::create(['name' => 'T', 'html' => '<p>no images</p>', 'design' => ['blocks' => []]]);

        // Dry run: nothing changes.
        $this->artisan('marketing:move-uploads', ['--dry-run' => true])
            ->expectsOutputToContain('DRY RUN')
            ->expectsOutputToContain('gone.jpg')
            ->assertSuccessful();
        $this->assertFileExists($old.'/abc.png');
        $this->assertFileDoesNotExist($this->tmp.'/public-uploads/2026/12/abc.png');
        $this->assertStringContainsString($oldUrl, $campaign->fresh()->html);

        // Real run.
        $this->artisan('marketing:move-uploads')->assertSuccessful();

        $this->assertFileExists($this->tmp.'/public-uploads/2026/12/abc.png');
        $this->assertFileDoesNotExist($old.'/abc.png');
        $this->assertFileExists($old.'/notes.txt');                                   // non-images are never moved into public
        $this->assertFileDoesNotExist($this->tmp.'/public-uploads/2026/12/notes.txt');

        $fresh = $campaign->fresh();
        $this->assertStringContainsString('<img src="'.$newUrl.'">', $fresh->html);
        $this->assertStringContainsString('localhost:8000/storage/uploads/2026/12/gone.jpg', $fresh->html); // missing file: left as-is
        $this->assertSame($newUrl, $fresh->design['blocks'][0]['src']);
        $this->assertSame('<p>no images</p>', $template->fresh()->html);

        // Running it again changes nothing.
        $this->artisan('marketing:move-uploads')->assertSuccessful();
        $this->assertSame($fresh->html, $campaign->fresh()->html);
    }
}
