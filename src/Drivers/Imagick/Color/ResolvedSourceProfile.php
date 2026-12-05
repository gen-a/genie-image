<?php

declare(strict_types=1);

namespace Genie\Image\Drivers\Imagick\Color;

final readonly class ResolvedSourceProfile
{
    public function __construct(
        public string $profileData,
        public bool $shouldAssignProfile,
        public bool $shouldRemoveEmbeddedProfile,
        public bool $shouldRemovePngSrgbMarker,
    ) {
    }
}
