<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Color;

use Genie\Image\Color\ColorConversionOptions;
use Genie\Image\Color\RenderingIntent;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ColorConversionOptionsTest extends TestCase
{
    public function test_it_uses_default_conversion_options(): void
    {
        $options = new ColorConversionOptions();

        $this->assertNull($options->sourceProfile);

        $this->assertSame(
            RenderingIntent::RelativeColorimetric,
            $options->renderingIntent
        );

        $this->assertTrue($options->blackPointCompensation);
    }

    public function test_it_accepts_custom_conversion_options(): void
    {
        $options = new ColorConversionOptions(
            sourceProfile: '/profiles/AdobeRGB1998.icc',
            renderingIntent: RenderingIntent::Perceptual,
            blackPointCompensation: false
        );

        $this->assertSame(
            '/profiles/AdobeRGB1998.icc',
            $options->sourceProfile
        );

        $this->assertSame(
            RenderingIntent::Perceptual,
            $options->renderingIntent
        );

        $this->assertFalse($options->blackPointCompensation);
    }

    public function test_it_rejects_empty_source_profile(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ColorConversionOptions(sourceProfile: '  ');
    }
}
