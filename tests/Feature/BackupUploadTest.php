<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploaded_zip_is_saved_in_the_backup_folder(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('backup.upload'), [
            'backup' => $this->makeZipUpload(),
        ]);

        $response->assertRedirect()->assertSessionHasNoErrors();

        $files = Storage::disk('local')->files(config('backup.backup.name'));

        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.zip', $files[0]);
    }

    public function test_non_zip_upload_is_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('backup.upload'), [
            'backup' => UploadedFile::fake()->create('not-a-backup.txt', 1, 'text/plain'),
        ]);

        $response->assertSessionHasErrors('backup');
        $this->assertSame([], Storage::disk('local')->files(config('backup.backup.name')));
    }

    private function makeZipUpload(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'backup-upload-test-');
        $archive = new \ZipArchive();
        $archive->open($path, \ZipArchive::OVERWRITE);
        $archive->addFromString('database.sql', 'SELECT 1;');
        $archive->close();

        $contents = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('backup.zip', $contents);
    }
}
