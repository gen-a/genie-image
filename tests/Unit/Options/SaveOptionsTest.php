<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Options;

use Genie\Image\Options\SaveOptions;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SaveOptionsTest extends TestCase
{
    public function test_it_uses_default_options(): void
    {
        $options = new SaveOptions();

        $this->assertNull($options->quality);
        $this->assertNull($options->compressionLevel);
    }

    public function test_it_accepts_valid_options(): void
    {
        $options = new SaveOptions(
            quality: 95,
            compressionLevel: 9
        );

        $this->assertSame(95, $options->quality);
        $this->assertSame(9, $options->compressionLevel);
    }

    public function test_it_accepts_boundary_values(): void
    {
        $options = new SaveOptions(
            quality: 0,
            compressionLevel: 0
        );

        $this->assertSame(0, $options->quality);
        $this->assertSame(0, $options->compressionLevel);

        $options = new SaveOptions(
            quality: 100,
            compressionLevel: 9
        );

        $this->assertSame(100, $options->quality);
        $this->assertSame(9, $options->compressionLevel);
    }

    public function test_it_rejects_quality_below_zero(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SaveOptions(quality: -1);
    }

    public function test_it_rejects_quality_above_one_hundred(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SaveOptions(quality: 101);
    }

    public function test_it_rejects_compression_level_below_zero(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SaveOptions(compressionLevel: -1);
    }

    public function test_it_rejects_compression_level_above_nine(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SaveOptions(compressionLevel: 10);
    }
}
