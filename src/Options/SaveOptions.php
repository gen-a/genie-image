<?php

declare(strict_types=1);

namespace Genie\Image\Options;

use InvalidArgumentException;

/**
 * Immutable options for image encoding and saving.
 */
final readonly class SaveOptions
{
    public function __construct(
        public ?int $quality = null,
        public ?int $compressionLevel = null,
    ) {
        if (
            $quality !== null &&
            ($quality < 0 || $quality > 100)
        ) {
            throw new InvalidArgumentException(
                'Quality must be between 0 and 100.'
            );
        }

        if (
            $compressionLevel !== null &&
            ($compressionLevel < 0 || $compressionLevel > 9)
        ) {
            throw new InvalidArgumentException(
                'Compression level must be between 0 and 9.'
            );
        }
    }
}
