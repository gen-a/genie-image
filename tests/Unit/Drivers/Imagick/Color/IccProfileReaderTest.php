<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Drivers\Imagick\Color;

use Genie\Image\Drivers\Imagick\Color\IccProfileReader;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class IccProfileReaderTest extends TestCase
{
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    /**
     * Creates a minimal structurally valid ICC profile.
     */
    private function createValidProfile(
        int $declaredSize = 128
    ): string {
        $profile = str_repeat("\0", 128);

        // ICC profile size.
        $profile = substr_replace(
            $profile,
            pack('N', $declaredSize),
            0,
            4
        );

        // Mandatory ICC signature.
        return substr_replace(
            $profile,
            'acsp',
            36,
            4
        );
    }

    /**
     * Creates a temporary ICC file.
     */
    private function writeProfile(string $contents): string
    {
        $path = sys_get_temp_dir()
            . '/genie-icc-reader-'
            . bin2hex(random_bytes(8))
            . '.icc';

        $bytesWritten = file_put_contents($path, $contents);

        self::assertSame(strlen($contents), $bytesWritten);

        $this->temporaryFiles[] = $path;

        return $path;
    }

    public function test_it_reads_a_valid_icc_profile(): void
    {
        $profile = $this->createValidProfile();
        $path = $this->writeProfile($profile);

        $reader = new IccProfileReader();

        $result = $reader->read($path, 'Test');

        $this->assertSame($profile, $result);
    }

    public function test_it_removes_trailing_bytes_after_declared_size(): void
    {
        $profile = $this->createValidProfile();

        $profileWithTrailingBytes = $profile . 'trailing-data';

        $reader = new IccProfileReader();

        $result = $reader->validate(
            $profileWithTrailingBytes,
            'Test'
        );

        $this->assertSame($profile, $result);
        $this->assertSame(128, strlen($result));
    }

    public function test_it_rejects_profile_smaller_than_128_bytes(): void
    {
        $reader = new IccProfileReader();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('file is too small');

        $reader->validate(
            str_repeat("\0", 127),
            'Test'
        );
    }

    public function test_it_rejects_profile_without_icc_signature(): void
    {
        $profile = $this->createValidProfile();

        $profile = substr_replace(
            $profile,
            'xxxx',
            36,
            4
        );

        $reader = new IccProfileReader();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('missing ICC signature');

        $reader->validate($profile, 'Test');
    }

    public function test_it_rejects_declared_size_smaller_than_header(): void
    {
        $profile = $this->createValidProfile(127);

        $reader = new IccProfileReader();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('incorrect declared size');

        $reader->validate($profile, 'Test');
    }

    public function test_it_rejects_declared_size_larger_than_file(): void
    {
        $profile = $this->createValidProfile(256);

        $reader = new IccProfileReader();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('incorrect declared size');

        $reader->validate($profile, 'Test');
    }

    public function test_it_rejects_missing_profile_file(): void
    {
        $path = sys_get_temp_dir()
            . '/genie-icc-missing-'
            . bin2hex(random_bytes(8))
            . '.icc';

        $reader = new IccProfileReader();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is not readable');

        $reader->read($path, 'Test');
    }
    public function test_it_rejects_empty_profile_path(): void
    {
        $reader = new IccProfileReader();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is not readable');

        $reader->read('   ', 'Test');
    }
}
