<?php

declare(strict_types=1);

namespace Genie\Image\Drivers\Imagick\Color;

use InvalidArgumentException;
use RuntimeException;

final class IccProfileReader
{
    /**
     * Reads and validates an ICC profile from a file.
     */
    public function read(string $path, string $label): string
    {
        if (
            trim($path) === ''
            || !is_file($path)
            || !is_readable($path)
        ) {
            throw new InvalidArgumentException(
                "{$label} ICC profile is not readable: {$path}"
            );
        }

        $profile = @file_get_contents($path);

        if ($profile === false) {
            throw new RuntimeException(
                "Unable to read {$label} ICC profile: {$path}"
            );
        }

        return $this->validate($profile, $label);
    }

    /**
     * Validates ICC profile data and removes trailing bytes.
     */
    public function validate(string $profile, string $label): string
    {
        if (strlen($profile) < 128) {
            throw new InvalidArgumentException(
                "Invalid {$label} ICC profile: file is too small."
            );
        }

        if (substr($profile, 36, 4) !== 'acsp') {
            throw new InvalidArgumentException(
                "Invalid {$label} ICC profile: missing ICC signature."
            );
        }

        $header = unpack('Nsize', substr($profile, 0, 4));

        if ($header === false || !isset($header['size'])) {
            throw new InvalidArgumentException(
                "Invalid {$label} ICC profile: unable to read declared size."
            );
        }

        $declaredSize = $header['size'];

        if (
            $declaredSize < 128
            || $declaredSize > strlen($profile)
        ) {
            throw new InvalidArgumentException(
                "Invalid {$label} ICC profile: incorrect declared size."
            );
        }

        return substr($profile, 0, $declaredSize);
    }
}
