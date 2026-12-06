<?php

declare(strict_types=1);

namespace Genie\Image\Composition;

/**
 * Defines how a mask determines image opacity.
 */
enum MaskMode
{
    /**
     * Uses the mask alpha channel.
     */
    case Alpha;

    /**
     * Uses mask luminance:
     * white = opaque, black = transparent.
     */
    case Luminance;
}
