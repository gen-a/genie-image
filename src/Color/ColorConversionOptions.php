<?php

declare(strict_types=1);

namespace Genie\Image\Color;

use InvalidArgumentException;

/**
 * Immutable options for ICC color conversion.
 */
final readonly class ColorConversionOptions
{
    public function __construct(
        public ?string $sourceProfile = null,
        public RenderingIntent $renderingIntent = RenderingIntent::RelativeColorimetric,
        public bool $blackPointCompensation = true,
    ) {
        if (
            $sourceProfile !== null
            && trim($sourceProfile) === ''
        ) {
            throw new InvalidArgumentException(
                'Source profile path cannot be empty.'
            );
        }
    }
}
