<?php

declare(strict_types=1);

namespace Genie\Image\Source;

use Genie\Image\Source\Contracts\ImageSourceInterface;
use RuntimeException;
use InvalidArgumentException;

abstract class AbstractImageSource implements ImageSourceInterface
{
    protected string $path;

    public function __construct(string $path)
    {
        $realPath = realpath($path);

        if ($realPath === false) {
            throw new InvalidArgumentException(
                "Image source does not exist: {$path}"
            );
        }

        if (!is_file($realPath)) {
            throw new InvalidArgumentException(
                "Image source is not a regular file: {$realPath}"
            );
        }

        if (!is_readable($realPath)) {
            throw new RuntimeException(
                "Image source is not readable: {$realPath}"
            );
        }

        $this->path = $realPath;
    }

    /**
     * Returns the absolute canonical path to the source file.
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Returns the MIME type detected from the file content.
     */
    public function getMimeType(): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = @$finfo->file($this->path);

        if ($mimeType === false) {
            throw new RuntimeException(
                "Unable to determine MIME type: {$this->path}"
            );
        }

        return $mimeType;
    }

    /**
     * Returns the source file size in bytes.
     */
    public function getSize(): int
    {
        $size = @filesize($this->path);

        if ($size === false) {
            throw new RuntimeException(
                "Unable to determine file size: {$this->path}"
            );
        }

        return $size;
    }

    /**
     * Releases resources owned by this source.
     */
    public function cleanup(): void
    {
        // No resources to release by default.
    }
}
