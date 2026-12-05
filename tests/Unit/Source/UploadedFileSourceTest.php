<?php

declare(strict_types=1);

namespace Genie\Image\Tests\Unit\Source;

use Genie\Image\Source\UploadedFileSource;
use PHPUnit\Framework\TestCase;
use SplFileInfo;

class UploadedFileSourceTest extends TestCase
{
    private string $fixture;

    protected function setUp(): void
    {
        $this->fixture = dirname(__DIR__, 2) . '/Fixtures/test.txt';
    }

    public function test_it_accepts_spl_file_info(): void
    {
        $file = new SplFileInfo($this->fixture);
        $source = new UploadedFileSource($file);

        $this->assertSame(realpath($this->fixture), $source->getPath());
    }

    public function test_it_returns_correct_mime_type(): void
    {
        $source = new UploadedFileSource(new SplFileInfo($this->fixture));

        $this->assertSame('text/plain', $source->getMimeType());
    }

    public function test_it_returns_correct_file_size(): void
    {
        $source = new UploadedFileSource(new SplFileInfo($this->fixture));

        $this->assertSame(16, $source->getSize());
    }

    public function test_cleanup_does_not_delete_external_file(): void
    {
        $source = new UploadedFileSource(new SplFileInfo($this->fixture));

        $source->cleanup();

        $this->assertFileExists($this->fixture);
    }

    public function test_it_rejects_missing_file(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new UploadedFileSource(new SplFileInfo('/nonexistent/image.jpg'));
    }
}
