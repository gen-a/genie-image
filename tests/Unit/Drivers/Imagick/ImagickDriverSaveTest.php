<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Drivers\Imagick;

use Genie\Image\Drivers\Imagick\ImagickDriver;
use Genie\Image\Options\SaveOptions;
use Imagick;
use ImagickPixel;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ImagickDriverSaveTest extends TestCase
{
    private string $sourcePath;

    private array $outputPaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sourcePath = sys_get_temp_dir()
            . '/genie-save-source-' . bin2hex(random_bytes(8)) . '.png';

        $image = new Imagick();
        $image->newImage(12, 8, new ImagickPixel('white'));
        $image->setImageFormat('png');
        $image->writeImage($this->sourcePath);
        $image->clear();
    }

    protected function tearDown(): void
    {
        if (is_file($this->sourcePath)) {
            unlink($this->sourcePath);
        }

        foreach ($this->outputPaths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    private function outputPath(string $extension): string
    {
        $path = sys_get_temp_dir()
            . '/genie-save-output-' . bin2hex(random_bytes(8))
            . '.' . $extension;

        $this->outputPaths[] = $path;

        return $path;
    }

    public function test_it_saves_jpeg_with_quality(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->sourcePath);

            $path = $this->outputPath('jpg');

            $driver->save(
                $path,
                new SaveOptions(quality: 90)
            );

            $this->assertFileExists($path);

            $saved = new Imagick($path);

            try {
                $this->assertSame('JPEG', $saved->getImageFormat());
                $this->assertSame(12, $saved->getImageWidth());
                $this->assertSame(8, $saved->getImageHeight());
            } finally {
                $saved->clear();
            }
        } finally {
            $driver->destroy();
        }
    }

    public function test_it_saves_png_with_compression_level(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->sourcePath);

            $path = $this->outputPath('png');

            $driver->save(
                $path,
                new SaveOptions(compressionLevel: 9)
            );

            $this->assertFileExists($path);

            $saved = new Imagick($path);

            try {
                $this->assertSame('PNG', $saved->getImageFormat());
                $this->assertSame(12, $saved->getImageWidth());
                $this->assertSame(8, $saved->getImageHeight());
            } finally {
                $saved->clear();
            }
        } finally {
            $driver->destroy();
        }
    }

    public function test_it_rejects_quality_for_png(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->sourcePath);

            $this->expectException(InvalidArgumentException::class);

            $driver->save(
                $this->outputPath('png'),
                new SaveOptions(quality: 90)
            );
        } finally {
            $driver->destroy();
        }
    }

    public function test_it_rejects_compression_level_for_jpeg(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->sourcePath);

            $this->expectException(InvalidArgumentException::class);

            $driver->save(
                $this->outputPath('jpg'),
                new SaveOptions(compressionLevel: 9)
            );
        } finally {
            $driver->destroy();
        }
    }

    public function test_it_rejects_unsupported_output_format(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->sourcePath);

            $this->expectException(InvalidArgumentException::class);

            $driver->save($this->outputPath('unknown'));
        } finally {
            $driver->destroy();
        }
    }

    public function test_multiple_saves_do_not_modify_current_image(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->sourcePath);

            $driver->save(
                $this->outputPath('jpg'),
                new SaveOptions(quality: 90)
            );

            $driver->save(
                $this->outputPath('png'),
                new SaveOptions(compressionLevel: 9)
            );

            $this->assertSame(12, $driver->getWidth());
            $this->assertSame(8, $driver->getHeight());
        } finally {
            $driver->destroy();
        }
    }
}
