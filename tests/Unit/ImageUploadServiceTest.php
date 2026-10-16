<?php

namespace Tests\Unit;

use App\Services\ImageUploadException;
use App\Services\ImageUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageUploadServiceTest extends TestCase
{
    public function test_it_resizes_images_and_uses_a_unique_path(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('large-photo.jpg', 2400, 1200);

        $path = app(ImageUploadService::class)->store($file, 'employees');
        $dimensions = getimagesize(Storage::disk('public')->path($path));

        $this->assertStringStartsWith('employees/', $path);
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertNotSame('large-photo.jpg', basename($path));
        $this->assertLessThanOrEqual(1920, max($dimensions[0], $dimensions[1]));
        Storage::disk('public')->assertExists($path);
    }

    public function test_it_rejects_images_above_the_pixel_limit_before_decoding(): void
    {
        Storage::fake('public');
        config(['image_upload.max_pixels' => 100]);
        $file = UploadedFile::fake()->image('too-large.jpg', 11, 10);

        $this->expectException(ImageUploadException::class);
        $this->expectExceptionMessage('Dimensi gambar terlalu besar.');

        app(ImageUploadService::class)->store($file, 'users');
    }

    public function test_it_preserves_gif_files_without_reencoding(): void
    {
        Storage::fake('public');
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==', true);
        $file = UploadedFile::fake()->createWithContent('animation.gif', $gif);

        $path = app(ImageUploadService::class)->store($file, 'ppe');

        $this->assertStringEndsWith('.gif', $path);
        $this->assertSame($gif, Storage::disk('public')->get($path));
    }

    public function test_it_preserves_png_transparency(): void
    {
        Storage::fake('public');
        $temporaryPath = tempnam(sys_get_temp_dir(), 'transparent-image-');
        $image = imagecreatetruecolor(8, 8);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefill($image, 0, 0, $transparent);
        imagepng($image, $temporaryPath);
        imagedestroy($image);
        $file = new UploadedFile($temporaryPath, 'transparent.png', 'image/png', null, true);

        try {
            $path = app(ImageUploadService::class)->store($file, 'ppe');
            $storedImage = imagecreatefrompng(Storage::disk('public')->path($path));
            $pixel = imagecolorat($storedImage, 0, 0);
            $alpha = ($pixel >> 24) & 0x7F;
            imagedestroy($storedImage);

            $this->assertStringEndsWith('.png', $path);
            $this->assertSame(127, $alpha);
        } finally {
            @unlink($temporaryPath);
        }
    }

    public function test_it_can_convert_raster_uploads_to_webp_when_enabled(): void
    {
        Storage::fake('public');
        config(['image_upload.convert_to_webp' => true]);
        $file = UploadedFile::fake()->image('photo.jpg', 800, 600);

        $path = app(ImageUploadService::class)->store($file, 'employees');

        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame('image/webp', mime_content_type(Storage::disk('public')->path($path)));
    }

    public function test_it_preserves_svg_files_without_raster_processing(): void
    {
        Storage::fake('public');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"></svg>';
        $file = UploadedFile::fake()->createWithContent('vector.svg', $svg);

        $path = app(ImageUploadService::class)->store($file, 'ppe');

        $this->assertStringEndsWith('.svg', $path);
        $this->assertSame($svg, Storage::disk('public')->get($path));
    }
}
