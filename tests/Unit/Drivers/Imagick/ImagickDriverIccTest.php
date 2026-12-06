<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Drivers\Imagick;

use Genie\Image\Drivers\Imagick\ImagickDriver;
use Genie\Image\Options\SaveOptions;
use Imagick;
use ImagickPixel;
use PHPUnit\Framework\TestCase;

class ImagickDriverIccTest extends TestCase
{
    private const ICC_PATH =  __DIR__ . '/../../../../src/Resources/ColorProfiles/sRGB.icc';

    private string $sourcePath;

    private array $outputPaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sourcePath = sys_get_temp_dir()
            . '/genie-icc-source-'
            . bin2hex(random_bytes(8))
            . '.png';

        $profile = file_get_contents(self::ICC_PATH);

        self::assertNotFalse($profile);

        $image = new Imagick();
        $image->newImage(
            120,
            80,
            new ImagickPixel('#789abc')
        );

        $image->setImageFormat('PNG');
        $image->setImageProfile('icc', $profile);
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
            . '/genie-icc-output-'
            . bin2hex(random_bytes(8))
            . '.' . $extension;

        $this->outputPaths[] = $path;

        return $path;
    }

    private function assertHasIccProfile(string $path): void
    {
        $image = new Imagick($path);

        try {
            $profiles = array_map(
                'strtolower',
                $image->getImageProfiles('*', false)
            );

            $this->assertContains('icc', $profiles);
        } finally {
            $image->clear();
        }
    }

    public function test_it_preserves_icc_profile_when_saving_png(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->sourcePath);

            $path = $this->outputPath('png');

            $driver->save(
                $path,
                new SaveOptions(compressionLevel: 9)
            );

            $this->assertHasIccProfile($path);
        } finally {
            $driver->destroy();
        }
    }

    public function test_it_preserves_icc_profile_when_saving_jpeg(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->sourcePath);

            $path = $this->outputPath('jpg');

            $driver->save(
                $path,
                new SaveOptions(quality: 95)
            );

            $this->assertHasIccProfile($path);
        } finally {
            $driver->destroy();
        }
    }

    public function test_it_preserves_icc_profile_after_transformation(): void
    {
        $driver = new ImagickDriver();

        try {
            $driver->load($this->sourcePath);

            $copy = $driver->copy();

            try {
                $copy->scaleToFit(60, 60);

                $path = $this->outputPath('png');

                $copy->save($path);

                $this->assertHasIccProfile($path);
            } finally {
                $copy->destroy();
            }
        } finally {
            $driver->destroy();
        }
    }
}
