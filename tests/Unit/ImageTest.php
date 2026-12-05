<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit;

use Genie\Image\Options\SaveOptions;
use Genie\Image\Image;
use Genie\Image\Drivers\Imagick\ImagickDriver;
use Genie\Image\Source\Base64Source;
use Genie\Image\Source\LocalFileSource;
use LogicException;
use RuntimeException;
use Imagick;
use ImagickPixel;
use PHPUnit\Framework\TestCase;

class ImageTest extends TestCase
{
    private string $imagePath;

    private string $invalidImagePath;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = bin2hex(random_bytes(8));

        $this->imagePath = sys_get_temp_dir()
            . '/genie-image-test-' . $suffix . '.png';

        $this->invalidImagePath = sys_get_temp_dir()
            . '/genie-image-invalid-' . $suffix . '.txt';

        $imagick = new Imagick();
        $imagick->newImage(12, 8, new ImagickPixel('white'));
        $imagick->setImageFormat('png');
        $imagick->writeImage($this->imagePath);
        $imagick->clear();

        file_put_contents($this->invalidImagePath, 'Not an image');
    }

    protected function tearDown(): void
    {
        if (is_file($this->imagePath)) {
            unlink($this->imagePath);
        }

        if (is_file($this->invalidImagePath)) {
            unlink($this->invalidImagePath);
        }

        parent::tearDown();
    }

    public function test_it_loads_image_dimensions(): void
    {
        $image = new Image(
            new LocalFileSource($this->imagePath)
        );

        $this->assertSame(12, $image->getWidth());
        $this->assertSame(8, $image->getHeight());

        $image->destroy();
    }

    public function test_it_calculates_aspect_ratio(): void
    {
        $image = new Image(
            new LocalFileSource($this->imagePath)
        );

        $this->assertSame(1.5, $image->getAspectRatio());

        $image->destroy();
    }

    public function test_it_defers_loading_until_image_data_is_requested(): void
    {
        $image = new Image(
            new LocalFileSource($this->invalidImagePath)
        );

        $this->assertInstanceOf(Image::class, $image);

        $this->expectException(RuntimeException::class);

        $image->getWidth();
    }

    public function test_it_can_be_created_from_an_existing_driver(): void
    {
        $driver = new ImagickDriver();
        $driver->load($this->imagePath);

        $image = Image::fromDriver($driver);

        $this->assertSame(12, $image->getWidth());
        $this->assertSame(8, $image->getHeight());

        $image->destroy();
    }

    public function test_destroy_cleans_up_base64_source(): void
    {
        $data = base64_encode(
            file_get_contents($this->imagePath)
        );

        $source = new Base64Source($data);
        $tempPath = $source->getPath();

        $image = new Image($source);

        $image->destroy();

        $this->assertFileDoesNotExist($tempPath);
    }

    public function test_destroy_does_not_delete_local_source_file(): void
    {
        $image = new Image(
            new LocalFileSource($this->imagePath)
        );

        $image->destroy();

        $this->assertFileExists($this->imagePath);
    }

    public function test_destroy_is_safe_to_call_multiple_times(): void
    {
        $image = new Image(
            new LocalFileSource($this->imagePath)
        );

        $image->destroy();
        $image->destroy();

        $this->assertFileExists($this->imagePath);
    }

    public function test_it_rejects_access_after_destroy(): void
    {
        $image = new Image(
            new LocalFileSource($this->imagePath)
        );

        $image->destroy();

        $this->expectException(LogicException::class);

        $image->getWidth();
    }
    public function test_scale_to_fit_returns_new_image_without_changing_original(): void
    {
        $image = new Image(new LocalFileSource($this->imagePath));

        $resized = $image->scaleToFit(8, 8);

        $this->assertNotSame($image, $resized);

        $this->assertSame(12, $image->getWidth());
        $this->assertSame(8, $image->getHeight());

        $this->assertSame(8, $resized->getWidth());
        $this->assertSame(5, $resized->getHeight());

        $image->destroy();
        $resized->destroy();
    }

    public function test_scale_to_cover_returns_independent_image(): void
    {
        $image = new Image(new LocalFileSource($this->imagePath));

        $resized = $image->scaleToCover(8, 8);

        $this->assertSame(12, $resized->getWidth());
        $this->assertSame(8, $resized->getHeight());

        $image->destroy();

        $this->assertSame(12, $resized->getWidth());
        $this->assertSame(8, $resized->getHeight());

        $resized->destroy();
    }

    public function test_cover_returns_exact_dimensions(): void
    {
        $image = new Image(new LocalFileSource($this->imagePath));

        $result = $image->cover(8, 8, 0.75, 0.5);

        $this->assertSame(8, $result->getWidth());
        $this->assertSame(8, $result->getHeight());

        $image->destroy();
        $result->destroy();
    }

    public function test_crop_returns_exact_dimensions(): void
    {
        $image = new Image(new LocalFileSource($this->imagePath));

        $result = $image->crop(8, 6, 2, 1);

        $this->assertSame(8, $result->getWidth());
        $this->assertSame(6, $result->getHeight());

        $image->destroy();
        $result->destroy();
    }
    public function test_it_saves_image_before_explicit_loading(): void
    {
        $image = new Image(
            new LocalFileSource($this->imagePath)
        );

        $outputPath = sys_get_temp_dir()
            . '/genie-image-public-save-' . bin2hex(random_bytes(8)) . '.jpg';

        try {
            $image->save(
                $outputPath,
                new SaveOptions(quality: 90)
            );

            $this->assertFileExists($outputPath);
            $this->assertSame(12, $image->getWidth());
            $this->assertSame(8, $image->getHeight());

            $saved = new Imagick($outputPath);

            try {
                $this->assertSame('JPEG', $saved->getImageFormat());
                $this->assertSame(12, $saved->getImageWidth());
                $this->assertSame(8, $saved->getImageHeight());
            } finally {
                $saved->clear();
            }
        } finally {
            $image->destroy();

            if (is_file($outputPath)) {
                unlink($outputPath);
            }
        }
    }

    public function test_multiple_saves_do_not_change_image_state(): void
    {
        $image = new Image(
            new LocalFileSource($this->imagePath)
        );

        $jpegPath = sys_get_temp_dir()
            . '/genie-image-jpeg-' . bin2hex(random_bytes(8)) . '.jpg';

        $pngPath = sys_get_temp_dir()
            . '/genie-image-png-' . bin2hex(random_bytes(8)) . '.png';

        try {
            $image->save(
                $jpegPath,
                new SaveOptions(quality: 95)
            );

            $image->save(
                $pngPath,
                new SaveOptions(compressionLevel: 9)
            );

            $this->assertFileExists($jpegPath);
            $this->assertFileExists($pngPath);

            $this->assertSame(12, $image->getWidth());
            $this->assertSame(8, $image->getHeight());
        } finally {
            $image->destroy();

            foreach ([$jpegPath, $pngPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
}
