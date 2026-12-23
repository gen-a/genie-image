<?php

declare(strict_types=1);

namespace Genie\Image\Drivers\Imagick;

use Genie\Image\Drivers\Imagick\Color\IccProfileReader;
use Genie\Image\Drivers\Contracts\ImageDriverInterface;
use Genie\Image\Composition\CompositeOperator;
use Genie\Image\Composition\MaskMode;
use Imagick as NativeImagick;
use LogicException;
use RuntimeException;
use Throwable;
use InvalidArgumentException;
use Genie\Image\Options\SaveOptions;
use Genie\Image\Color\ColorConversionOptions;
use Genie\Image\Color\RenderingIntent;
use Genie\Image\Drivers\Imagick\Color\ImagickSourceProfileResolver;

class ImagickDriver implements ImageDriverInterface
{
    private readonly IccProfileReader $iccProfileReader;

    private readonly ImagickSourceProfileResolver $sourceProfileResolver;

    private ?NativeImagick $image = null;

    private bool $destroyed = false;

    public function __construct()
    {
        $this->iccProfileReader = new IccProfileReader();

        $this->sourceProfileResolver = new ImagickSourceProfileResolver(
            $this->iccProfileReader
        );
    }

    /**
     * Loads an image from a file.
     */
    public function load(string $path): void
    {
        $this->assertNotDestroyed();

        if ($this->image !== null) {
            throw new LogicException(
                'Image has already been loaded.'
            );
        }

        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException(
                "Unable to open image file: {$path}"
            );
        }

        $image = new NativeImagick();

