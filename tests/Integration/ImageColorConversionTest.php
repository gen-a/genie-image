<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Integration;

use Genie\Image\Color\ColorManagementConfig;
use Genie\Image\Image;
use Genie\Image\Source\LocalFileSource;
use Imagick;
use ImagickPixel;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Genie\Image\Color\ColorConversionOptions;
use Genie\Image\Color\RenderingIntent;

class ImageColorConversionTest extends TestCase
{
    private string $sourceProfile;
    private string $targetProfile;
    private string $sourcePath;

    private array $outputPaths = [];
    private string $adobeRgbProfile;

    protected function setUp(): void
    {
        parent::setUp();

        $profileDirectory = __DIR__ . '/../Fixtures/ColorProfiles';

        $this->sourceProfile = $profileDirectory
            . '/sRGBColorSpaceProfile.icm';

        $this->targetProfile = $profileDirectory
            . '/CoatedFOGRA39.icc';

        $this->adobeRgbProfile = $profileDirectory
            . '/AdobeRGB1998.icc';

        if (
            !is_readable($this->sourceProfile)
            || !is_readable($this->targetProfile)
            || !is_readable($this->adobeRgbProfile)
        ) {
            $this->markTestSkipped(
                'RGB and CMYK test ICC profiles are required.'
            );
        }

        $this->sourcePath = sys_get_temp_dir()
            . '/genie-color-source-'
            . bin2hex(random_bytes(8))
            . '.png';

        $source = new Imagick();
        $source->newImage(
            32,
            24,
            new ImagickPixel('#789abc')
        );
        $source->setImageFormat('PNG');
        $source->writeImage($this->sourcePath);
        $source->clear();
    }

