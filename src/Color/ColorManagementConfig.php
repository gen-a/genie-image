<?php

declare(strict_types=1);

namespace Genie\Image\Color;

use InvalidArgumentException;

/**
 * Immutable configuration for image color management.
 */
final readonly class ColorManagementConfig
{
    public function __construct(
        public ?string $sRgbProfile = null,
        public ?string $defaultRgbSourceProfile = null,
    ) {
        foreach ([
            'sRGB profile' => $sRgbProfile,
            'Default RGB source profile' => $defaultRgbSourceProfile,
        ] as $label => $path) {
            if ($path !== null && trim($path) === '') {
                throw new InvalidArgumentException(
                    "{$label} path cannot be empty."
                );
            }
        }
    }
}