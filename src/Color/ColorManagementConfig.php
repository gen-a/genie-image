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
        public ?string $sRgbProfileOverride = null,
        public ?string $defaultUntaggedRgbSourceProfile = null,
    ) {
        foreach ([
            'sRGB profile override' => $sRgbProfileOverride,
            'Default untagged RGB source profile'
                => $defaultUntaggedRgbSourceProfile,
        ] as $label => $path) {
            if ($path !== null && trim($path) === '') {
                throw new InvalidArgumentException(
                    "{$label} path cannot be empty."
                );
            }
        }
    }
}
