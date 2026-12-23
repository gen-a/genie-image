<?php

declare(strict_types=1);

namespace Genie\Image\Drivers\Contracts;

use Genie\Image\Options\SaveOptions;
use Genie\Image\Color\ColorConversionOptions;
use Genie\Image\Composition\CompositeOperator;
use Genie\Image\Composition\MaskMode;

interface ImageDriverInterface
{
    /**
     * Loads an image from a file.
     */
    public function load(string $path): void;

    /**
     * Creates an independent copy of the current image.
     */
    public function copy(): self;

    /**
     * Resizes the image to the exact specified dimensions without preserving
     * the aspect ratio.
     */
    public function resize(int $width, int $height): void;

    /**
     * Scales the image proportionally to fit within the specified dimensions.
     *
     * The entire image remains visible without cropping.
     */
    public function scaleToFit(int $width, int $height): void;

    /**
     * Scales the image proportionally to cover the specified dimensions.
     *
     * The entire image remains visible and may exceed the target dimensions.
     */
    public function scaleToCover(int $width, int $height): void;

    /**
     * Scales and crops the image to the exact specified dimensions.
     *
     * Offsets define the crop position as normalized values from 0.0 to 1.0.
     * The default position is centered.
     */
    public function cover(
        int $width,
        int $height,
        float $offsetX = 0.5,
        float $offsetY = 0.5
    ): void;

    /**
     * Crops a rectangular region without scaling.
     *
     * Coordinates are specified in pixels.
     */
    public function crop(
        int $width,
        int $height,
        int $x = 0,
        int $y = 0
    ): void;

    /**
     * Composites another image onto the current image.
     *
     * Coordinates specify the top-left position of the source image.
     */
    public function composite(
        ImageDriverInterface $source,
        int $x,
        int $y,
        CompositeOperator $operator
    ): void;

    /**
     * Applies another image as an opacity mask.
     *
     * The mask must have exactly the same dimensions as the current image.
     */
    public function mask(
        ImageDriverInterface $mask,
        MaskMode $mode
    ): void;

    /**
     * Returns the image width in pixels.
     */
    public function getWidth(): int;

    /**
     * Returns the image height in pixels.
     */
    public function getHeight(): int;

    /**
     * Saves the current image to the specified file.
     *
     * Encoding options are applied to the output without modifying
     * the current image state.
     */
    public function save(
        string $path,
        ?SaveOptions $options = null
    ): void;

    /**
     * Converts the image to the specified ICC color profile.
     *
     * Source profile priority:
     * 1. Explicit source profile.
     * 2. Embedded ICC profile.
     * 3. PNG sRGB marker with built-in or overridden sRGB profile.
     * 4. Configured default profile for untagged RGB images.
     */
    public function convertToProfile(
        string $targetProfile,
        ?string $sRgbProfileOverride,
        ?string $defaultUntaggedRgbSourceProfile,
        ColorConversionOptions $options
    ): void;

    /**
     * Releases resources owned by this driver.
     */
    public function destroy(): void;
}
