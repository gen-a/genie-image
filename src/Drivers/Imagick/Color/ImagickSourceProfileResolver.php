<?php

declare(strict_types=1);

namespace Genie\Image\Drivers\Imagick\Color;

use Genie\Image\Color\ColorConversionOptions;
use Imagick as NativeImagick;
use InvalidArgumentException;
use RuntimeException;

final class ImagickSourceProfileResolver
{
    public function __construct(
        private readonly IccProfileReader $iccProfileReader
    ) {
    }
        public function resolve(
        NativeImagick $image,
        ?string $sRgbProfile,
        ?string $defaultRgbSourceProfile,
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
            $profileData = $this->iccProfileReader->read(
                $options->sourceProfile,
                'Source'
            );

            $shouldAssignProfile = true;
            $shouldRemoveEmbeddedProfile = $hasEmbeddedProfile;
            $shouldRemovePngSrgbMarker = $hasSrgbMarker;

        } elseif ($hasEmbeddedProfile) {
            $embeddedProfile = $image->getImageProfile('icc');

            if (!is_string($embeddedProfile) || $embeddedProfile === '') {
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
            if ($sRgbProfile === null) {
                throw new RuntimeException(
                    'PNG declares sRGB, but no sRGB ICC profile is configured.'
                );
            }

            $profileData = $this->iccProfileReader->read(
                $sRgbProfile,
                'sRGB source'
            );

            $shouldAssignProfile = true;
            $shouldRemovePngSrgbMarker = true;

        } else {
            $colorspace = $image->getImageColorspace();

            if ($this->isRgbColorspace($colorspace)) {
                if ($defaultRgbSourceProfile === null) {
                    throw new RuntimeException(
                        'No default RGB source profile is configured.'
                    );
                }

                $profileData = $this->iccProfileReader->read(
                    $defaultRgbSourceProfile,
                    'Default RGB source'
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

        return $image->getImageProperty('png:sRGB') !== false;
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

        return match ($colorspace) {
            NativeImagick::COLORSPACE_CMYK => 'CMYK',
            NativeImagick::COLORSPACE_GRAY => 'GRAY',
            NativeImagick::COLORSPACE_LAB => 'Lab ',
            NativeImagick::COLORSPACE_XYZ => 'XYZ ',

            default => throw new InvalidArgumentException(
                "Unsupported image colorspace: {$colorspace}"
            ),
        };
    }
}