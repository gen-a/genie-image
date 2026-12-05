<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Source;

use Genie\Image\Source\LocalFileSource;
use PHPUnit\Framework\TestCase;

class LocalFileSourceTest extends TestCase
{
    private string $fixture;

    protected function setUp(): void
    {
        $this->fixture = dirname(__DIR__, 2) . '/Fixtures/test.txt';
    }

    public function test_it_returns_absolute_canonical_path(): void
    {
        $source = new LocalFileSource($this->fixture);

        $this->assertSame(
            realpath($this->fixture),
            $source->getPath()
        );
    }

    public function test_it_returns_correct_mime_type(): void
    {
        $source = new LocalFileSource($this->fixture);

        $this->assertSame('text/plain', $source->getMimeType());
    }

    public function test_it_returns_correct_file_size(): void
    {
        $source = new LocalFileSource($this->fixture);

        $this->assertSame(16, $source->getSize());
    }

    public function test_cleanup_does_not_delete_original_file(): void
    {
        $source = new LocalFileSource($this->fixture);

        $source->cleanup();

        $this->assertFileExists($this->fixture);
    }

    public function test_it_accepts_relative_path(): void
    {
        $relativePath = 'tests/Fixtures/test.txt';

        $source = new LocalFileSource($relativePath);

        $this->assertSame(
            realpath($relativePath),
            $source->getPath()
        );
    }
}
