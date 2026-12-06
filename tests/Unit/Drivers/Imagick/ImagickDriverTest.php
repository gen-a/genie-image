<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Drivers\Imagick;

use Genie\Image\Drivers\Imagick\ImagickDriver;
use Imagick;
use LogicException;
use RuntimeException;
use PHPUnit\Framework\TestCase;
use Genie\Image\Composition\CompositeOperator;
use Genie\Image\Drivers\Contracts\ImageDriverInterface;
use InvalidArgumentException;
use Genie\Image\Composition\MaskMode;
use ImagickPixel;

class ImagickDriverTest extends TestCase
{
    private string $imagePath;

    private string $invalidImagePath;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = bin2hex(random_bytes(8));

        $this->imagePath = sys_get_temp_dir()
            . '/genie-driver-test-' . $suffix . '.png';

        $this->invalidImagePath = sys_get_temp_dir()
            . '/genie-driver-invalid-' . $suffix . '.txt';

        $image = new Imagick();
        $image->newImage(12, 8, 'white');
        $image->setImageFormat('png');
        $image->writeImage($this->imagePath);
        $image->clear();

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
    private function createMaskImagePath(
        string $color,
        int $width = 4,
        int $height = 3
    ): string {
        $path = sys_get_temp_dir()
            . '/genie-mask-' . bin2hex(random_bytes(8)) . '.png';

        $image = new Imagick();
        $image->newImage($width, $height, new ImagickPixel($color));
        $image->setImageFormat('png');
        $image->writeImage($path);
        $image->clear();

        return $path;
    }
    private function createSolidImagePath(
        string $color,
        int $width = 4,
        int $height = 3
    ): string {
        $path = sys_get_temp_dir()
            . '/genie-composite-' . bin2hex(random_bytes(8)) . '.png';

        $image = new Imagick();
        $image->newImage($width, $height, $color);
        $image->setImageFormat('png');
        $image->writeImage($path);
        $image->clear();

        return $path;
    }