    protected function tearDown(): void
    {
        if (isset($this->sourcePath) && is_file($this->sourcePath)) {
            unlink($this->sourcePath);
        }

        foreach ($this->outputPaths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    private function outputPath(): string
    {
        $path = sys_get_temp_dir()
            . '/genie-color-output-'
            . bin2hex(random_bytes(8))
            . '.tif';

        $this->outputPaths[] = $path;

        return $path;
    }

    private function createImage(): Image
    {
        return new Image(
            new LocalFileSource($this->sourcePath),
            new ColorManagementConfig(
                defaultUntaggedRgbSourceProfile: $this->sourceProfile
            )
        );
    }

    public function test_it_converts_unprofiled_rgb_to_cmyk(): void
    {
        $image = $this->createImage();
        $converted = null;
        $path = $this->outputPath();

        try {
            $converted = $image->convertToProfile(
                $this->targetProfile
            );

            $converted->save($path);

            $result = new Imagick($path);

            try {
                $this->assertSame(
                    Imagick::COLORSPACE_CMYK,
                    $result->getImageColorspace()
                );

                $this->assertSame(
                    hash('sha256', file_get_contents($this->targetProfile)),
                    hash('sha256', $result->getImageProfile('icc'))
                );

                $this->assertSame(32, $result->getImageWidth());
                $this->assertSame(24, $result->getImageHeight());
            } finally {
                $result->clear();
            }
        } finally {
            $image->destroy();
            $converted?->destroy();
        }
    }

    public function test_conversion_does_not_modify_original_image(): void
    {
        $image = $this->createImage();
        $converted = null;
        $path = $this->outputPath();

        try {
            $converted = $image->convertToProfile(
                $this->targetProfile
            );

            $image->save($path);

            $original = new Imagick($path);

            try {
                $this->assertNotSame(
                    Imagick::COLORSPACE_CMYK,
                    $original->getImageColorspace()
                );

                $profiles = array_map(
                    'strtolower',
                    $original->getImageProfiles('*', false)
                );

                $this->assertNotContains('icc', $profiles);
            } finally {
                $original->clear();
            }

            $this->assertSame(32, $image->getWidth());
            $this->assertSame(24, $image->getHeight());

            $this->assertSame(32, $converted->getWidth());
            $this->assertSame(24, $converted->getHeight());
        } finally {
            $image->destroy();
            $converted?->destroy();
        }
    }

    public function test_it_requires_default_profile_for_unprofiled_rgb(): void
    {
        // TIFF avoids the PNG sRGB marker, which is a valid source-profile
        // declaration and would correctly bypass the default-profile check.
        $unprofiledPath = sys_get_temp_dir()
            . '/genie-unprofiled-rgb-'
            . bin2hex(random_bytes(8))
            . '.tif';

        $this->outputPaths[] = $unprofiledPath;

        $source = new Imagick();
        $source->newImage(
            32,
            24,
            new ImagickPixel('#789abc')
        );
        $source->setImageFormat('TIFF');
        $source->writeImage($unprofiledPath);
        $source->clear();

        $image = new Image(
            new LocalFileSource($unprofiledPath)
        );

        try {
            $this->expectException(RuntimeException::class);

            $image->convertToProfile($this->targetProfile);
        } finally {
            $image->destroy();
        }
    }
    public function test_it_uses_embedded_source_profile(): void
    {
        $profiledPath = sys_get_temp_dir()
            . '/genie-profiled-source-'
            . bin2hex(random_bytes(8))
            . '.tif';

        $this->outputPaths[] = $profiledPath;

        $source = new Imagick();
        $source->newImage(32, 24, new ImagickPixel('#789abc'));
        $source->setImageFormat('TIFF');
        $source->profileImage(
            'icc',
            file_get_contents($this->sourceProfile)
        );
        $source->writeImage($profiledPath);
        $source->clear();

        $image = new Image(
            new LocalFileSource($profiledPath)
        );

        $converted = null;
        $outputPath = $this->outputPath();

        try {
            // No default source profile is configured.
            // The embedded ICC must be used.
            $converted = $image->convertToProfile(
                $this->targetProfile
            );

            $converted->save($outputPath);

            $result = new Imagick($outputPath);

            try {
                $this->assertSame(
                    Imagick::COLORSPACE_CMYK,
                    $result->getImageColorspace()
                );

                $this->assertSame(
                    hash('sha256', file_get_contents($this->targetProfile)),
                    hash('sha256', $result->getImageProfile('icc'))
                );
            } finally {
                $result->clear();
            }
        } finally {
            $image->destroy();
            $converted?->destroy();
        }
    }

    public function test_it_rejects_unprofiled_cmyk_without_source_profile(): void
    {
        $cmykPath = sys_get_temp_dir()
            . '/genie-unprofiled-cmyk-'
            . bin2hex(random_bytes(8))
            . '.tif';

        $this->outputPaths[] = $cmykPath;

        $source = new Imagick();
        $source->newImage(32, 24, new ImagickPixel('white'));
        $source->transformImageColorspace(Imagick::COLORSPACE_CMYK);
        $source->setImageFormat('TIFF');
        $source->writeImage($cmykPath);
        $source->clear();

        $image = new Image(
            new LocalFileSource($cmykPath),
            new ColorManagementConfig(
                defaultUntaggedRgbSourceProfile: $this->sourceProfile
            )
        );

        try {
            $this->expectException(RuntimeException::class);

            $image->convertToProfile($this->targetProfile);
        } finally {
            $image->destroy();
        }
    }
    public function test_it_converts_png_with_srgb_marker(): void
    {
        $pngPath = sys_get_temp_dir()
            . '/genie-srgb-marker-'
            . bin2hex(random_bytes(8))
            . '.png';

        $this->outputPaths[] = $pngPath;

        $source = new Imagick();
        $source->newImage(32, 24, new ImagickPixel('#789abc'));
        $source->setImageFormat('PNG');
        $source->profileImage(
            'icc',
            file_get_contents($this->sourceProfile)
        );
        $source->writeImage($pngPath);
        $source->clear();

        $check = new Imagick($pngPath);

        try {
            $properties = $check->getImageProperties('png:*');

            $this->assertArrayHasKey('png:sRGB', $properties);

            $profiles = array_map(
                'strtolower',
                $check->getImageProfiles('*', false)
            );

            $this->assertNotContains('icc', $profiles);
        } finally {
            $check->clear();
        }

        $image = new Image(
            new LocalFileSource($pngPath),
            new ColorManagementConfig(
                sRgbProfileOverride: $this->sourceProfile
            )
        );

        $converted = null;
        $outputPath = $this->outputPath();

        try {
            $converted = $image->convertToProfile(
                $this->targetProfile
            );

            $converted->save($outputPath);

            $result = new Imagick($outputPath);

            try {
                $this->assertSame(
                    Imagick::COLORSPACE_CMYK,
                    $result->getImageColorspace()
                );

                $this->assertSame(
                    hash('sha256', file_get_contents($this->targetProfile)),
                    hash('sha256', $result->getImageProfile('icc'))
                );
            } finally {
                $result->clear();
            }
        } finally {
            $image->destroy();
            $converted?->destroy();
        }
    }
    public function test_explicit_source_profile_overrides_default_rgb_profile(): void
    {
        $sourcePath = $this->outputPath();

        // Create an unprofiled RGB TIFF.
        $source = new Imagick();
        $source->newImage(
            32,
            24,
            new ImagickPixel('#789abc')
        );
        $source->setImageFormat('TIFF');
        $source->writeImage($sourcePath);
        $source->clear();

        $image = new Image(
            new LocalFileSource($sourcePath),
            new ColorManagementConfig(
                defaultUntaggedRgbSourceProfile: $this->sourceProfile
            )
        );

        $defaultConverted = null;
        $explicitConverted = null;

        $defaultPath = $this->outputPath();
        $explicitPath = $this->outputPath();

        try {
            // Uses default sRGB profile.
            $defaultConverted = $image->convertToProfile(
                $this->targetProfile
            );

            // Explicit Adobe RGB overrides default sRGB.
            $explicitConverted = $image->convertToProfile(
                $this->targetProfile,
                new ColorConversionOptions(
                    sourceProfile: $this->adobeRgbProfile
                )
            );

            $defaultConverted->save($defaultPath);
            $explicitConverted->save($explicitPath);

            $defaultResult = new Imagick($defaultPath);
            $explicitResult = new Imagick($explicitPath);

            try {
                $defaultPixel = $defaultResult
                    ->getImagePixelColor(16, 12);

                $explicitPixel = $explicitResult
                    ->getImagePixelColor(16, 12);

                $channels = [
                    Imagick::COLOR_CYAN,
                    Imagick::COLOR_MAGENTA,
                    Imagick::COLOR_YELLOW,
                    Imagick::COLOR_BLACK,
                ];

                $defaultValues = [];
                $explicitValues = [];

                foreach ($channels as $channel) {
                    $defaultValues[]
                        = $defaultPixel->getColorValue($channel);

                    $explicitValues[]
                        = $explicitPixel->getColorValue($channel);
                }

                $this->assertNotEquals(
                    $defaultValues,
                    $explicitValues,
                    'Explicit Adobe RGB profile should produce a different CMYK conversion.'
                );

                $this->assertSame(
                    Imagick::COLORSPACE_CMYK,
                    $explicitResult->getImageColorspace()
                );
            } finally {
                $defaultResult->clear();
                $explicitResult->clear();
            }
        } finally {
            $image->destroy();
            $defaultConverted?->destroy();
            $explicitConverted?->destroy();
        }
    }
    public function test_black_point_compensation_changes_cmyk_conversion(): void
    {
        $gradientPath = sys_get_temp_dir()
            . '/genie-bpc-gradient-' . bin2hex(random_bytes(8))
            . '.tif';

        $this->outputPaths[] = $gradientPath;

        $gradient = new Imagick();

        // Build a genuine RGB gradient using binary PPM (P6).
        $pixelData = '';

        for ($x = 0; $x < 256; $x++) {
            $r = $x;
            $g = (int) round($x * 0.65);
            $b = (int) round($x * 0.30);

            $pixelData .= chr($r) . chr($g) . chr($b);
        }

        $ppm = "P6\n256 1\n255\n" . $pixelData;

        if (!$gradient->readImageBlob($ppm)) {
            throw new RuntimeException(
                'Unable to create RGB test gradient.'
            );
        }

        $gradient->setImageFormat('TIFF');

        $gradient->profileImage(
            'icc',
            file_get_contents($this->sourceProfile)
        );

        $gradient->writeImage($gradientPath);
        $gradient->clear();

        $image = new Image(
            new LocalFileSource($gradientPath)
        );

        $withoutBpc = null;
        $withBpc = null;

        $withoutPath = $this->outputPath();
        $withPath = $this->outputPath();

        try {
            $withoutBpc = $image->convertToProfile(
                $this->targetProfile,
                new ColorConversionOptions(
                    blackPointCompensation: false
                )
            );

            $withBpc = $image->convertToProfile(
                $this->targetProfile,
                new ColorConversionOptions(
                    blackPointCompensation: true
                )
            );

            $withoutBpc->save($withoutPath);
            $withBpc->save($withPath);

            $resultWithout = new Imagick($withoutPath);
            $resultWith = new Imagick($withPath);

            try {
                $pixelWithout = $resultWithout->getImagePixelColor(32, 0);
                $pixelWith = $resultWith->getImagePixelColor(32, 0);

                $blackWithout = $pixelWithout->getColorValue(
                    Imagick::COLOR_BLACK
                );

                $blackWith = $pixelWith->getColorValue(
                    Imagick::COLOR_BLACK
                );

                $this->assertNotEquals(
                    $blackWithout,
                    $blackWith,
                    'Black Point Compensation must affect CMYK separation.'
                );
            } finally {
                $resultWithout->clear();
                $resultWith->clear();
            }
        } finally {
            $image->destroy();
            $withoutBpc?->destroy();
            $withBpc?->destroy();
        }
    }
    public function test_png_srgb_marker_takes_precedence_over_default_rgb_profile(): void
    {
        $pngPath = sys_get_temp_dir()
            . '/genie-srgb-priority-'
            . bin2hex(random_bytes(8))
            . '.png';

        $this->outputPaths[] = $pngPath;

        // Create PNG with an explicit sRGB marker.
        $source = new Imagick();
        $source->newImage(32, 24, new ImagickPixel('#789abc'));
        $source->setImageFormat('PNG');
        $source->profileImage(
            'icc',
            file_get_contents($this->sourceProfile)
        );
        $source->writeImage($pngPath);
        $source->clear();

        $config = new ColorManagementConfig(
            sRgbProfileOverride: $this->sourceProfile,
            defaultUntaggedRgbSourceProfile: $this->adobeRgbProfile
        );

        $image = new Image(
            new LocalFileSource($pngPath),
            $config
        );

        $automatic = null;
        $explicit = null;

        $automaticPath = $this->outputPath();
        $explicitPath = $this->outputPath();

        try {
            // Must select sRGB because the PNG declares an sRGB marker.
            $automatic = $image->convertToProfile(
                $this->targetProfile
            );

            // Control conversion with explicitly selected sRGB.
            $explicit = $image->convertToProfile(
                $this->targetProfile,
                new ColorConversionOptions(
                    sourceProfile: $this->sourceProfile
                )
            );

            $automatic->save($automaticPath);
            $explicit->save($explicitPath);

            $automaticResult = new Imagick($automaticPath);
            $explicitResult = new Imagick($explicitPath);

            try {
                $channels = [
                    Imagick::COLOR_CYAN,
                    Imagick::COLOR_MAGENTA,
                    Imagick::COLOR_YELLOW,
                    Imagick::COLOR_BLACK,
                ];

                foreach ([0, 8, 16, 24, 31] as $x) {
                    $automaticPixel = $automaticResult
                        ->getImagePixelColor($x, 12);

                    $explicitPixel = $explicitResult
                        ->getImagePixelColor($x, 12);

                    foreach ($channels as $channel) {
                        $this->assertEqualsWithDelta(
                            $explicitPixel->getColorValue($channel),
                            $automaticPixel->getColorValue($channel),
                            0.000001
                        );
                    }
                }
            } finally {
                $automaticResult->clear();
                $explicitResult->clear();
            }
        } finally {
            $image->destroy();
            $automatic?->destroy();
            $explicit?->destroy();
        }
    }
    public function test_explicit_source_profile_overrides_embedded_icc(): void
    {
        $sourcePath = $this->outputPath();

        // Create a TIFF with an embedded sRGB profile.
        $source = new Imagick();
        $source->newImage(
            32,
            24,
            new ImagickPixel('#789abc')
        );
        $source->setImageFormat('TIFF');
        $source->profileImage(
            'icc',
            file_get_contents($this->sourceProfile)
        );
        $source->writeImage($sourcePath);
        $source->clear();

        $image = new Image(
            new LocalFileSource($sourcePath)
        );

        $embeddedConversion = null;
        $explicitConversion = null;

        $embeddedPath = $this->outputPath();
        $explicitPath = $this->outputPath();

        try {
            // Uses the embedded sRGB profile.
            $embeddedConversion = $image->convertToProfile(
                $this->targetProfile
            );

            // Explicit Adobe RGB overrides embedded sRGB.
            $explicitConversion = $image->convertToProfile(
                $this->targetProfile,
                new ColorConversionOptions(
                    sourceProfile: $this->adobeRgbProfile
                )
            );

            $embeddedConversion->save($embeddedPath);
            $explicitConversion->save($explicitPath);

            $embeddedResult = new Imagick($embeddedPath);
            $explicitResult = new Imagick($explicitPath);

            try {
                $channels = [
                    Imagick::COLOR_CYAN,
                    Imagick::COLOR_MAGENTA,
                    Imagick::COLOR_YELLOW,
                    Imagick::COLOR_BLACK,
                ];

                $embeddedValues = [];
                $explicitValues = [];

                foreach ($channels as $channel) {
                    $embeddedValues[] = $embeddedResult
                        ->getImagePixelColor(16, 12)
                        ->getColorValue($channel);

                    $explicitValues[] = $explicitResult
                        ->getImagePixelColor(16, 12)
                        ->getColorValue($channel);
                }

                $this->assertNotEquals(
                    $embeddedValues,
                    $explicitValues,
                    'Explicit source profile must override embedded ICC.'
                );

                $this->assertSame(
                    Imagick::COLORSPACE_CMYK,
                    $explicitResult->getImageColorspace()
                );
            } finally {
                $embeddedResult->clear();
                $explicitResult->clear();
            }
        } finally {
            $image->destroy();
            $embeddedConversion?->destroy();
            $explicitConversion?->destroy();
        }
    }
    public function test_it_rejects_cmyk_source_profile_for_rgb_image(): void
    {
        $image = $this->createImage();

        try {
            $this->expectException(\InvalidArgumentException::class);

            $image->convertToProfile(
                $this->targetProfile,
                new ColorConversionOptions(
                    sourceProfile: $this->targetProfile
                )
            );
        } finally {
            $image->destroy();
        }
    }
    public function test_it_rejects_invalid_target_icc_profile(): void
    {
        $invalidProfile = sys_get_temp_dir()
            . '/genie-invalid-icc-'
            . bin2hex(random_bytes(8))
            . '.icc';

        file_put_contents($invalidProfile, 'This is not an ICC profile.');

        $this->outputPaths[] = $invalidProfile;

        $image = $this->createImage();

        try {
            $this->expectException(\InvalidArgumentException::class);

            $image->convertToProfile($invalidProfile);
        } finally {
            $image->destroy();
        }
    }
    public function test_all_geometric_transformations_preserve_icc_profile(): void
    {
        $sourcePath = sys_get_temp_dir()
            . '/genie-icc-transform-'
            . bin2hex(random_bytes(8))
            . '.tif';

        $this->outputPaths[] = $sourcePath;

        $source = new Imagick();
        $source->newImage(
            120,
            80,
            new ImagickPixel('#789abc')
        );
        $source->setImageFormat('TIFF');
        $source->profileImage(
            'icc',
            file_get_contents($this->sourceProfile)
        );
        $source->writeImage($sourcePath);
        $source->clear();

        $image = new Image(
            new LocalFileSource($sourcePath)
        );

        $operations = [
            'scaleToFit' => fn() => $image->scaleToFit(60, 60),
            'scaleToCover' => fn() => $image->scaleToCover(60, 60),
            'cover' => fn() => $image->cover(60, 60, 0.75, 0.5),
            'crop' => fn() => $image->crop(
                width: 60,
                height: 60,
                x: 20,
                y: 10
            ),
        ];

        try {
            foreach ($operations as $name => $operation) {
                $result = $operation();
                $outputPath = $this->outputPath();

                try {
                    $result->save($outputPath);

                    $saved = new Imagick($outputPath);

                    try {
                        $profiles = array_map(
                            'strtolower',
                            $saved->getImageProfiles('*', false)
                        );

                        $this->assertContains(
                            'icc',
                            $profiles,
                            "{$name} must preserve the ICC profile."
                        );

                        $this->assertSame(
                            hash('sha256', file_get_contents($this->sourceProfile)),
                            hash('sha256', $saved->getImageProfile('icc')),
                            "{$name} must preserve the exact ICC profile."
                        );
                    } finally {
                        $saved->clear();
                    }
                } finally {
                    $result->destroy();
                }
            }
        } finally {
            $image->destroy();
        }
    }
    public function test_explicit_source_profile_overrides_png_srgb_marker(): void
    {
        $pngPath = sys_get_temp_dir()
            . '/genie-explicit-png-srgb-'
            . bin2hex(random_bytes(8))
            . '.png';

        $this->outputPaths[] = $pngPath;

        $controlPath = $this->outputPath();

        // Create PNG with an sRGB marker.
        $pngSource = new Imagick();

        $pngSource->newImage(
            32,
            24,
            new ImagickPixel('#789abc')
        );

        $pngSource->setImageFormat('PNG');
        $pngSource->profileImage(
            'icc',
            file_get_contents($this->sourceProfile)
        );
        $pngSource->writeImage($pngPath);
        $pngSource->clear();

        // Create an equivalent unprofiled RGB TIFF.
        $controlSource = new Imagick();

        $controlSource->newImage(
            32,
            24,
            new ImagickPixel('#789abc')
        );

        $controlSource->setImageFormat('TIFF');
        $controlSource->writeImage($controlPath);
        $controlSource->clear();

        // Verify that the PNG contains sRGB marker but no embedded ICC.
        $pngCheck = new Imagick($pngPath);

        try {
            $this->assertArrayHasKey(
                'png:sRGB',
                $pngCheck->getImageProperties('png:*')
            );

            $profiles = array_map(
                'strtolower',
                $pngCheck->getImageProfiles('*', false)
            );

            $this->assertNotContains('icc', $profiles);
        } finally {
            $pngCheck->clear();
        }

        $pngImage = new Image(
            new LocalFileSource($pngPath)
        );

        $controlImage = new Image(
            new LocalFileSource($controlPath)
        );

        $pngConverted = null;
        $controlConverted = null;

        $pngResult = null;
        $controlResult = null;

        $pngResultPath = $this->outputPath();
        $controlResultPath = $this->outputPath();

        $options = new ColorConversionOptions(
            sourceProfile: $this->adobeRgbProfile
        );

        try {
            // Explicit Adobe RGB must override PNG sRGB marker.
            $pngConverted = $pngImage->convertToProfile(
                $this->targetProfile,
                $options
            );

            // Control conversion using the same explicit Adobe RGB profile.
            $controlConverted = $controlImage->convertToProfile(
                $this->targetProfile,
                $options
            );

            $pngConverted->save($pngResultPath);
            $controlConverted->save($controlResultPath);

            $pngResult = new Imagick($pngResultPath);
            $controlResult = new Imagick($controlResultPath);

            $this->assertSame(
                Imagick::COLORSPACE_CMYK,
                $pngResult->getImageColorspace()
            );

            $channels = [
                Imagick::COLOR_CYAN,
                Imagick::COLOR_MAGENTA,
                Imagick::COLOR_YELLOW,
                Imagick::COLOR_BLACK,
            ];

            $pngPixel = $pngResult->getImagePixelColor(16, 12);
            $controlPixel = $controlResult->getImagePixelColor(16, 12);

            foreach ($channels as $channel) {
                $this->assertEqualsWithDelta(
                    $controlPixel->getColorValue($channel),
                    $pngPixel->getColorValue($channel),
                    0.000001,
                    'Explicit Adobe RGB must override the PNG sRGB marker.'
                );
            }
        } finally {
            $pngResult?->clear();
            $controlResult?->clear();

            $pngImage->destroy();
            $controlImage->destroy();

            $pngConverted?->destroy();
            $controlConverted?->destroy();
        }
    }

    public function test_png_srgb_marker_uses_builtin_profile_by_default(): void
    {
        $pngPath = sys_get_temp_dir()
            . '/genie-srgb-builtin-'
            . bin2hex(random_bytes(8))
            . '.png';

        $this->outputPaths[] = $pngPath;

        $builtInSrgbProfile = dirname(__DIR__, 2)
            . '/src/Resources/ColorProfiles/sRGB.icc';

        self::assertFileIsReadable($builtInSrgbProfile);

        $source = new Imagick();
        $source->newImage(
            32,
            24,
            new ImagickPixel('#789abc')
        );

        $source->setImageFormat('PNG');
        $source->profileImage(
            'icc',
            file_get_contents($this->sourceProfile)
        );
        $source->writeImage($pngPath);
        $source->clear();

        // Verify that PNG contains sRGB marker but no embedded ICC.
        $check = new Imagick($pngPath);

        try {
            $this->assertArrayHasKey(
                'png:sRGB',
                $check->getImageProperties('png:*')
            );

            $profiles = array_map(
                'strtolower',
                $check->getImageProfiles('*', false)
            );

            $this->assertNotContains('icc', $profiles);
        } finally {
            $check->clear();
        }

        // Configure Adobe RGB as fallback for untagged RGB.
        // It must not override the PNG sRGB declaration.
        $image = new Image(
            new LocalFileSource($pngPath),
            new ColorManagementConfig(
                defaultUntaggedRgbSourceProfile: $this->adobeRgbProfile
            )
        );

        $automatic = null;
        $explicitControl = null;

        $automaticResult = null;
        $controlResult = null;

        $automaticPath = $this->outputPath();
        $controlPath = $this->outputPath();

        try {
            // Automatically uses the built-in sRGB profile.
            $automatic = $image->convertToProfile(
                $this->targetProfile
            );

            // Control conversion explicitly selects the same built-in ICC.
            $explicitControl = $image->convertToProfile(
                $this->targetProfile,
                new ColorConversionOptions(
                    sourceProfile: $builtInSrgbProfile
                )
            );

            $automatic->save($automaticPath);
            $explicitControl->save($controlPath);

            $automaticResult = new Imagick($automaticPath);
            $controlResult = new Imagick($controlPath);

            $this->assertSame(
                Imagick::COLORSPACE_CMYK,
                $automaticResult->getImageColorspace()
            );

            $this->assertSame(
                hash('sha256', file_get_contents($this->targetProfile)),
                hash('sha256', $automaticResult->getImageProfile('icc'))
            );

            $channels = [
                Imagick::COLOR_CYAN,
                Imagick::COLOR_MAGENTA,
                Imagick::COLOR_YELLOW,
                Imagick::COLOR_BLACK,
            ];

            foreach ([0, 8, 16, 24, 31] as $x) {
                $automaticPixel = $automaticResult
                    ->getImagePixelColor($x, 12);

                $controlPixel = $controlResult
                    ->getImagePixelColor($x, 12);

                foreach ($channels as $channel) {
                    $this->assertEqualsWithDelta(
                        $controlPixel->getColorValue($channel),
                        $automaticPixel->getColorValue($channel),
                        0.000001,
                        'PNG sRGB must use the built-in sRGB ICC profile.'
                    );
                }
            }
        } finally {
            $automaticResult?->clear();
            $controlResult?->clear();

            $image->destroy();
            $automatic?->destroy();
            $explicitControl?->destroy();
        }
    }
    public function test_it_converts_with_all_rendering_intents(): void
    {
        $image = $this->createImage();

        $intents = [
            RenderingIntent::Perceptual,
            RenderingIntent::RelativeColorimetric,
            RenderingIntent::Saturation,
            RenderingIntent::AbsoluteColorimetric,
        ];

        try {
            foreach ($intents as $intent) {
                $converted = null;
                $path = $this->outputPath();

                try {
                    $converted = $image->convertToProfile(
                        $this->targetProfile,
                        new ColorConversionOptions(
                            renderingIntent: $intent
                        )
                    );

                    $converted->save($path);
                    $result = new Imagick($path);

                    try {

                        $this->assertSame(
                            Imagick::COLORSPACE_CMYK,
                            $result->getImageColorspace(),
                            "{$intent->name} must produce CMYK output."
                        );

                        $this->assertSame(
                            hash('sha256', file_get_contents($this->targetProfile)),
                            hash('sha256', $result->getImageProfile('icc')),
                            "{$intent->name} must preserve the target ICC profile."
                        );

                        $this->assertSame(32, $result->getImageWidth());
                        $this->assertSame(24, $result->getImageHeight());
                    } finally {
                        $result->clear();
                    }
                } finally {
                    $converted?->destroy();
                }
            }
        } finally {
            $image->destroy();
        }
    }
}
