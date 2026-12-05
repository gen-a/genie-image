<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Color;

use Genie\Image\Color\ColorManagementConfig;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ColorManagementConfigTest extends TestCase
{
    public function test_it_uses_null_as_default_profiles(): void
    {
        $config = new ColorManagementConfig();

        $this->assertNull($config->sRgbProfile);
        $this->assertNull($config->defaultRgbSourceProfile);
    }

    public function test_it_accepts_custom_profiles(): void
    {
        $config = new ColorManagementConfig(
            sRgbProfile: '/profiles/sRGBColorSpaceProfile.icm',
            defaultRgbSourceProfile: '/profiles/AdobeRGB1998.icc'
        );

        $this->assertSame(
            '/profiles/sRGBColorSpaceProfile.icm',
            $config->sRgbProfile
        );

        $this->assertSame(
            '/profiles/AdobeRGB1998.icc',
            $config->defaultRgbSourceProfile
        );
    }

    public function test_it_accepts_only_srgb_profile(): void
    {
        $config = new ColorManagementConfig(
            sRgbProfile: '/profiles/sRGBColorSpaceProfile.icm'
        );

        $this->assertNotNull($config->sRgbProfile);
        $this->assertNull($config->defaultRgbSourceProfile);
    }

    public function test_it_accepts_only_default_rgb_profile(): void
    {
        $config = new ColorManagementConfig(
            defaultRgbSourceProfile: '/profiles/AdobeRGB1998.icc'
        );

        $this->assertNull($config->sRgbProfile);
        $this->assertNotNull($config->defaultRgbSourceProfile);
    }

    public function test_it_rejects_empty_srgb_profile_path(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ColorManagementConfig(sRgbProfile: '  ');
    }

    public function test_it_rejects_empty_default_rgb_profile_path(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ColorManagementConfig(defaultRgbSourceProfile: '  ');
    }
}