<?php

declare(strict_types=1);

namespace Genie\Image\Color;

/**
 * Defines the rendering intent used for ICC color conversion.
 */
enum RenderingIntent: string
{
    /**
     * Preserves visual relationships between colors.
     */
    case Perceptual = 'perceptual';

    /**
     * Preserves color accuracy for in-gamut colors.
     */
    case RelativeColorimetric = 'relative-colorimetric';

    /**
     * Prioritizes saturation over color accuracy.
     */
    case Saturation = 'saturation';

    /**
     * Preserves the absolute colorimetric relationship,
     * including the reference white.
     */
    case AbsoluteColorimetric = 'absolute-colorimetric';
}
