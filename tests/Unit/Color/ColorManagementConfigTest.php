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

        $this->assertNull($config->sRgbProfileOverride);
        $this->assertNull($config->defaultUntaggedRgbSourceProfile);
    }

    public function test_it_accepts_custom_profiles(): void
    {
        $config = new ColorManagementConfig(
            sRgbProfileOverride: '/profiles/custom-sRGB.icc',
            defaultUntaggedRgbSourceProfile: '/profiles/AdobeRGB1998.icc'
        );

        $this->assertSame(
            '/profiles/custom-sRGB.icc',
            $config->sRgbProfileOverride
        );

        $this->assertSame(
            '/profiles/AdobeRGB1998.icc',
            $config->defaultUntaggedRgbSourceProfile
        );
    }

    public function test_it_accepts_only_srgb_profile_override(): void
    {
        $config = new ColorManagementConfig(
            sRgbProfileOverride: '/profiles/custom-sRGB.icc'
        );

        $this->assertNotNull($config->sRgbProfileOverride);
        $this->assertNull($config->defaultUntaggedRgbSourceProfile);
    }

    public function test_it_accepts_only_default_untagged_rgb_profile(): void
    {
        $config = new ColorManagementConfig(
            defaultUntaggedRgbSourceProfile: '/profiles/AdobeRGB1998.icc'
        );

        $this->assertNull($config->sRgbProfileOverride);
        $this->assertNotNull($config->defaultUntaggedRgbSourceProfile);
    }

    public function test_it_rejects_empty_srgb_profile_override_path(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ColorManagementConfig(sRgbProfileOverride: '  ');
    }

    public function test_it_rejects_empty_default_untagged_rgb_profile_path(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ColorManagementConfig(
            defaultUntaggedRgbSourceProfile: '  '
        );
    }
}
