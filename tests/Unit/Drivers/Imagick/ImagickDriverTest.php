<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Drivers\Imagick;

use Genie\Image\Drivers\Imagick\ImagickDriver;
use Imagick;
use LogicException;
use RuntimeException;
use PHPUnit\Framework\TestCase;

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
}
