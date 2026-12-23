<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Source;

use Genie\Image\Source\Base64Source;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class Base64SourceTest extends TestCase
{
    private string $tempDirectory;

    protected function setUp(): void
    {
        $this->tempDirectory = sys_get_temp_dir()
            . '/genie-image-tests-' . bin2hex(random_bytes(8));

        mkdir($this->tempDirectory, 0o700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDirectory . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        if (is_dir($this->tempDirectory)) {
            rmdir($this->tempDirectory);
        }
    }

    public function test_it_creates_temporary_file_from_base64(): void
    {
        $data = base64_encode('Genie Image test');

        $source = new Base64Source($data, $this->tempDirectory);

        $this->assertFileExists($source->getPath());
        $this->assertSame('Genie Image test', file_get_contents($source->getPath()));

        $source->cleanup();
    }

    public function test_it_accepts_data_uri(): void
    {
        $data = 'data:text/plain;base64,' . base64_encode('Genie Image test');

        $source = new Base64Source($data, $this->tempDirectory);

        $this->assertSame('text/plain', $source->getMimeType());

        $source->cleanup();
    }

    public function test_it_returns_same_path_on_repeated_calls(): void
    {
        $source = new Base64Source(
            base64_encode('Genie Image test'),
            $this->tempDirectory
        );

        $this->assertSame($source->getPath(), $source->getPath());

        $source->cleanup();
    }

    public function test_cleanup_removes_temporary_file(): void
    {
        $source = new Base64Source(
            base64_encode('Genie Image test'),
            $this->tempDirectory
        );

        $path = $source->getPath();

        $source->cleanup();

        $this->assertFileDoesNotExist($path);
    }

    public function test_cleanup_is_safe_to_call_multiple_times(): void
    {
        $source = new Base64Source(
            base64_encode('Genie Image test'),
            $this->tempDirectory
        );

        $source->cleanup();
        $source->cleanup();

        $this->assertDirectoryExists($this->tempDirectory);
    }

    public function test_it_rejects_empty_data(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Base64Source('', $this->tempDirectory);
    }

    public function test_it_rejects_invalid_base64(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Base64Source('not-valid-base64!!!', $this->tempDirectory);
    }

    public function test_it_rejects_data_exceeding_maximum_size(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Base64Source(
            base64_encode(str_repeat('A', 1024)),
            $this->tempDirectory,
            100
        );
    }
    public function test_it_accepts_valid_image_data_uri(): void
    {
        $data = 'data:image/png;base64,' . base64_encode('Genie Image test');

        $source = new Base64Source($data, $this->tempDirectory);

        $this->assertSame('text/plain', $source->getMimeType());

        $source->cleanup();
    }

    public function test_it_rejects_malformed_data_uri_header(): void
    {
        $data = 'data:;base64,' . base64_encode('Genie Image test');

        $this->expectException(InvalidArgumentException::class);

        new Base64Source($data, $this->tempDirectory);
    }

    public function test_it_rejects_data_uri_without_base64_encoding(): void
    {
        $data = 'data:image/png,Genie Image test';

        $this->expectException(InvalidArgumentException::class);

        new Base64Source($data, $this->tempDirectory);
    }
    public function test_it_creates_only_one_temporary_file(): void
    {
        $source = new Base64Source(
            base64_encode('Genie Image test'),
            $this->tempDirectory
        );

        $files = glob($this->tempDirectory . '/genie_*') ?: [];

        $this->assertCount(1, $files);
        $this->assertSame($source->getPath(), $files[0]);

        $source->cleanup();
    }

    public function test_destructor_removes_temporary_file(): void
    {
        $source = new Base64Source(
            base64_encode('Genie Image test'),
            $this->tempDirectory
        );

        $path = $source->getPath();

        $this->assertFileExists($path);

        unset($source);

        $this->assertFileDoesNotExist($path);
    }
    public function test_it_rejects_non_positive_maximum_size(): void
    {
        foreach ([0, -1] as $maxSize) {
            try {
                new Base64Source(
                    base64_encode('test'),
                    $this->tempDirectory,
                    $maxSize
                );

                $this->fail('Expected InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_it_accepts_data_at_exact_maximum_size(): void
    {
        $data = 'Genie Image test';

        $source = new Base64Source(
            base64_encode($data),
            $this->tempDirectory,
            strlen($data)
        );

        $this->assertSame($data, file_get_contents($source->getPath()));

        $source->cleanup();
    }
    public function test_it_rejects_temp_directory_inside_regular_file(): void
    {
        $blockingFile = $this->tempDirectory . '/blocker';

        file_put_contents($blockingFile, 'not a directory');

        $invalidDirectory = $blockingFile . '/nested';

        $this->expectException(\RuntimeException::class);

        new Base64Source(
            base64_encode('test'),
            $invalidDirectory
        );
    }
    public function test_it_accepts_base64_with_whitespace(): void
    {
        $encoded = base64_encode('Genie Image test');
        $data = chunk_split($encoded, 4, "\n");

        $source = new Base64Source($data, $this->tempDirectory);

        $this->assertSame(
            'Genie Image test',
            file_get_contents($source->getPath())
        );

        $source->cleanup();
    }
}
