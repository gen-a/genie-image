<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit;

use Genie\Image\Options\SaveOptions;
use Genie\Image\Composition\CompositeOperator;
use Genie\Image\Composition\MaskMode;
use Genie\Image\Image;
use Genie\Image\Drivers\Imagick\ImagickDriver;
use Genie\Image\Source\Base64Source;
use Genie\Image\Source\LocalFileSource;
use LogicException;
use RuntimeException;
use Imagick;
use ImagickDraw;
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
    public function test_resize_returns_exact_dimensions_without_preserving_aspect_ratio(): void
    {
        $image = new Image(new LocalFileSource($this->imagePath));

        $resized = $image->resize(7, 5);

        try {
            $this->assertNotSame($image, $resized);

            $this->assertSame(12, $image->getWidth());
            $this->assertSame(8, $image->getHeight());

            $this->assertSame(7, $resized->getWidth());
            $this->assertSame(5, $resized->getHeight());
        } finally {
            $image->destroy();
            $resized->destroy();
        }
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

    private function createSolidImage(
        string $color,
        int $width = 12,
        int $height = 8
    ): string {
        $path = sys_get_temp_dir()
            . '/genie-image-fixture-' . bin2hex(random_bytes(8)) . '.png';

        $imagick = new Imagick();
        $imagick->newImage($width, $height, new ImagickPixel($color));
        $imagick->setImageFormat('png');
        $imagick->writeImage($path);
        $imagick->clear();

        return $path;
    }

    private function readPixel(string $path, int $x, int $y): array
    {
        $imagick = new Imagick($path);

        try {
            return $imagick->getImagePixelColor($x, $y)->getColor(1);
        } finally {
            $imagick->clear();
        }
    }

    public function test_composite_returns_new_image_and_preserves_both_inputs(): void
    {
        $destinationPath = $this->createSolidImage('red');
        $sourcePath = $this->createSolidImage('blue', 4, 4);

        $destination = new Image(new LocalFileSource($destinationPath));
        $source = new Image(new LocalFileSource($sourcePath));

        $result = $destination->composite(
            $source,
            2,
            1,
            CompositeOperator::Copy
        );

        $outputPath = sys_get_temp_dir()
            . '/genie-image-composite-' . bin2hex(random_bytes(8)) . '.png';

        try {
            $this->assertNotSame($destination, $result);
            $this->assertSame(12, $result->getWidth());
            $this->assertSame(8, $result->getHeight());

            $result->save($outputPath);

            $inside = $this->readPixel($outputPath, 3, 2);
            $outside = $this->readPixel($outputPath, 0, 0);
            $originalDestination = $this->readPixel($destinationPath, 3, 2);
            $originalSource = $this->readPixel($sourcePath, 1, 1);

            $this->assertGreaterThan(0.99, $inside['b']);
            $this->assertGreaterThan(0.99, $outside['r']);
            $this->assertGreaterThan(0.99, $originalDestination['r']);
            $this->assertGreaterThan(0.99, $originalSource['b']);
        } finally {
            $destination->destroy();
            $source->destroy();
            $result->destroy();

            foreach ([$destinationPath, $sourcePath, $outputPath] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    public function test_mask_returns_new_image_and_preserves_original_images(): void
    {
        $destinationPath = $this->createSolidImage('red');
        $maskPath = $this->createSolidImage('white');

        $destination = new Image(new LocalFileSource($destinationPath));
        $mask = new Image(new LocalFileSource($maskPath));

        $result = $destination->mask($mask, MaskMode::Luminance);

        $outputPath = sys_get_temp_dir()
            . '/genie-image-mask-' . bin2hex(random_bytes(8)) . '.png';

        try {
            $this->assertNotSame($destination, $result);
            $result->save($outputPath);

            $resultPixel = $this->readPixel($outputPath, 4, 4);
            $destinationPixel = $this->readPixel($destinationPath, 4, 4);
            $maskPixel = $this->readPixel($maskPath, 4, 4);

            // White luminance mask produces a fully opaque result.
            $this->assertGreaterThan(0.99, $resultPixel['a']);
            $this->assertGreaterThan(0.99, $destinationPixel['r']);
            $this->assertGreaterThan(0.99, $maskPixel['r']);
        } finally {
            $destination->destroy();
            $mask->destroy();
            $result->destroy();

            foreach ([$destinationPath, $maskPath, $outputPath] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    public function test_mask_rejects_different_dimensions(): void
    {
        $destinationPath = $this->createSolidImage('red');
        $maskPath = $this->createSolidImage('white', 6, 4);

        $destination = new Image(new LocalFileSource($destinationPath));
        $mask = new Image(new LocalFileSource($maskPath));

        try {
            $this->expectException(\InvalidArgumentException::class);

            $destination->mask($mask, MaskMode::Luminance);
        } finally {
            $destination->destroy();
            $mask->destroy();

            foreach ([$destinationPath, $maskPath] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
    public function test_luminance_mask_supports_black_gray_and_white(): void
    {
        $destinationPath = $this->createSolidImage('red');

        $maskPath = sys_get_temp_dir()
            . '/genie-image-luminance-mask-' . bin2hex(random_bytes(8)) . '.png';

        $maskImage = new Imagick();
        $maskImage->newImage(12, 8, new ImagickPixel('black'));
        $maskImage->setImageFormat('png');

        $draw = new ImagickDraw();

        $draw->setFillColor(new ImagickPixel('black'));
        $draw->rectangle(0, 0, 3, 7);

        $draw->setFillColor(new ImagickPixel('rgb(128, 128, 128)'));
        $draw->rectangle(4, 0, 7, 7);

        $draw->setFillColor(new ImagickPixel('white'));
        $draw->rectangle(8, 0, 11, 7);

        $maskImage->drawImage($draw);
        $maskImage->writeImage($maskPath);

        $draw->clear();
        $maskImage->clear();

        $destination = new Image(new LocalFileSource($destinationPath));
        $mask = new Image(new LocalFileSource($maskPath));

        $result = $destination->mask($mask, MaskMode::Luminance);

        $outputPath = sys_get_temp_dir()
            . '/genie-image-luminance-result-' . bin2hex(random_bytes(8)) . '.png';

        try {
            $result->save($outputPath);

            $black = $this->readPixel($outputPath, 1, 4);
            $gray = $this->readPixel($outputPath, 5, 4);
            $white = $this->readPixel($outputPath, 9, 4);

            $this->assertLessThan(0.01, $black['a']);
            $this->assertGreaterThan(0.45, $gray['a']);
            $this->assertLessThan(0.55, $gray['a']);
            $this->assertGreaterThan(0.99, $white['a']);
        } finally {
            $destination->destroy();
            $mask->destroy();
            $result->destroy();

            foreach ([$destinationPath, $maskPath, $outputPath] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
    public function test_alpha_mask_supports_transparent_semitransparent_and_opaque_pixels(): void
    {
        $destinationPath = $this->createSolidImage('red');

        $maskPath = sys_get_temp_dir()
            . '/genie-image-alpha-mask-' . bin2hex(random_bytes(8)) . '.png';

        $maskImage = new Imagick();
        $maskImage->newImage(
            12,
            8,
            new ImagickPixel('rgba(255,255,255,0)')
        );
        $maskImage->setImageFormat('png');
        $maskImage->setImageAlphaChannel(Imagick::ALPHACHANNEL_ACTIVATE);

        $draw = new ImagickDraw();

        $draw->setFillColor('rgba(255,255,255,0)');
        $draw->rectangle(0, 0, 3, 7);

        $draw->setFillColor('rgba(255,255,255,0.5)');
        $draw->rectangle(4, 0, 7, 7);

        $draw->setFillColor('rgba(255,255,255,1)');
        $draw->rectangle(8, 0, 11, 7);

        $maskImage->drawImage($draw);
        $maskImage->writeImage($maskPath);

        $draw->clear();
        $maskImage->clear();

        $destination = new Image(new LocalFileSource($destinationPath));
        $mask = new Image(new LocalFileSource($maskPath));
        $result = $destination->mask($mask, MaskMode::Alpha);

        $outputPath = sys_get_temp_dir()
            . '/genie-image-alpha-result-' . bin2hex(random_bytes(8)) . '.png';

        try {
            $result->save($outputPath);

            $transparent = $this->readPixel($outputPath, 1, 4);
            $semiTransparent = $this->readPixel($outputPath, 5, 4);
            $opaque = $this->readPixel($outputPath, 9, 4);

            $this->assertLessThan(0.01, $transparent['a']);
            $this->assertGreaterThan(0.45, $semiTransparent['a']);
            $this->assertLessThan(0.55, $semiTransparent['a']);
            $this->assertGreaterThan(0.99, $opaque['a']);
        } finally {
            $destination->destroy();
            $mask->destroy();
            $result->destroy();

            foreach ([$destinationPath, $maskPath, $outputPath] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
    public function test_transformed_image_survives_original_base64_source_cleanup(): void
    {
        $data = base64_encode(
            file_get_contents($this->imagePath)
        );

        $source = new Base64Source($data);
        $tempPath = $source->getPath();

        $image = new Image($source);
        $result = $image->cover(8, 8);

        $outputPath = sys_get_temp_dir()
            . '/genie-image-lifecycle-' . bin2hex(random_bytes(8)) . '.png';

        try {
            $image->destroy();

            $this->assertFileDoesNotExist($tempPath);

            $result->save($outputPath);

            $this->assertFileExists($outputPath);
            $this->assertSame(8, $result->getWidth());
            $this->assertSame(8, $result->getHeight());
        } finally {
            $image->destroy();
            $result->destroy();

            if (is_file($outputPath)) {
                unlink($outputPath);
            }
        }
    }
    public function test_destroying_transformed_image_does_not_affect_original(): void
    {
        $image = new Image(
            new LocalFileSource($this->imagePath)
        );

        $result = $image->cover(8, 8);

        $outputPath = sys_get_temp_dir()
            . '/genie-image-original-' . bin2hex(random_bytes(8)) . '.png';

        try {
            $result->destroy();

            // Original image must remain usable.
            $this->assertSame(12, $image->getWidth());
            $this->assertSame(8, $image->getHeight());

            $image->save($outputPath);

            $this->assertFileExists($outputPath);

            $saved = new Imagick($outputPath);

            try {
                $this->assertSame(12, $saved->getImageWidth());
                $this->assertSame(8, $saved->getImageHeight());
            } finally {
                $saved->clear();
            }
        } finally {
            $result->destroy();
            $image->destroy();

            if (is_file($outputPath)) {
                unlink($outputPath);
            }
        }
    }
    public function test_all_image_operations_reject_access_after_destroy(): void
    {
        $image = new Image(
            new LocalFileSource($this->imagePath)
        );

        $other = new Image(
            new LocalFileSource($this->imagePath)
        );

        $image->destroy();

        $operations = [
            'save' => fn() => $image->save(
                sys_get_temp_dir() . '/destroyed-image-test.jpg'
            ),
            'resize' => fn() => $image->resize(4, 4),
            'crop' => fn() => $image->crop(4, 4),
            'composite' => fn() => $image->composite($other, 0, 0),
            'mask' => fn() => $image->mask($other),
            'convertToProfile' => fn() => $image->convertToProfile(
                '/path/to/profile.icc'
            ),
        ];

        try {
            foreach ($operations as $name => $operation) {
                try {
                    $operation();

                    $this->fail(
                        sprintf(
                            'Operation "%s" should throw LogicException after destroy().',
                            $name
                        )
                    );
                } catch (LogicException) {
                    $this->assertTrue(true);
                }
            }
        } finally {
            $image->destroy();
            $other->destroy();
        }
    }
    public function test_geometry_operations_reject_invalid_dimensions(): void
    {
        $image = new Image(new LocalFileSource($this->imagePath));

        $operations = [
            fn() => $image->resize(0, 8),
            fn() => $image->resize(8, -1),
            fn() => $image->scaleToFit(0, 8),
            fn() => $image->scaleToFit(8, -1),
            fn() => $image->scaleToCover(0, 8),
            fn() => $image->scaleToCover(8, -1),
            fn() => $image->cover(0, 8),
            fn() => $image->cover(8, -1),
            fn() => $image->crop(0, 8),
            fn() => $image->crop(8, -1),
        ];

        try {
            foreach ($operations as $operation) {
                try {
                    $operation();
                    $this->fail('Expected InvalidArgumentException.');
                } catch (\InvalidArgumentException) {
                    $this->assertTrue(true);
                }
            }

            $this->assertSame(12, $image->getWidth());
            $this->assertSame(8, $image->getHeight());
        } finally {
            $image->destroy();
        }
    }
    public function test_crop_rejects_negative_coordinates_and_out_of_bounds_area(): void
    {
        $image = new Image(new LocalFileSource($this->imagePath));

        $operations = [
            fn() => $image->crop(4, 4, -1, 0),
            fn() => $image->crop(4, 4, 0, -1),
            fn() => $image->crop(4, 4, 9, 0),
            fn() => $image->crop(4, 4, 0, 5),
        ];

        try {
            foreach ($operations as $operation) {
                try {
                    $operation();
                    $this->fail('Expected InvalidArgumentException.');
                } catch (\InvalidArgumentException) {
                    $this->assertTrue(true);
                }
            }

            $this->assertSame(12, $image->getWidth());
            $this->assertSame(8, $image->getHeight());
        } finally {
            $image->destroy();
        }
    }
    public function test_cover_rejects_invalid_offsets(): void
    {
        $image = new Image(new LocalFileSource($this->imagePath));

        $operations = [
            fn() => $image->cover(8, 8, -0.1, 0.5),
            fn() => $image->cover(8, 8, 1.1, 0.5),
            fn() => $image->cover(8, 8, 0.5, -0.1),
            fn() => $image->cover(8, 8, 0.5, 1.1),
            fn() => $image->cover(8, 8, NAN, 0.5),
            fn() => $image->cover(8, 8, INF, 0.5),
            fn() => $image->cover(8, 8, 0.5, -INF),
        ];

        try {
            foreach ($operations as $operation) {
                try {
                    $operation();
                    $this->fail('Expected InvalidArgumentException.');
                } catch (\InvalidArgumentException) {
                    $this->assertTrue(true);
                }
            }

            $this->assertSame(12, $image->getWidth());
            $this->assertSame(8, $image->getHeight());
        } finally {
            $image->destroy();
        }
    }
}
