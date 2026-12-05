<?php

declare(strict_types=1);

namespace Genie\Image\Source\Contracts;

interface ImageSourceInterface
{
    /**
     * Returns the absolute path to the source file.
     */
    public function getPath(): string;

    /**
     * Returns the MIME type detected from the file content.
     */
    public function getMimeType(): string;

    /**
     * Returns the source file size in bytes.
     */
    public function getSize(): int;

    /**
     * Releases resources owned by this source.
     * Must be safe to call multiple times.
     */
    public function cleanup(): void;
}