    private function readPixelColor(
        string $path,
        int $x,
        int $y
    ): array {
        $image = new Imagick($path);

        try {
            return $image->getImagePixelColor($x, $y)->getColor();
        } finally {
            $image->clear();
        }
    }
    private function assertCompositeResult(
        CompositeOperator $operator,
        array $expectedColor
    ): void {
        $destinationPath = $this->createSolidImagePath('red');
        $sourcePath = $this->createSolidImagePath('blue');

        $outputPath = sys_get_temp_dir()
            . '/genie-composite-output-' . bin2hex(random_bytes(8)) . '.png';

        $destination = new ImagickDriver();
        $source = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $source->load($sourcePath);

            $destination->composite($source, 0, 0, $operator);
            $destination->save($outputPath);

            $actualColor = $this->readPixelColor($outputPath, 0, 0);

            $this->assertSame($expectedColor[0], $actualColor['r']);
            $this->assertSame($expectedColor[1], $actualColor['g']);
            $this->assertSame($expectedColor[2], $actualColor['b']);
        } finally {
            $destination->destroy();
            $source->destroy();

            foreach ([$destinationPath, $sourcePath, $outputPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_it_loads_an_image(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->imagePath);

            $this->assertSame(12, $driver->getWidth());
            $this->assertSame(8, $driver->getHeight());
        } finally {
            $driver->destroy();
        }
    }

    public function test_it_rejects_invalid_image_file(): void
    {
        $driver = new ImagickDriver();

        try {
            $this->expectException(RuntimeException::class);

            $driver->load($this->invalidImagePath);
        } finally {
            $driver->destroy();
        }
    }

    public function test_it_creates_an_independent_copy(): void
    {
        $driver = new ImagickDriver();

        $driver->load($this->imagePath);

        $copy = $driver->copy();

        $driver->destroy();

        try {
            $this->assertSame(12, $copy->getWidth());
            $this->assertSame(8, $copy->getHeight());
        } finally {
            $copy->destroy();
        }
    }

    public function test_it_rejects_loading_more_than_once(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->imagePath);

            $this->expectException(LogicException::class);

            $driver->load($this->imagePath);
        } finally {
            $driver->destroy();
        }
    }

    public function test_it_rejects_access_before_loading(): void
    {
        $driver = new ImagickDriver();

        try {
            $this->expectException(LogicException::class);

            $driver->getWidth();
        } finally {
            $driver->destroy();
        }
    }

    public function test_destroy_is_safe_to_call_multiple_times(): void
    {
        $driver = new ImagickDriver();

        $driver->load($this->imagePath);

        $driver->destroy();
        $driver->destroy();

        $this->assertTrue(true);
    }

    public function test_it_rejects_access_after_destroy(): void
    {
        $driver = new ImagickDriver();

        $driver->load($this->imagePath);
        $driver->destroy();

        $this->expectException(LogicException::class);

        $driver->getWidth();
    }
    public function test_scale_to_fit_preserves_aspect_ratio(): void
    {
        $driver = new ImagickDriver();
        $driver->load($this->imagePath);

        try {
            $driver->scaleToFit(8, 8);

            $this->assertSame(8, $driver->getWidth());
            $this->assertSame(5, $driver->getHeight());
        } finally {
            $driver->destroy();
        }
    }

    public function test_scale_to_cover_preserves_full_image(): void
    {
        $driver = new ImagickDriver();
        $driver->load($this->imagePath);

        try {
            $driver->scaleToCover(8, 8);

            $this->assertSame(12, $driver->getWidth());
            $this->assertSame(8, $driver->getHeight());
        } finally {
            $driver->destroy();
        }
    }

    public function test_cover_produces_exact_target_dimensions(): void
    {
        $driver = new ImagickDriver();
        $driver->load($this->imagePath);

        try {
            $driver->cover(8, 8);

            $this->assertSame(8, $driver->getWidth());
            $this->assertSame(8, $driver->getHeight());
        } finally {
            $driver->destroy();
        }
    }

    public function test_cover_accepts_custom_offsets(): void
    {
        $driver = new ImagickDriver();
        $driver->load($this->imagePath);

        try {
            $driver->cover(8, 8, 0.75, 0.5);

            $this->assertSame(8, $driver->getWidth());
            $this->assertSame(8, $driver->getHeight());
        } finally {
            $driver->destroy();
        }
    }

    public function test_cover_rejects_invalid_offsets(): void
    {
        $driver = new ImagickDriver();
        $driver->load($this->imagePath);

        try {
            $this->expectException(\InvalidArgumentException::class);

            $driver->cover(8, 8, 1.5, 0.5);
        } finally {
            $driver->destroy();
        }
    }

    public function test_crop_extracts_exact_dimensions(): void
    {
        $driver = new ImagickDriver();
        $driver->load($this->imagePath);

        try {
            $driver->crop(8, 6, 2, 1);

            $this->assertSame(8, $driver->getWidth());
            $this->assertSame(6, $driver->getHeight());
        } finally {
            $driver->destroy();
        }
    }

    public function test_crop_rejects_area_outside_image_boundaries(): void
    {
        $driver = new ImagickDriver();
        $driver->load($this->imagePath);

        try {
            $this->expectException(\InvalidArgumentException::class);

            $driver->crop(10, 6, 5, 0);
        } finally {
            $driver->destroy();
        }
    }
    public function test_composite_over(): void
    {
        $this->assertCompositeResult(
            CompositeOperator::Over,
            [0, 0, 255]
        );
    }

    public function test_composite_multiply(): void
    {
        $this->assertCompositeResult(
            CompositeOperator::Multiply,
            [0, 0, 0]
        );
    }

    public function test_composite_screen(): void
    {
        $this->assertCompositeResult(
            CompositeOperator::Screen,
            [255, 0, 255]
        );
    }

    public function test_composite_plus(): void
    {
        $this->assertCompositeResult(
            CompositeOperator::Plus,
            [255, 0, 255]
        );
    }

    public function test_composite_copy(): void
    {
        $this->assertCompositeResult(
            CompositeOperator::Copy,
            [0, 0, 255]
        );
    }
    public function test_composite_uses_coordinates_and_clips_source(): void
    {
        $destinationPath = $this->createSolidImagePath('red');
        $sourcePath = $this->createSolidImagePath('blue', 4, 3);

        $outputPath = sys_get_temp_dir()
            . '/genie-composite-output-' . bin2hex(random_bytes(8)) . '.png';

        $destination = new ImagickDriver();
        $source = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $source->load($sourcePath);

            // Джерело виходить за праву та нижню межі полотна.
            $destination->composite(
                $source,
                2,
                1,
                CompositeOperator::Over
            );

            $destination->save($outputPath);

            $this->assertSame(
                [255, 0, 0],
                array_values(array_intersect_key(
                    $this->readPixelColor($outputPath, 0, 0),
                    array_flip(['r', 'g', 'b'])
                ))
            );

            $this->assertSame(
                [0, 0, 255],
                array_values(array_intersect_key(
                    $this->readPixelColor($outputPath, 2, 1),
                    array_flip(['r', 'g', 'b'])
                ))
            );

            $this->assertSame(4, $destination->getWidth());
            $this->assertSame(3, $destination->getHeight());
        } finally {
            $destination->destroy();
            $source->destroy();

            foreach ([$destinationPath, $sourcePath, $outputPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_composite_fails_when_destination_is_not_loaded(): void
    {
        $source = new ImagickDriver();

        try {
            $this->expectException(LogicException::class);

            $destination = new ImagickDriver();

            $destination->composite(
                $source,
                0,
                0,
                CompositeOperator::Over
            );
        } finally {
            $source->destroy();
        }
    }

    public function test_composite_fails_when_destination_is_destroyed(): void
    {
        $destination = new ImagickDriver();
        $source = new ImagickDriver();

        try {
            $destination->load($this->imagePath);
            $source->load($this->imagePath);

            $destination->destroy();

            $this->expectException(LogicException::class);

            $destination->composite(
                $source,
                0,
                0,
                CompositeOperator::Over
            );
        } finally {
            $destination->destroy();
            $source->destroy();
        }
    }

    public function test_composite_fails_when_source_is_not_loaded(): void
    {
        $destination = new ImagickDriver();
        $source = new ImagickDriver();

        try {
            $destination->load($this->imagePath);

            $this->expectException(RuntimeException::class);

            $destination->composite(
                $source,
                0,
                0,
                CompositeOperator::Over
            );
        } finally {
            $destination->destroy();
            $source->destroy();
        }
    }

    public function test_composite_fails_when_source_is_destroyed(): void
    {
        $destination = new ImagickDriver();
        $source = new ImagickDriver();

        try {
            $destination->load($this->imagePath);
            $source->load($this->imagePath);

            $source->destroy();

            $this->expectException(RuntimeException::class);

            $destination->composite(
                $source,
                0,
                0,
                CompositeOperator::Over
            );
        } finally {
            $destination->destroy();
            $source->destroy();
        }
    }

    public function test_composite_rejects_incompatible_source_driver(): void
    {
        $destination = new ImagickDriver();
        $source = $this->createStub(ImageDriverInterface::class);

        try {
            $destination->load($this->imagePath);

            $this->expectException(InvalidArgumentException::class);

            $destination->composite(
                $source,
                0,
                0,
                CompositeOperator::Over
            );
        } finally {
            $destination->destroy();
        }
    }
    public function test_composite_does_not_modify_source_image(): void
    {
        $destinationPath = $this->createSolidImagePath('red');
        $sourcePath = $this->createSolidImagePath('blue');

        $sourceOutputPath = sys_get_temp_dir()
            . '/genie-source-check-' . bin2hex(random_bytes(8)) . '.png';

        $destination = new ImagickDriver();
        $source = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $source->load($sourcePath);

            $destination->composite(
                $source,
                0,
                0,
                CompositeOperator::Over
            );

            $source->save($sourceOutputPath);

            $color = $this->readPixelColor($sourceOutputPath, 0, 0);

            $this->assertSame(0, $color['r']);
            $this->assertSame(0, $color['g']);
            $this->assertSame(255, $color['b']);
        } finally {
            $destination->destroy();
            $source->destroy();

            foreach ([$destinationPath, $sourcePath, $sourceOutputPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_mask_uses_alpha_channel(): void
    {
        $destinationPath = $this->createSolidImagePath('red');
        $maskPath = $this->createMaskImagePath('rgba(0, 0, 0, 0)');
        $outputPath = sys_get_temp_dir()
            . '/genie-mask-output-' . bin2hex(random_bytes(8)) . '.png';

        $destination = new ImagickDriver();
        $mask = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $mask->load($maskPath);

            $destination->mask($mask, MaskMode::Alpha);
            $destination->save($outputPath);

            $image = new Imagick($outputPath);

            try {
                $pixel = $image->getImagePixelColor(0, 0);
                $this->assertEqualsWithDelta(
                    0.0,
                    $pixel->getColorValue(Imagick::COLOR_ALPHA),
                    0.01
                );
            } finally {
                $image->clear();
            }
        } finally {
            $destination->destroy();
            $mask->destroy();

            foreach ([$destinationPath, $maskPath, $outputPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_mask_uses_luminance(): void
    {
        $destinationPath = $this->createSolidImagePath('red');
        $maskPath = $this->createSolidImagePath('black');
        $outputPath = sys_get_temp_dir()
            . '/genie-mask-output-' . bin2hex(random_bytes(8)) . '.png';

        $destination = new ImagickDriver();
        $mask = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $mask->load($maskPath);

            $destination->mask($mask,  MaskMode::Luminance);
            $destination->save($outputPath);

            $image = new Imagick($outputPath);

            try {
                $pixel = $image->getImagePixelColor(0, 0);

                $this->assertEqualsWithDelta(
                    0.0,
                    $pixel->getColorValue(Imagick::COLOR_ALPHA),
                    0.01
                );
            } finally {
                $image->clear();
            }
        } finally {
            $destination->destroy();
            $mask->destroy();

            foreach ([$destinationPath, $maskPath, $outputPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_mask_preserves_partial_alpha(): void
    {
        $destinationPath = $this->createSolidImagePath('red');
        $maskPath = $this->createMaskImagePath('rgba(0, 0, 0, 0.5)');

        $outputPath = sys_get_temp_dir()
            . '/genie-mask-output-' . bin2hex(random_bytes(8)) . '.png';

        $destination = new ImagickDriver();
        $mask = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $mask->load($maskPath);

            $destination->mask($mask, MaskMode::Alpha);
            $destination->save($outputPath);

            $image = new Imagick($outputPath);

            try {
                $pixel = $image->getImagePixelColor(0, 0);

                $this->assertEqualsWithDelta(
                    0.5,
                    $pixel->getColorValue(Imagick::COLOR_ALPHA),
                    0.02
                );
            } finally {
                $image->clear();
            }
        } finally {
            $destination->destroy();
            $mask->destroy();

            foreach ([$destinationPath, $maskPath, $outputPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_luminance_white_mask_preserves_opacity(): void
    {
        $destinationPath = $this->createSolidImagePath('red');
        $maskPath = $this->createSolidImagePath('white');

        $outputPath = sys_get_temp_dir()
            . '/genie-mask-output-' . bin2hex(random_bytes(8)) . '.png';

        $destination = new ImagickDriver();
        $mask = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $mask->load($maskPath);

            $destination->mask($mask,  MaskMode::Luminance);
            $destination->save($outputPath);

            $image = new Imagick($outputPath);

            try {
                $pixel = $image->getImagePixelColor(0, 0);

                $this->assertEqualsWithDelta(
                    1.0,
                    $pixel->getColorValue(Imagick::COLOR_ALPHA),
                    0.01
                );
            } finally {
                $image->clear();
            }
        } finally {
            $destination->destroy();
            $mask->destroy();

            foreach ([$destinationPath, $maskPath, $outputPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_mask_rejects_different_dimensions(): void
    {
        $destinationPath = $this->createSolidImagePath('red', 4, 3);
        $maskPath = $this->createMaskImagePath('black', 1, 1);

        $destination = new ImagickDriver();
        $mask = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $mask->load($maskPath);

            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage(
                'Mask dimensions must match destination image dimensions.'
            );

            $destination->mask($mask, MaskMode::Luminance);
        } finally {
            $destination->destroy();
            $mask->destroy();

            foreach ([$destinationPath, $maskPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_mask_does_not_modify_source_image(): void
    {
        $destinationPath = $this->createSolidImagePath('red');
        $maskPath = $this->createMaskImagePath('rgba(255, 0, 0, 0.5)');

        $outputPath = sys_get_temp_dir()
            . '/genie-mask-source-' . bin2hex(random_bytes(8)) . '.png';

        $destination = new ImagickDriver();
        $mask = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $mask->load($maskPath);

            $destination->mask($mask, MaskMode::Luminance);
            $mask->save($outputPath);

            $image = new Imagick($outputPath);

            try {
                $pixel = $image->getImagePixelColor(0, 0);

                $this->assertEqualsWithDelta(
                    1.0,
                    $pixel->getColorValue(Imagick::COLOR_RED),
                    0.01
                );

                $this->assertEqualsWithDelta(
                    0.5,
                    $pixel->getColorValue(Imagick::COLOR_ALPHA),
                    0.02
                );
            } finally {
                $image->clear();
            }
        } finally {
            $destination->destroy();
            $mask->destroy();

            foreach ([$destinationPath, $maskPath, $outputPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_mask_does_not_modify_destination_on_dimension_mismatch(): void
    {
        $destinationPath = $this->createSolidImagePath('red', 4, 3);
        $maskPath = $this->createMaskImagePath('black', 1, 1);

        $destination = new ImagickDriver();
        $mask = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $mask->load($maskPath);

            try {
                $destination->mask($mask, MaskMode::Luminance);
                $this->fail('Expected InvalidArgumentException was not thrown.');
            } catch (\InvalidArgumentException) {
                // Expected.
            }

            $outputPath = sys_get_temp_dir()
                . '/genie-mask-output-' . bin2hex(random_bytes(8)) . '.png';

            try {
                $destination->save($outputPath);

                $image = new Imagick($outputPath);

                try {
                    $pixel = $image->getImagePixelColor(0, 0);

                    $this->assertEqualsWithDelta(
                        1.0,
                        $pixel->getColorValue(Imagick::COLOR_ALPHA),
                        0.01
                    );

                    $this->assertEqualsWithDelta(
                        1.0,
                        $pixel->getColorValue(Imagick::COLOR_RED),
                        0.01
                    );
                } finally {
                    $image->clear();
                }
            } finally {
                if (is_file($outputPath)) {
                    unlink($outputPath);
                }
            }
        } finally {
            $destination->destroy();
            $mask->destroy();

            foreach ([$destinationPath, $maskPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_luminance_white_mask_is_fully_opaque(): void
    {
        $destinationPath = $this->createSolidImagePath('red');
        $maskPath = $this->createMaskImagePath('white');
        $outputPath = sys_get_temp_dir()
            . '/genie-mask-output-' . bin2hex(random_bytes(8)) . '.png';

        $destination = new ImagickDriver();
        $mask = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $mask->load($maskPath);

            $destination->mask($mask, MaskMode::Luminance);
            $destination->save($outputPath);

            $image = new Imagick($outputPath);

            try {
                $pixel = $image->getImagePixelColor(0, 0);

                $this->assertEqualsWithDelta(
                    1.0,
                    $pixel->getColorValue(Imagick::COLOR_ALPHA),
                    0.01
                );
            } finally {
                $image->clear();
            }
        } finally {
            $destination->destroy();
            $mask->destroy();

            foreach ([$destinationPath, $maskPath, $outputPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
    public function test_luminance_gray_mask_produces_partial_opacity(): void
    {
        $destinationPath = $this->createSolidImagePath('red');
        $maskPath = $this->createMaskImagePath('gray(50%)');
        $outputPath = sys_get_temp_dir()
            . '/genie-mask-output-' . bin2hex(random_bytes(8)) . '.png';

        $destination = new ImagickDriver();
        $mask = new ImagickDriver();

        try {
            $destination->load($destinationPath);
            $mask->load($maskPath);

            $destination->mask($mask, MaskMode::Luminance);
            $destination->save($outputPath);

            $image = new Imagick($outputPath);

            try {
                $pixel = $image->getImagePixelColor(0, 0);

                $this->assertEqualsWithDelta(
                    0.5,
                    $pixel->getColorValue(Imagick::COLOR_ALPHA),
                    0.02
                );
            } finally {
                $image->clear();
            }
        } finally {
            $destination->destroy();
            $mask->destroy();

            foreach ([$destinationPath, $maskPath, $outputPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
}
