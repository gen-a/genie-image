<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Source;

use Genie\Image\Source\AbstractImageSource;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AbstractImageSourceTest extends TestCase
{
    private function createSource(string $path): AbstractImageSource
    {
        return new class ($path) extends AbstractImageSource {};
    }

    public function test_it_returns_canonical_path(): void
    {
        $path = dirname(__DIR__, 2) . '/Fixtures/test.txt';
        $source = $this->createSource($path);

        $this->assertSame(realpath($path), $source->getPath());
    }

    public function test_it_returns_mime_type(): void
    {
        $path = dirname(__DIR__, 2) . '/Fixtures/test.txt';
        $source = $this->createSource($path);

        $this->assertSame('text/plain', $source->getMimeType());
    }

    public function test_it_returns_file_size(): void
    {
        $path = dirname(__DIR__, 2) . '/Fixtures/test.txt';
        $source = $this->createSource($path);

        $this->assertSame(16, $source->getSize());
    }

    public function test_it_rejects_missing_file(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->createSource('/nonexistent/image.jpg');
    }

    public function test_it_rejects_directory(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->createSource(dirname(__DIR__, 2) . '/Fixtures');
    }

    public function test_cleanup_is_safe_to_call_multiple_times(): void
    {
        $path = dirname(__DIR__, 2) . '/Fixtures/test.txt';
        $source = $this->createSource($path);

        $source->cleanup();
        $source->cleanup();

        $this->assertFileExists($path);
    }
    public function test_it_throws_when_source_file_is_removed(): void
    {
        $path = dirname(__DIR__, 2) . '/Fixtures/test.txt';
        $temporaryPath = sys_get_temp_dir()
            . '/genie-source-test-' . bin2hex(random_bytes(8));

        copy($path, $temporaryPath);

        $source = $this->createSource($temporaryPath);

        unlink($temporaryPath);

        try {
            $source->getMimeType();

            $this->fail('Expected RuntimeException.');
        } catch (\RuntimeException) {
            $this->assertTrue(true);
        }
    }
    public function test_it_throws_when_source_file_is_removed_before_get_size(): void
    {
        $temporaryPath = sys_get_temp_dir()
            . '/genie-source-test-' . bin2hex(random_bytes(8));

        copy(dirname(__DIR__, 2) . '/Fixtures/test.txt', $temporaryPath);

        $source = $this->createSource($temporaryPath);

        unlink($temporaryPath);

        $this->expectException(\RuntimeException::class);

        $source->getSize();
    }
}
