# Genie Image

**Immutable, lazy-loaded image processing library for PHP, powered by Imagick, with geometric transformations and ICC color management.**

Genie Image is a standalone PHP library designed for predictable image processing, efficient resource management, and color-managed workflows.

## Features

- Lazy image loading.
- Immutable geometric transformations.
- Local file, uploaded file, and Base64 image sources.
- Exact-dimension and proportional resizing, plus precise cropping.
- Save images with format-specific encoding options.
- ICC color profile conversion.
- Automatic normalization of EXIF image orientation.
- Configurable rendering intent and Black Point Compensation.
- Automatic cleanup of resources and temporary files.
- Internal driver abstraction.

## Requirements

- PHP 8.2 or higher.
- PHP Imagick extension.
- PHP Fileinfo extension.
- ImageMagick with support for the image formats you intend to use.

## Installation

```bash
composer require genie/image
```


## Quick Start

```php
<?php

use Genie\Image\Image;
use Genie\Image\Source\LocalFileSource;
use Genie\Image\Options\SaveOptions;

// Create an image from a local file.
$image = new Image(
    new LocalFileSource('/path/to/source.jpg')
);

// Get image dimensions.
$width = $image->getWidth();
$height = $image->getHeight();

// Create a thumbnail with exact dimensions.
$thumbnail = $image->cover(400, 300);

// Save the result.
$thumbnail->save(
    '/path/to/thumbnail.jpg',
    new SaveOptions(quality: 85)
);

// Release resources.
$thumbnail->destroy();
$image->destroy();
```

## Image Sources

Genie Image supports three types of image sources.

### Local File

Use `LocalFileSource` to load an existing local file.

```php
use Genie\Image\Image;
use Genie\Image\Source\LocalFileSource;

$image = new Image(
    new LocalFileSource('/path/to/image.jpg')
);
```

The original file is never modified or deleted by the source.

### Uploaded File

Use `UploadedFileSource` with an instance of PHP's `SplFileInfo` or one of its subclasses, including compatible uploaded-file objects.

```php
use Genie\Image\Image;
use Genie\Image\Source\UploadedFileSource;

$image = new Image(
    new UploadedFileSource($uploadedFile)
);
```

### Base64 Data

Use `Base64Source` to create an image source from Base64 data or a Base64 Data URI.

```php
use Genie\Image\Image;
use Genie\Image\Source\Base64Source;

$image = new Image(
    new Base64Source($base64Data)
);
```

Data URI example:

```php
$dataUri = 'data:image/png;base64,' . $base64Data;

$image = new Image(
    new Base64Source($dataUri)
);
```

The default maximum decoded size is 50 MiB.

By default, temporary files are stored in a `genie-image` subdirectory of PHP's system temporary directory.

A custom temporary directory and maximum size can be specified:

```php
$source = new Base64Source(
    data: $base64Data,
    tempDirectory: '/path/to/temp',
    maxSize: 10 * 1024 * 1024
);

$image = new Image($source);
```

Base64 data is decoded into a temporary file. The file is owned by the source and removed when the source is cleaned up or destroyed.

## Lazy Loading

Creating an `Image` object does not immediately load the image into Imagick.

```php
$image = new Image(
    new LocalFileSource('/path/to/image.jpg')
);
```

The image is loaded when an operation first requires access to its pixel data.

Operations that trigger loading include:

- `getWidth()`
- `getHeight()`
- `getAspectRatio()`
- Geometric transformations
- `composite()`
- `mask()`
- `save()`
- `convertToProfile()`

This avoids unnecessary image loading when an image object is created but never processed.

## Image Information

```php
$width = $image->getWidth();
$height = $image->getHeight();

$aspectRatio = $image->getAspectRatio();
```

Dimensions are returned in pixels.

## Geometric Transformations

All geometric transformations return a new independent `Image` instance.

The original image remains unchanged.

### Resize to Exact Dimensions

Resizes the image to the exact specified width and height without preserving
its aspect ratio.

```php
$resized = $image->resize(1200, 800);
```

The returned image has exactly the requested dimensions. The original image
remains unchanged.

Both dimensions must be greater than zero.

### Scale to Fit

Scales the image proportionally to fit within the specified dimensions.

The entire image remains visible. No cropping is performed.

```php
$thumbnail = $image->scaleToFit(1200, 800);
```

The result will fit within the 1200 × 800 pixel boundaries while preserving its aspect ratio.

### Scale to Cover

Scales the image proportionally until it covers the specified dimensions.

The entire image remains visible and the resulting dimensions may exceed the target dimensions. No cropping is performed.

```php
$scaled = $image->scaleToCover(1200, 800);
```

### Cover

Scales and crops the image to produce an exact target size.

```php
$thumbnail = $image->cover(1200, 800);
```

