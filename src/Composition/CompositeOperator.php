<?php

declare(strict_types=1);

namespace Genie\Image\Composition;

/**
 * Defines the compositing operator used to combine images.
 */
enum CompositeOperator
{
    /**
     * Standard alpha compositing.
     */
    case Over;

    /**
     * Multiply source and destination colors.
     */
    case Multiply;

    /**
     * Screen source and destination colors.
     */
    case Screen;

    /**
     * Add source and destination colors.
     */
    case Plus;

    /**
     * Replace destination pixels with source pixels.
     */
    case Copy;
}
