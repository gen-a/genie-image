<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Drivers\Imagick\Color;

use Genie\Image\Color\ColorConversionOptions;
use Genie\Image\Drivers\Imagick\Color\IccProfileReader;
use Genie\Image\Drivers\Imagick\Color\ImagickSourceProfileResolver;
use Imagick;
use ImagickPixel;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ImagickSourceProfileResolverTest extends TestCase
{
    private string $sRgbProfile;
    private string $adobeRgbProfile;
    private string $cmykProfile;

    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $directory = dirname(__DIR__, 4) . '/Fixtures/ColorProfiles';

        $this->sRgbProfile = $directory
            . '/sRGBColorSpaceProfile.icm';

        $this->adobeRgbProfile = $directory
            . '/AdobeRGB1998.icc';

        $this->cmykProfile = $directory
            . '/CoatedFOGRA39.icc';

        self::assertFileIsReadable($this->sRgbProfile);
        self::assertFileIsReadable($this->adobeRgbProfile);
        self::assertFileIsReadable($this->cmykProfile);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    private function createResolver(): ImagickSourceProfileResolver
    {
        return new ImagickSourceProfileResolver(
            new IccProfileReader()
        );
    }

    private function createRgbImage(): Imagick
    {
        $image = new Imagick();

        $image->newImage(
            8,
            8,
            new ImagickPixel('#789abc')
        );

        $image->setImageFormat('TIFF');

        return $image;
    }

    private function createPngWithSrgbMarker(): Imagick
    {
        $path = sys_get_temp_dir()
            . '/genie-resolver-srgb-'
            . bin2hex(random_bytes(8))
            . '.png';

        $this->temporaryFiles[] = $path;

        $source = new Imagick();

        try {
            $source->newImage(
                8,
                8,
                new ImagickPixel('#789abc')
            );

            $source->setImageFormat('PNG');

            $source->profileImage(
                'icc',
                file_get_contents($this->sRgbProfile)
            );

            $source->writeImage($path);
        } finally {
            $source->clear();
        }

        return new Imagick($path);
    }
   
    private function assertProfileEquals(
        string $expectedPath,
        string $actualData
    ): void {
        $reader = new IccProfileReader();

        $expectedData = $reader->read(
            $expectedPath,
            'Expected'
        );

        self::assertSame(
            hash('sha256', $expectedData),
            hash('sha256', $actualData)
        );
    }

    public function test_it_resolves_embedded_icc_profile(): void
    {
        $image = $this->createRgbImage();

        $image->profileImage(
            'icc',
            file_get_contents($this->sRgbProfile)
        );

        try {
            $resolved = $this->createResolver()->resolve(
                $image,
                null,
                null,
                new ColorConversionOptions()
            );

            $this->assertProfileEquals(
                $this->sRgbProfile,
                $resolved->profileData
            );

            $this->assertFalse($resolved->shouldAssignProfile);
            $this->assertFalse($resolved->shouldRemoveEmbeddedProfile);
            $this->assertFalse($resolved->shouldRemovePngSrgbMarker);
        } finally {
            $image->clear();
        }
    }

    public function test_explicit_profile_overrides_embedded_icc(): void
    {
        $image = $this->createRgbImage();

        $image->profileImage(
            'icc',
            file_get_contents($this->sRgbProfile)
        );

        try {
            $resolved = $this->createResolver()->resolve(
                $image,
                null,
                null,
                new ColorConversionOptions(
                    sourceProfile: $this->adobeRgbProfile
                )
            );

            $this->assertProfileEquals(
                $this->adobeRgbProfile,
                $resolved->profileData
            );

            $this->assertTrue($resolved->shouldAssignProfile);
            $this->assertTrue($resolved->shouldRemoveEmbeddedProfile);
            $this->assertFalse($resolved->shouldRemovePngSrgbMarker);
        } finally {
            $image->clear();
        }
    }

    public function test_it_resolves_png_srgb_marker(): void
    {
        $image = $this->createPngWithSrgbMarker();

        try {
            $this->assertNotFalse(
                $image->getImageProperty('png:sRGB')
            );

            $resolved = $this->createResolver()->resolve(
                $image,
                $this->sRgbProfile,
                $this->adobeRgbProfile,
                new ColorConversionOptions()
            );

            $this->assertProfileEquals(
                $this->sRgbProfile,
                $resolved->profileData
            );

            $this->assertTrue($resolved->shouldAssignProfile);
            $this->assertFalse($resolved->shouldRemoveEmbeddedProfile);
            $this->assertTrue($resolved->shouldRemovePngSrgbMarker);
        } finally {
            $image->clear();
        }
    }

    public function test_explicit_profile_overrides_png_srgb_marker(): void
    {
        $image = $this->createPngWithSrgbMarker();

        try {
            $resolved = $this->createResolver()->resolve(
                $image,
                $this->sRgbProfile,
                $this->adobeRgbProfile,
                new ColorConversionOptions(
                    sourceProfile: $this->adobeRgbProfile
                )
            );

            $this->assertProfileEquals(
                $this->adobeRgbProfile,
                $resolved->profileData
            );

            $this->assertTrue($resolved->shouldAssignProfile);
            $this->assertFalse($resolved->shouldRemoveEmbeddedProfile);
            $this->assertTrue($resolved->shouldRemovePngSrgbMarker);
        } finally {
            $image->clear();
        }
    }

    public function test_it_uses_builtin_srgb_profile_for_png_srgb_marker(): void
    {
        $image = $this->createPngWithSrgbMarker();

        $builtInProfilePath = dirname(__DIR__, 5)
            . '/src/Resources/ColorProfiles/sRGB.icc';

        try {
            $this->assertFileIsReadable($builtInProfilePath);

            $resolved = $this->createResolver()->resolve(
                $image,
                null,
                $this->adobeRgbProfile,
                new ColorConversionOptions()
            );

            $this->assertProfileEquals(
                $builtInProfilePath,
                $resolved->profileData
            );

            $this->assertTrue($resolved->shouldAssignProfile);
            $this->assertFalse($resolved->shouldRemoveEmbeddedProfile);
            $this->assertTrue($resolved->shouldRemovePngSrgbMarker);
        } finally {
            $image->clear();
        }
    }

    public function test_it_uses_default_profile_for_unprofiled_rgb(): void
    {
        $image = $this->createRgbImage();

        try {
            $resolved = $this->createResolver()->resolve(
                $image,
                null,
                $this->adobeRgbProfile,
                new ColorConversionOptions()
            );

            $this->assertProfileEquals(
                $this->adobeRgbProfile,
                $resolved->profileData
            );

            $this->assertTrue($resolved->shouldAssignProfile);
            $this->assertFalse($resolved->shouldRemoveEmbeddedProfile);
            $this->assertFalse($resolved->shouldRemovePngSrgbMarker);
        } finally {
            $image->clear();
        }
    }

    public function test_it_rejects_unprofiled_cmyk(): void
    {
        $image = $this->createRgbImage();
        $image->transformImageColorspace(
            Imagick::COLORSPACE_CMYK
        );

        try {
            $this->expectException(RuntimeException::class);

            $this->expectExceptionMessage(
                'Unprofiled CMYK images require an explicit source ICC profile.'
            );

            $this->createResolver()->resolve(
                $image,
                null,
                $this->sRgbProfile,
                new ColorConversionOptions()
            );
        } finally {
            $image->clear();
        }
    }

    public function test_it_rejects_profile_with_mismatched_colorspace(): void
    {
        $image = $this->createRgbImage();

        try {
            $this->expectException(InvalidArgumentException::class);

            $this->expectExceptionMessage(
                'does not match image colorspace'
            );

            $this->createResolver()->resolve(
                $image,
                null,
                null,
                new ColorConversionOptions(
                    sourceProfile: $this->cmykProfile
                )
            );
        } finally {
            $image->clear();
        }
    }
    public function test_it_rejects_unprofiled_rgb_without_default_profile(): void
    {
        $image = $this->createRgbImage();

        try {
            $this->expectException(RuntimeException::class);

            $this->expectExceptionMessage(
                'No default RGB source profile is configured.'
            );

            $this->createResolver()->resolve(
                $image,
                null,
                null,
                new ColorConversionOptions()
            );
        } finally {
            $image->clear();
        }
    }
}