Crop positioning can be controlled using normalized offsets:

```php
$thumbnail = $image->cover(
    width: 1200,
    height: 800,
    offsetX: 0.75,
    offsetY: 0.25
);
```

Offset values range from `0.0` to `1.0`.

- `0.0` — left or top.
- `0.5` — center.
- `1.0` — right or bottom.

The default position is centered.

### Crop

Crops a rectangular region without scaling.

```php
$cropped = $image->crop(
    width: 800,
    height: 600,
    x: 100,
    y: 50
);
```

Coordinates are specified in pixels relative to the top-left corner.

The selected region must fit within the source image boundaries.

## Image Composition and Masks

Genie Image exposes image composition and masking through the public `Image` API.
Both operations return a new independent `Image` instance; the original destination
and the source image or mask remain unchanged.

### Composite

`composite()` draws a source image onto the destination image at the specified
pixel coordinates.

```php
use Genie\Image\Composition\CompositeOperator;
use Genie\Image\Image;
use Genie\Image\Source\LocalFileSource;

$destination = new Image(
    new LocalFileSource('/path/to/background.jpg')
);

$overlay = new Image(
    new LocalFileSource('/path/to/overlay.png')
);

$composite = $destination->composite(
    $overlay,
    x: 120,
    y: 80,
    operator: CompositeOperator::Over
);

$composite->save('/path/to/composite.png');

$composite->destroy();
$overlay->destroy();
$destination->destroy();
```

Coordinates are measured in pixels from the destination image's top-left corner.
Source pixels outside the destination canvas are clipped.

The `operator` argument is optional and defaults to `CompositeOperator::Over`.
The `CompositeOperator` enum supports:

| Case | Behavior |
|---|---|
| `Over` | Standard source-over compositing |
| `Multiply` | Multiply blend |
| `Screen` | Screen blend |
| `Plus` | Additive blend |
| `Copy` | Copy source pixels |

### Mask

`mask()` applies a mask to the destination image's opacity.

```php
use Genie\Image\Composition\MaskMode;
use Genie\Image\Image;
use Genie\Image\Source\LocalFileSource;

$image = new Image(
    new LocalFileSource('/path/to/image.png')
);

$mask = new Image(
    new LocalFileSource('/path/to/mask.png')
);

$masked = $image->mask(
    $mask,
    mode: MaskMode::Alpha
);

$masked->save('/path/to/masked.png');

$masked->destroy();
$mask->destroy();
$image->destroy();
```

The `mode` argument is optional and defaults to `MaskMode::Alpha`.

`MaskMode` supports two modes:

- `Alpha` — uses the mask image's alpha channel as the destination opacity.
- `Luminance` — converts mask luminance to opacity: white is fully opaque,
  black is fully transparent, and gray produces partial opacity.

The mask must have exactly the same width and height as the destination image.
A size mismatch raises `InvalidArgumentException`.

Both operations preserve their input objects. You can continue using the
destination, source image, and mask after creating the result. Remember to release
each `Image` instance when it is no longer needed.

## Saving Images

The output format is determined by the file extension.

Supported output extensions:

| Format | Extensions |
|---|---|
| JPEG | `.jpg`, `.jpeg` |
| PNG | `.png` |
| WebP | `.webp` |
| HEIC | `.heic`, `.heif` |
| GIF | `.gif` |
| TIFF | `.tif`, `.tiff` |
| BMP | `.bmp` |

Actual codec availability depends on the installed ImageMagick build.

### Basic Saving

```php
$image->save('/path/to/output.jpg');
```

Saving does not modify the current image state.

### JPEG, WebP and HEIC Quality

Use `SaveOptions` to specify encoding quality.

Quality ranges from 0 to 100.

```php
use Genie\Image\Options\SaveOptions;

$image->save(
    '/path/to/output.jpg',
    new SaveOptions(quality: 90)
);
```

The quality option is supported for JPEG, WebP, and HEIC output.

### PNG Compression

PNG compression level ranges from 0 to 9.

```php
$image->save(
    '/path/to/output.png',
    new SaveOptions(compressionLevel: 6)
);
```

The compression level option is supported only for PNG output.

## ICC Color Management

Genie Image supports ICC-based color conversion with configurable source profile detection, rendering intent, and Black Point Compensation.

### Built-in sRGB Profile

The library includes an sRGB ICC profile:

`src/Resources/ColorProfiles/sRGB.icc`

When a PNG image contains an sRGB color-space marker but no embedded ICC profile, the built-in sRGB profile is used automatically.

A custom sRGB profile can be supplied through `ColorManagementConfig`.

The bundled ICC profile has its own third-party license, included at:

`src/Resources/ColorProfiles/sRGB-LICENSE.txt`

### Color Management Configuration

`ColorManagementConfig` provides two optional profile paths:

- `sRgbProfileOverride` — replaces the bundled sRGB profile when resolving PNG sRGB markers.
- `defaultUntaggedRgbSourceProfile` — source profile assumed for RGB images without embedded ICC profiles or a recognized PNG sRGB marker.

Example:

```php
use Genie\Image\Image;
use Genie\Image\Source\LocalFileSource;
use Genie\Image\Color\ColorManagementConfig;

$config = new ColorManagementConfig(
    sRgbProfileOverride: '/profiles/custom-sRGB.icc',
    defaultUntaggedRgbSourceProfile: '/profiles/AdobeRGB1998.icc'
);

$image = new Image(
    new LocalFileSource('/path/to/source.tif'),
    $config
);
```

Both settings are optional.

When no custom sRGB override is supplied, the bundled sRGB profile is used.

### Source Profile Resolution

The source profile is selected using the following priority:

1. Explicit source profile supplied through `ColorConversionOptions`.
2. Embedded ICC profile.
3. PNG sRGB marker, using the built-in sRGB profile or configured override.
4. Configured default profile for untagged RGB images.

Unprofiled CMYK images require an explicit source ICC profile. Unsupported image colorspaces cannot be processed automatically.

The selected source profile must match the image's color space.

Automatic PNG metadata detection currently handles the sRGB marker and embedded ICC profiles; other PNG color metadata, such as `gAMA`, `cHRM`, and `cICP`, is not covered by this automatic resolution logic.

### Color Conversion

Use `convertToProfile()` to convert an image to a target ICC profile.

```php
use Genie\Image\Color\ColorConversionOptions;
use Genie\Image\Color\RenderingIntent;

$converted = $image->convertToProfile(
    '/profiles/CoatedFOGRA39.icc',
    new ColorConversionOptions(
        renderingIntent: RenderingIntent::RelativeColorimetric,
        blackPointCompensation: true
    )
);
```

The conversion returns a new independent image.

### Explicit Source Profile

An explicitly supplied source profile takes precedence over automatic source profile detection, including an embedded ICC profile.

```php
$converted = $image->convertToProfile(
    '/profiles/CoatedFOGRA39.icc',
    new ColorConversionOptions(
        sourceProfile: '/profiles/AdobeRGB1998.icc'
    )
);
```

The explicit source profile defines how the existing pixel values are interpreted before conversion to the target profile.

Use this option only when the selected profile correctly describes the source pixel data.

### Rendering Intent

The `RenderingIntent` enum provides four options:

| Case | Value |
|---|---|
| `Perceptual` | `perceptual` |
| `RelativeColorimetric` | `relative-colorimetric` |
| `Saturation` | `saturation` |
| `AbsoluteColorimetric` | `absolute-colorimetric` |

The default is `RelativeColorimetric`.

### Black Point Compensation

Black Point Compensation (BPC) is enabled by default.

It can be disabled when required:

```php
$converted = $image->convertToProfile(
    '/profiles/CoatedFOGRA39.icc',
    new ColorConversionOptions(
        blackPointCompensation: false
    )
);
```

## Resource Management

Genie Image manages both Imagick resources and source-specific resources.

Each `Image` instance provides an explicit `destroy()` method.

```php
$image->destroy();
```

Calling `destroy()` multiple times is safe.

Resources are also released automatically when the object is destroyed.

For long-running applications and memory-intensive processing, explicit cleanup is recommended.

A safe processing pattern is:

```php
$image = new Image(
    new LocalFileSource('/path/to/source.jpg')
);

$result = null;

try {
    $result = $image->cover(1200, 800);

    $result->save('/path/to/output.jpg');
} finally {
    $result?->destroy();
    $image->destroy();
}
```

For Base64 sources, cleanup also removes the temporary file owned by the source.

## Development

Clone the repository and install development dependencies:

```bash
composer install
```

Run the test suite:

```bash
vendor/bin/phpunit
```

The project uses PHPUnit for unit and integration tests.

## Architecture

The library separates its public image API from the underlying image processing engine.

Main components:

- `Image` — public image API and lifecycle management.
- `ImageSourceInterface` — abstraction for image sources.
- `ImageDriverInterface` — abstraction for image processing drivers.
- `ImagickDriver` — current Imagick-based processing implementation.
- `ImageDriverFactory` — creates image drivers.
- `ColorManagementConfig` — source profile configuration.
- `ColorConversionOptions` — ICC conversion options.
- `SaveOptions` — output encoding options.

The architecture keeps the Imagick implementation behind the driver abstraction and allows the public API to remain independent of the processing engine.

## License

Genie Image is distributed under the MIT License.

The bundled sRGB ICC profile is accompanied by its own third-party license and attribution notice in `src/Resources/ColorProfiles/sRGB-LICENSE.txt`.
