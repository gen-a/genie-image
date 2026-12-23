<?php

declare(strict_types=1);

namespace Genie\Image;

use Genie\Image\Drivers\Contracts\ImageDriverInterface;
use Genie\Image\Drivers\ImageDriverFactory;
use Genie\Image\Source\Contracts\ImageSourceInterface;
use LogicException;
use RuntimeException;
use Throwable;
use Genie\Image\Options\SaveOptions;
use Genie\Image\Color\ColorManagementConfig;
use Genie\Image\Color\ColorConversionOptions;
use Genie\Image\Composition\CompositeOperator;
use Genie\Image\Composition\MaskMode;

class Image
{
    private ?ImageSourceInterface $source = null;

    private ?ImageDriverInterface $driver = null;

    private bool $destroyed = false;

    private readonly ColorManagementConfig $colorManagementConfig;

    /**
     * Creates an image from a source or an internal driver instance.
     *
     * Passing a driver is reserved for internal image creation.
     *
     * @internal
     */
    public function __construct(
        ImageSourceInterface|ImageDriverInterface $input,
        ?ColorManagementConfig $colorManagementConfig = null
    ) {
        $this->colorManagementConfig
            = $colorManagementConfig ?? new ColorManagementConfig();

        if ($input instanceof ImageSourceInterface) {
            $this->source = $input;

            return;
        }

        $this->driver = $input;
    }

    /**
     * Creates an image from an existing independent driver.
     *
     * @internal
     */
    public static function fromDriver(
        ImageDriverInterface $driver,
        ?ColorManagementConfig $colorManagementConfig = null
    ): self {
        return new self($driver, $colorManagementConfig);
    }

    /**
     * Returns the image width in pixels.
     */
    public function getWidth(): int
    {
        return $this->getDriver()->getWidth();
    }

    /**
     * Returns the image height in pixels.
     */
    public function getHeight(): int
    {
        return $this->getDriver()->getHeight();
    }

    /**
     * Returns the image aspect ratio.
     */
    public function getAspectRatio(): float
    {
        $width = $this->getWidth();
        $height = $this->getHeight();

        if ($height <= 0) {
            throw new RuntimeException(
                'Unable to calculate image aspect ratio.'
            );
        }

        return $width / $height;
    }
    /**
     * Resizes the image to the exact specified dimensions.
     *
     * The aspect ratio is not preserved. Returns a new independent image.
     */
    public function resize(int $width, int $height): self
    {
        return $this->transform(
            static fn(ImageDriverInterface $driver)
            => $driver->resize($width, $height)
        );
    }

    /**
     * Scales the image proportionally to fit within the specified dimensions.
     *
     * Returns a new independent image without cropping.
     */
    public function scaleToFit(int $width, int $height): self
    {
        return $this->transform(
            static fn(ImageDriverInterface $driver)
            => $driver->scaleToFit($width, $height)
        );
    }

    /**
     * Scales the image proportionally to cover the specified dimensions.
     *
     * Returns a new independent image without cropping.
     */
    public function scaleToCover(int $width, int $height): self
    {
        return $this->transform(
            static fn(ImageDriverInterface $driver)
            => $driver->scaleToCover($width, $height)
        );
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
    ): self {
        return $this->transform(
            static fn(ImageDriverInterface $driver)
            => $driver->cover($width, $height, $offsetX, $offsetY)
        );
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
    ): self {
        return $this->transform(
            static fn(ImageDriverInterface $driver)
            => $driver->crop($width, $height, $x, $y)
        );
    }

    /**
     * Composites another image onto this image.
     *
     * Coordinates specify the top-left position of the source image.
     * Parts of the source outside the destination canvas are clipped.
     *
     * Returns a new independent image. Neither input image is modified.
     */
    public function composite(
        Image $source,
        int $x,
        int $y,
        CompositeOperator $operator = CompositeOperator::Over
    ): self {
        return $this->transform(
            static fn(ImageDriverInterface $driver)
            => $driver->composite(
                $source->getDriver(),
                $x,
                $y,
                $operator
            )
        );
    }

    /**
     * Applies another image as an opacity mask.
     *
     * The mask must have the same dimensions as this image.
     *
     * Returns a new independent image. Neither input image is modified.
     */
    public function mask(
        Image $mask,
        MaskMode $mode = MaskMode::Alpha
    ): self {
        return $this->transform(
            static fn(ImageDriverInterface $driver)
            => $driver->mask(
                $mask->getDriver(),
                $mode
            )
        );
    }
    /**
     * Converts the image to the specified ICC color profile.
     *
     * Returns a new independent image with converted pixel data.
     */
    public function convertToProfile(
        string $targetProfile,
        ?ColorConversionOptions $options = null
    ): self {
        $options ??= new ColorConversionOptions();

        return $this->transform(
            fn(ImageDriverInterface $driver)
            => $driver->convertToProfile(
                $targetProfile,
                $this->colorManagementConfig->sRgbProfileOverride,
                $this->colorManagementConfig->defaultUntaggedRgbSourceProfile,
                $options
            )
        );
    }

    /**
     * Saves the current image using the specified encoding options.
     *
     * Saving does not modify the current image state.
     */
    public function save(
        string $path,
        ?SaveOptions $options = null
    ): void {
        $this->getDriver()->save($path, $options);
    }
    /**
     * Releases resources owned by this image.
     */
    public function destroy(): void
    {
        if ($this->destroyed) {
            return;
        }

        $this->destroyed = true;

        $driver = $this->driver;
        $source = $this->source;

        $this->driver = null;
        $this->source = null;

        $exception = null;

        try {
            $driver?->destroy();
        } catch (Throwable $error) {
            $exception = $error;
        }

        try {
            $source?->cleanup();
        } catch (Throwable $error) {
            $exception ??= $error;
        }

        if ($exception !== null) {
            throw $exception;
        }
    }

    /**
     * Releases resources when the object is destroyed.
     */
    public function __destruct()
    {
        try {
            $this->destroy();
        } catch (Throwable) {
            // Destructors must not throw exceptions.
        }
    }

    /**
     * Returns the lazily initialized image driver.
     */
    private function getDriver(): ImageDriverInterface
    {
        $this->assertNotDestroyed();

        if ($this->driver !== null) {
            return $this->driver;
        }

        if ($this->source === null) {
            throw new LogicException(
                'Image has no source or initialized driver.'
            );
        }

        $driver = ImageDriverFactory::create();

        try {
            $driver->load($this->source->getPath());
        } catch (Throwable $exception) {
            try {
                $driver->destroy();
            } catch (Throwable) {
                // Preserve the original loading exception.
            }

            throw $exception;
        }

        $this->driver = $driver;

        return $this->driver;
    }
    /**
     * Creates a transformed image using an independent driver copy.
     *
     * The original image remains unchanged.
     */
    private function transform(callable $operation): self
    {
        $driver = $this->getDriver()->copy();

        try {
            $operation($driver);

            return self::fromDriver(
                $driver,
                $this->colorManagementConfig
            );
        } catch (Throwable $exception) {
            try {
                $driver->destroy();
            } catch (Throwable) {
                // Preserve the original transformation exception.
            }

            throw $exception;
        }
    }
    /**
     * Ensures that the image has not been destroyed.
     */
    private function assertNotDestroyed(): void
    {
        if ($this->destroyed) {
            throw new LogicException(
                'This image has already been destroyed.'
            );
        }
    }
}