        try {
            if (!$image->readImageFile($handle)) {
                throw new RuntimeException(
                    "Unable to read image file: {$path}"
                );
            }

            $image->setIteratorIndex(0);

            $this->normalizeOrientation($image);

            $this->image = $image;
        } catch (Throwable $exception) {
            $image->clear();

            throw new RuntimeException(
                "Unable to load image: {$path}",
                0,
                $exception
            );
        } finally {
            fclose($handle);
        }
    }

    /**
     * Creates an independent copy of the current image.
     */
    public function copy(): self
    {
        $copy = new self();

        try {
            $copy->image = clone $this->getLoadedImage();
        } catch (Throwable $exception) {
            $copy->destroy();

            throw new RuntimeException(
                'Unable to copy image.',
                0,
                $exception
            );
        }

        return $copy;
    }

    /**
     * Composites another image onto this image at the given position.
     *
     * Coordinates are measured from the top-left corner of the destination.
     * Parts of the source image outside the destination canvas are clipped.
     */
    public function composite(
        ImageDriverInterface $source,
        int $x,
        int $y,
        CompositeOperator $operator
    ): void {
        $destinationImage = $this->getLoadedImage();
        $sourceImage = $this->getCompatibleSourceImage($source);

        $compositeOperator = match ($operator) {
            CompositeOperator::Over => NativeImagick::COMPOSITE_OVER,
            CompositeOperator::Multiply => NativeImagick::COMPOSITE_MULTIPLY,
            CompositeOperator::Screen => NativeImagick::COMPOSITE_SCREEN,
            CompositeOperator::Plus => NativeImagick::COMPOSITE_PLUS,
            CompositeOperator::Copy => NativeImagick::COMPOSITE_COPY,
        };

        try {
            if (!$destinationImage->compositeImage(
                $sourceImage,
                $compositeOperator,
                $x,
                $y
            )) {
                throw new RuntimeException(
                    'Unable to composite source image.'
                );
            }
        } finally {
            $sourceImage->clear();
        }
    }

    /**
     * Applies an alpha or luminance mask to this image.
     *
     * The mask must have exactly the same dimensions as the destination.
     */
    public function mask(
        ImageDriverInterface $mask,
        MaskMode $mode
    ): void {
        $destinationImage = $this->getLoadedImage();
        $maskImage = $this->getCompatibleSourceImage($mask);

        try {
            if (
                $maskImage->getImageWidth()
                !== $destinationImage->getImageWidth()
                || $maskImage->getImageHeight()
                !== $destinationImage->getImageHeight()
            ) {
                throw new InvalidArgumentException(
                    'Mask dimensions must match destination image dimensions.'
                );
            }

            if ($mode === MaskMode::Luminance) {
                if (!$maskImage->setImageAlphaChannel(
                    NativeImagick::ALPHACHANNEL_DEACTIVATE
                )) {
                    throw new RuntimeException(
                        'Unable to disable the mask alpha channel.'
                    );
                }

                if (!$maskImage->transformImageColorspace(
                    NativeImagick::COLORSPACE_GRAY
                )) {
                    throw new RuntimeException(
                        'Unable to convert the mask to grayscale.'
                    );
                }

                if (!$maskImage->setImageAlphaChannel(
                    NativeImagick::ALPHACHANNEL_COPY
                )) {
                    throw new RuntimeException(
                        'Unable to copy mask luminance to its alpha channel.'
                    );
                }
            }

            if (!$destinationImage->compositeImage(
                $maskImage,
                NativeImagick::COMPOSITE_COPYOPACITY,
                0,
                0
            )) {
                throw new RuntimeException(
                    'Unable to apply image mask.'
                );
            }
        } finally {
            $maskImage->clear();
        }
    }

    /**
     * Scales the image proportionally to fit within the specified dimensions.
     *
     * The entire image remains visible without cropping.
     */
    /**
     * Resizes the image to the exact specified dimensions without preserving
     * the aspect ratio.
     */
    public function resize(int $width, int $height): void
    {
        $this->assertValidDimensions($width, $height);

        $this->resizeTo($width, $height);
    }

    public function scaleToFit(int $width, int $height): void
    {
        $this->assertValidDimensions($width, $height);

        $image = $this->getLoadedImage();

        $sourceWidth = $image->getImageWidth();
        $sourceHeight = $image->getImageHeight();

        if (($width / $sourceWidth) <= ($height / $sourceHeight)) {
            $newWidth = $width;
            $newHeight = min(
                $height,
                max(1, (int) round($sourceHeight * $width / $sourceWidth))
            );
        } else {
            $newHeight = $height;
            $newWidth = min(
                $width,
                max(1, (int) round($sourceWidth * $height / $sourceHeight))
            );
        }

        $this->resizeTo($newWidth, $newHeight);
    }

    /**
     * Scales the image proportionally to cover the specified dimensions.
     *
     * The entire image remains visible and may exceed the target dimensions.
     */
    public function scaleToCover(int $width, int $height): void
    {
        $this->assertValidDimensions($width, $height);

        [$newWidth, $newHeight] = $this->getCoverDimensions(
            $width,
            $height
        );

        $this->resizeTo($newWidth, $newHeight);
    }

    /**
     * Scales and crops the image to the exact specified dimensions.
     *
     * Offsets define the crop position as normalized values from 0.0 to 1.0.
     */
    public function cover(
        int $width,
        int $height,
        float $offsetX = 0.5,
        float $offsetY = 0.5
    ): void {
        $this->assertValidDimensions($width, $height);

        if (
            !is_finite($offsetX)
            || !is_finite($offsetY)
            || $offsetX < 0.0
            || $offsetX > 1.0
            || $offsetY < 0.0
            || $offsetY > 1.0
        ) {
            throw new InvalidArgumentException(
                'Cover offsets must be between 0.0 and 1.0.'
            );
        }

        $this->scaleToCover($width, $height);

        $image = $this->getLoadedImage();

        $maxX = $image->getImageWidth() - $width;
        $maxY = $image->getImageHeight() - $height;

        $x = (int) round($maxX * $offsetX);
        $y = (int) round($maxY * $offsetY);

        $this->cropImageTo($width, $height, $x, $y);
    }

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
    ): void {
        $this->assertValidDimensions($width, $height);

        if ($x < 0 || $y < 0) {
            throw new InvalidArgumentException(
                'Crop coordinates cannot be negative.'
            );
        }

        $image = $this->getLoadedImage();

        $imageWidth = $image->getImageWidth();
        $imageHeight = $image->getImageHeight();

        if (
            $width > $imageWidth
            || $height > $imageHeight
            || $x > $imageWidth - $width
            || $y > $imageHeight - $height
        ) {
            throw new InvalidArgumentException(
                'Crop area exceeds the image boundaries.'
            );
        }

        $this->cropImageTo($width, $height, $x, $y);
    }

    /**
     * Saves the current image using the specified encoding options.
     *
     * The current image state remains unchanged.
     */
    public function save(
        string $path,
        ?SaveOptions $options = null
    ): void {
        $this->assertNotDestroyed();

        if (trim($path) === '') {
            throw new InvalidArgumentException(
                'Output path cannot be empty.'
            );
        }

        $format = $this->getOutputFormat($path);
        $options ??= new SaveOptions();

        $this->assertCompatibleSaveOptions($format, $options);

        $output = null;

        try {
            $output = clone $this->getLoadedImage();

            if (!$output->setImageFormat($format)) {
                throw new RuntimeException(
                    "Unable to set output format: {$format}"
                );
            }

            if ($options->quality !== null) {
                if (!$output->setImageCompressionQuality($options->quality)) {
                    throw new RuntimeException(
                        'Unable to set image quality.'
                    );
                }
            }

            if ($options->compressionLevel !== null) {
                if (!$output->setOption(
                    'png:compression-level',
                    (string) $options->compressionLevel
                )) {
                    throw new RuntimeException(
                        'Unable to set PNG compression level.'
                    );
                }
            }

            if (!$output->writeImage($path)) {
                throw new RuntimeException(
                    "Unable to write image to: {$path}"
                );
            }
        } catch (Throwable $exception) {
            throw new RuntimeException(
                "Unable to save image to: {$path}",
                0,
                $exception
            );
        } finally {
            $output?->clear();
        }
    }
    /**
     * Converts the image to the specified ICC color profile.
     *
     * Source profile detection is delegated to ImagickSourceProfileResolver.
     * The current image is replaced only after successful conversion.
     */
    public function convertToProfile(
        string $targetProfile,
        ?string $sRgbProfileOverride,
        ?string $defaultUntaggedRgbSourceProfile,
        ColorConversionOptions $options
    ): void {
        $this->assertNotDestroyed();

        // Read and validate the target ICC profile.
        $targetProfileData = $this->iccProfileReader->read(
            $targetProfile,
            'Target'
        );

        $source = $this->getLoadedImage();

        // Resolve the effective source ICC profile.
        $resolvedSourceProfile = $this->sourceProfileResolver->resolve(
            $source,
            $sRgbProfileOverride,
            $defaultUntaggedRgbSourceProfile,
            $options
        );

        // Create an independent MIFF snapshot.
        $snapshot = clone $source;

        try {
            if (!$snapshot->setImageFormat('MIFF')) {
                throw new RuntimeException(
                    'Unable to prepare image for ICC conversion.'
                );
            }

            $blob = $snapshot->getImageBlob();
        } finally {
            $snapshot->clear();
        }

        if ($blob === '') {
            throw new RuntimeException(
                'Unable to create intermediate image data.'
            );
        }

        $converted = new NativeImagick();

        try {
            // BPC must be configured before reading the image.
            if (!$converted->setOption(
                'black-point-compensation',
                $options->blackPointCompensation ? 'true' : 'false'
            )) {
                throw new RuntimeException(
                    'Unable to configure Black Point Compensation.'
                );
            }

            if (!$converted->readImageBlob($blob)) {
                throw new RuntimeException(
                    'Unable to read intermediate image data.'
                );
            }

            // Remove the embedded profile when explicitly overridden.
            if ($resolvedSourceProfile->shouldRemoveEmbeddedProfile) {
                $converted->removeImageProfile('icc');
            }

            // Remove the original PNG sRGB marker when required.
            if ($resolvedSourceProfile->shouldRemovePngSrgbMarker) {
                $converted->deleteImageProperty('png:sRGB');
            }

            // Assign the resolved source profile when necessary.
            if (
                $resolvedSourceProfile->shouldAssignProfile
                && !$converted->profileImage(
                    'icc',
                    $resolvedSourceProfile->profileData
                )
            ) {
                throw new RuntimeException(
                    'Unable to assign source ICC profile.'
                );
            }

            // Apply the selected rendering intent.
            if (!$converted->setImageRenderingIntent(
                $this->mapRenderingIntent($options->renderingIntent)
            )) {
                throw new RuntimeException(
                    'Unable to set rendering intent.'
                );
            }

            // Convert pixels to the target profile.
            if (!$converted->profileImage('icc', $targetProfileData)) {
                throw new RuntimeException(
                    'Unable to convert image to target ICC profile.'
                );
            }

            // Replace the current driver image only after success.
            $previous = $this->image;
            $this->image = $converted;
            $converted = null;

            $previous?->clear();
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'Unable to convert image to ICC profile: ' . $targetProfile,
                0,
                $exception
            );
        } finally {
            $converted?->clear();
        }
    }
    /**
     * Returns the image width in pixels.
     */
    public function getWidth(): int
    {
        return $this->getLoadedImage()->getImageWidth();
    }

    /**
     * Returns the image height in pixels.
     */
    public function getHeight(): int
    {
        return $this->getLoadedImage()->getImageHeight();
    }

    /**
     * Releases resources owned by this driver.
     */
    public function destroy(): void
    {
        if ($this->destroyed) {
            return;
        }

        $this->destroyed = true;

        if ($this->image !== null) {
            try {
                $this->image->clear();
            } finally {
                $this->image = null;
            }
        }
    }
    /**
     * Validates target dimensions.
     */
    private function assertValidDimensions(
        int $width,
        int $height
    ): void {
        if ($width <= 0 || $height <= 0) {
            throw new InvalidArgumentException(
                'Image dimensions must be greater than zero.'
            );
        }
    }

    /**
     * Calculates dimensions required to cover the target area.
     *
     * @return array{0: int, 1: int}
     */
    private function getCoverDimensions(
        int $width,
        int $height
    ): array {
        $image = $this->getLoadedImage();

        $sourceWidth = $image->getImageWidth();
        $sourceHeight = $image->getImageHeight();

        $scale = max(
            $width / $sourceWidth,
            $height / $sourceHeight
        );

        $newWidth = max(
            $width,
            (int) round($sourceWidth * $scale)
        );

        $newHeight = max(
            $height,
            (int) round($sourceHeight * $scale)
        );

        return [$newWidth, $newHeight];
    }

    /**
     * Resizes the current image to exact dimensions.
     */
    private function resizeTo(int $width, int $height): void
    {
        $image = $this->getLoadedImage();

        $success = $image->resizeImage(
            $width,
            $height,
            NativeImagick::FILTER_LANCZOS,
            1.0
        );

        if (!$success) {
            throw new RuntimeException(
                'Unable to resize image.'
            );
        }
    }

    /**
     * Crops the image and resets its virtual canvas.
     */
    private function cropImageTo(
        int $width,
        int $height,
        int $x,
        int $y
    ): void {
        $image = $this->getLoadedImage();

        $success = $image->cropImage(
            $width,
            $height,
            $x,
            $y
        );

        if (!$success) {
            throw new RuntimeException(
                'Unable to crop image.'
            );
        }

        $image->setImagePage(0, 0, 0, 0);
    }
    /**
     * Resolves the output format from the file extension.
     */
    private function getOutputFormat(string $path): string
    {
        $extension = strtolower(
            pathinfo($path, PATHINFO_EXTENSION)
        );

        return match ($extension) {
            'jpg', 'jpeg' => 'JPEG',
            'png' => 'PNG',
            'webp' => 'WEBP',
            'heic', 'heif' => 'HEIC',
            'gif' => 'GIF',
            'tif', 'tiff' => 'TIFF',
            'bmp' => 'BMP',

            default => throw new InvalidArgumentException(
                "Unsupported output format: {$extension}"
            ),
        };
    }

    /**
     * Validates encoding options for the selected output format.
     */
    private function assertCompatibleSaveOptions(
        string $format,
        SaveOptions $options
    ): void {
        if (
            $options->quality !== null
            && !in_array($format, ['JPEG', 'WEBP', 'HEIC'], true)
        ) {
            throw new InvalidArgumentException(
                "Quality option is not supported for {$format} output."
            );
        }

        if (
            $options->compressionLevel !== null
            && $format !== 'PNG'
        ) {
            throw new InvalidArgumentException(
                'Compression level is supported only for PNG output.'
            );
        }
    }

    /**
     * Maps the public rendering intent to the Imagick constant.
     *
     * @return 0|1|2|3|4
     */
    private function mapRenderingIntent(RenderingIntent $intent): int
    {
        return match ($intent) {
            RenderingIntent::Perceptual
            => NativeImagick::RENDERINGINTENT_PERCEPTUAL,

            RenderingIntent::RelativeColorimetric
            => NativeImagick::RENDERINGINTENT_RELATIVE,

            RenderingIntent::Saturation
            => NativeImagick::RENDERINGINTENT_SATURATION,

            RenderingIntent::AbsoluteColorimetric
            => NativeImagick::RENDERINGINTENT_ABSOLUTE,
        };
    }
    /**
     * Returns an independent native copy of a compatible source driver.
     *
     * The current implementation uses Imagick as its only backend.
     */
    private function getCompatibleSourceImage(
        ImageDriverInterface $source
    ): NativeImagick {
        if (!$source instanceof self) {
            throw new InvalidArgumentException(
                'The source image must use the Imagick driver.'
            );
        }

        try {
            return clone $source->getLoadedImage();
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'Unable to access the source image.',
                0,
                $exception
            );
        }
    }

    /**
     * Returns the loaded native image instance.
     */
    private function getLoadedImage(): NativeImagick
    {
        $this->assertNotDestroyed();

        if ($this->image === null) {
            throw new LogicException(
                'Image has not been loaded.'
            );
        }

        return $this->image;
    }
    /**
     * Ensures that the driver has not been destroyed.
     */
    private function assertNotDestroyed(): void
    {
        if ($this->destroyed) {
            throw new LogicException(
                'This image driver has already been destroyed.'
            );
        }
    }
    /**
     * Applies EXIF orientation to the image pixels.
     */
    private function normalizeOrientation(NativeImagick $image): void
    {
        $orientation = $image->getImageOrientation();

        switch ($orientation) {
            case NativeImagick::ORIENTATION_TOPLEFT:
                return;

            case NativeImagick::ORIENTATION_TOPRIGHT:
                $image->flopImage();
                break;

            case NativeImagick::ORIENTATION_BOTTOMRIGHT:
                $image->rotateImage(new \ImagickPixel('none'), 180);
                break;

            case NativeImagick::ORIENTATION_BOTTOMLEFT:
                $image->flipImage();
                break;

            case NativeImagick::ORIENTATION_LEFTTOP:
                $image->flopImage();
                $image->rotateImage(new \ImagickPixel('none'), 270);
                break;

            case NativeImagick::ORIENTATION_RIGHTTOP:
                $image->rotateImage(new \ImagickPixel('none'), 90);
                break;

            case NativeImagick::ORIENTATION_RIGHTBOTTOM:
                $image->flopImage();
                $image->rotateImage(new \ImagickPixel('none'), 90);
                break;

            case NativeImagick::ORIENTATION_LEFTBOTTOM:
                $image->rotateImage(new \ImagickPixel('none'), 270);
                break;

            default:
                return;
        }

        $image->setImageOrientation(NativeImagick::ORIENTATION_TOPLEFT);
    }
}
