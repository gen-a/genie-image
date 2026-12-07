<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Drivers\Imagick;

use Genie\Image\Drivers\Imagick\ImagickDriver;
use Imagick;
use PHPUnit\Framework\TestCase;

class ImagickDriverOrientationTest extends TestCase
{
    public function test_it_normalizes_all_eight_exif_orientations(): void
    {
        $fixtureDirectory = dirname(__DIR__, 3)
            . '/Fixtures/Orientation';

        $expected = [
            1 => [
                'width' => 40,
                'height' => 20,
                'colors' => [
                    [255, 0, 0],
                    [0, 128, 0],
                    [0, 0, 255],
                    [255, 255, 0],
                ],
            ],
            2 => [
                'width' => 40,
                'height' => 20,
                'colors' => [
                    [0, 128, 0],
                    [255, 0, 0],
                    [255, 255, 0],
                    [0, 0, 255],
                ],
            ],
            3 => [
                'width' => 40,
                'height' => 20,
                'colors' => [
                    [255, 255, 0],
                    [0, 0, 255],
                    [0, 128, 0],
                    [255, 0, 0],
                ],
            ],
            4 => [
                'width' => 40,
                'height' => 20,
                'colors' => [
                    [0, 0, 255],
                    [255, 255, 0],
                    [255, 0, 0],
                    [0, 128, 0],
                ],
            ],
            5 => [
                'width' => 20,
                'height' => 40,
                'colors' => [
                    [255, 0, 0],
                    [0, 0, 255],
                    [0, 128, 0],
                    [255, 255, 0],
                ],
            ],
            6 => [
                'width' => 20,
                'height' => 40,
                'colors' => [
                    [0, 0, 255],
                    [255, 0, 0],
                    [255, 255, 0],
                    [0, 128, 0],
                ],
            ],
            7 => [
                'width' => 20,
                'height' => 40,
                'colors' => [
                    [255, 255, 0],
                    [0, 128, 0],
                    [0, 0, 255],
                    [255, 0, 0],
                ],
            ],
            8 => [
                'width' => 20,
                'height' => 40,
                'colors' => [
                    [0, 128, 0],
                    [255, 255, 0],
                    [255, 0, 0],
                    [0, 0, 255],
                ],
            ],
        ];

        foreach ($expected as $orientation => $expectation) {
            $sourcePath = sprintf(
                '%s/orientation-%d.jpg',
                $fixtureDirectory,
                $orientation
            );

            $outputPath = sys_get_temp_dir()
                . '/genie-orientation-'
                . bin2hex(random_bytes(8))
                . '.jpg';

            $driver = new ImagickDriver();

            try {
                $driver->load($sourcePath);

                $this->assertSame(
                    $expectation['width'],
                    $driver->getWidth(),
                    "Incorrect width for orientation {$orientation}."
                );

                $this->assertSame(
                    $expectation['height'],
                    $driver->getHeight(),
                    "Incorrect height for orientation {$orientation}."
                );

                $driver->save($outputPath);

                $result = new Imagick($outputPath);

                try {
                    $this->assertSame(
                        Imagick::ORIENTATION_TOPLEFT,
                        $result->getImageOrientation(),
                        "Orientation metadata was not reset for orientation {$orientation}."
                    );

                    $width = $result->getImageWidth();
                    $height = $result->getImageHeight();

                    $points = [
                        [2, 2],
                        [$width - 3, 2],
                        [2, $height - 3],
                        [$width - 3, $height - 3],
                    ];

                    foreach ($points as $index => [$x, $y]) {
                        $actual = $result
                            ->getImagePixelColor($x, $y)
                            ->getColor();

                        foreach (['r', 'g', 'b'] as $channelIndex => $channel) {
                            $this->assertEqualsWithDelta(
                                $expectation['colors'][$index][$channelIndex],
                                $actual[$channel],
                                5,
                                "Incorrect quadrant color for orientation {$orientation}."
                            );
                        }
                    }
                } finally {
                    $result->clear();
                }
            } finally {
                $driver->destroy();

                if (is_file($outputPath)) {
                    unlink($outputPath);
                }
            }
        }
    }
}
