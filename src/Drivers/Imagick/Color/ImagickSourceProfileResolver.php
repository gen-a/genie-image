<?php

declare(strict_types=1);

namespace Genie\Image\Drivers\Imagick\Color;

use Genie\Image\Color\ColorConversionOptions;
use Imagick as NativeImagick;
use InvalidArgumentException;
use RuntimeException;

final class ImagickSourceProfileResolver
{
    /**
     * Path to the built-in sRGB ICC profile.
     */
    private const BUILT_IN_SRGB_PROFILE_PATH
        = __DIR__ . '/../../../Resources/ColorProfiles/sRGB.icc';

    public function __construct(
        private readonly IccProfileReader $iccProfileReader
    ) {}

    /**
     * Determines the effective source ICC profile for an image.
     *
     * Priority:
     * 1. Explicit source profile.
     * 2. Embedded ICC profile.
     * 3. PNG sRGB marker.
     * 4. Configured default profile for untagged RGB.
     */
    public function resolve(
        NativeImagick $image,
        ?string $sRgbProfileOverride,
        ?string $defaultUntaggedRgbSourceProfile,
        ColorConversionOptions $options
    ): ResolvedSourceProfile {
        $profiles = array_map(
            'strtolower',
            $image->getImageProfiles('*', false)
        );

        $hasEmbeddedProfile = in_array('icc', $profiles, true);
        $hasSrgbMarker = $this->hasPngSrgbMarker($image);

        $shouldAssignProfile = false;
        $shouldRemoveEmbeddedProfile = false;
        $shouldRemovePngSrgbMarker = false;

        if ($options->sourceProfile !== null) {
            // Explicit source profile overrides automatic detection.
            $profileData = $this->iccProfileReader->read(
                $options->sourceProfile,
                'Source'
            );

            $shouldAssignProfile = true;
            $shouldRemoveEmbeddedProfile = $hasEmbeddedProfile;
            $shouldRemovePngSrgbMarker = $hasSrgbMarker;

        } elseif ($hasEmbeddedProfile) {
            // Use the embedded ICC profile.
            $embeddedProfile = $image->getImageProfile('icc');

            if ($embeddedProfile === '') {
                throw new RuntimeException(
                    'Unable to retrieve the effective source ICC profile.'
                );
            }

            $profileData = $this->iccProfileReader->validate(
                $embeddedProfile,
                'Embedded source'
            );

            $shouldRemovePngSrgbMarker = $hasSrgbMarker;

        } elseif ($hasSrgbMarker) {
            // Use the configured override or the built-in sRGB profile.
            $sRgbProfilePath = $sRgbProfileOverride
                ?? self::BUILT_IN_SRGB_PROFILE_PATH;

            $profileData = $this->iccProfileReader->read(
                $sRgbProfilePath,
                'sRGB source'
            );

            $shouldAssignProfile = true;
            $shouldRemovePngSrgbMarker = true;

        } else {
            // Untagged RGB requires an explicit user-configured assumption.
            $colorspace = $image->getImageColorspace();

            if ($this->isRgbColorspace($colorspace)) {
                if ($defaultUntaggedRgbSourceProfile === null) {
                    throw new RuntimeException(
                        'No default RGB source profile is configured.'
                    );
                }

                $profileData = $this->iccProfileReader->read(
                    $defaultUntaggedRgbSourceProfile,
                    'Default untagged RGB source'
                );

                $shouldAssignProfile = true;

            } elseif ($colorspace === NativeImagick::COLORSPACE_CMYK) {
                throw new RuntimeException(
                    'Unprofiled CMYK images require an explicit source ICC profile.'
                );

            } else {
                throw new RuntimeException(
                    'An explicit source ICC profile is required for this colorspace.'
                );
            }
        }

        $this->assertSourceProfileMatchesImage(
            $profileData,
            $image
        );

        return new ResolvedSourceProfile(
            profileData: $profileData,
            shouldAssignProfile: $shouldAssignProfile,
            shouldRemoveEmbeddedProfile: $shouldRemoveEmbeddedProfile,
            shouldRemovePngSrgbMarker: $shouldRemovePngSrgbMarker,
        );
    }

    /**
     * Determines whether the image uses an RGB colorspace.
     */
    private function isRgbColorspace(int $colorspace): bool
    {
        $rgbColorspaces = [
            NativeImagick::COLORSPACE_RGB,
        ];

        $srgbConstant = NativeImagick::class . '::COLORSPACE_SRGB';

        if (defined($srgbConstant)) {
            $rgbColorspaces[] = constant($srgbConstant);
        }

        return in_array($colorspace, $rgbColorspaces, true);
    }

    /**
     * Checks whether the image contains a PNG sRGB color-space marker.
     */
    private function hasPngSrgbMarker(NativeImagick $image): bool
    {
        if ($image->getImageFormat() !== 'PNG') {
            return false;
        }

        return $image->getImageProperty('png:sRGB') !== '';
    }

    /**
     * Ensures that the source ICC profile matches the image colorspace.
     */
    private function assertSourceProfileMatchesImage(
        string $profileData,
        NativeImagick $image
    ): void {
        $profileColorSpace = substr($profileData, 16, 4);
        $imageColorSpace = $this->getIccColorSpaceSignature($image);

        if ($profileColorSpace !== $imageColorSpace) {
            throw new InvalidArgumentException(
                sprintf(
                    'Source ICC profile colorspace (%s) does not match image colorspace (%s).',
                    trim($profileColorSpace),
                    trim($imageColorSpace)
                )
            );
        }
    }

    /**
     * Returns the ICC colorspace signature corresponding to the image.
     */
    private function getIccColorSpaceSignature(
        NativeImagick $image
    ): string {
        $colorspace = $image->getImageColorspace();

        if ($this->isRgbColorspace($colorspace)) {
            return 'RGB ';
        }

        $labConstant = NativeImagick::class . '::COLORSPACE_LAB';

        if (defined($labConstant) && $colorspace === constant($labConstant)) {
            return 'Lab ';
        }

        return match ($colorspace) {
            NativeImagick::COLORSPACE_CMYK => 'CMYK',
            NativeImagick::COLORSPACE_GRAY => 'GRAY',
            NativeImagick::COLORSPACE_XYZ => 'XYZ ',

            default => throw new InvalidArgumentException(
                "Unsupported image colorspace: {$colorspace}"
            ),
        };
    }
}
