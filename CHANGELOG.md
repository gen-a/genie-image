# Changelog

All notable changes to Genie Image will be documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.1.0] - 2026-12-23

### Added

- Added exact image resizing with `resize()`.

### Improved

- Improved image processing and color profile management.

## [Unreleased]

### Added

- Standalone PHP image processing library.
- Lazy-loaded image handling through the `Image` API.
- Immutable image transformations.
- Local file, uploaded file, and Base64 image sources.
- Base64 Data URI support with a configurable decoded-size limit.
- Geometric transformations:
  - `resize()` for exact dimensions without preserving aspect ratio.
  - `scaleToFit()`
  - `scaleToCover()`
  - `cover()`
  - `crop()`
- Image dimension and aspect ratio accessors.
- Image saving with format-specific encoding options.
- JPEG, PNG, WebP, HEIC, GIF, TIFF, and BMP output support.
- ICC color profile conversion.
- Configurable rendering intent and Black Point Compensation.
- Bundled sRGB ICC profile with third-party license attribution.
- Automatic cleanup of Imagick resources and owned temporary files.
- Unit and integration test suite.

### Changed

- Declared PHP and extension requirements in Composer metadata.
- Added PSR-4 autoloading for development tests.
- Improved Base64 source temporary-file lifecycle management.

### Fixed

- Removed duplicate temporary-file creation in `Base64Source`.
- Ensured temporary files are removed when source initialization fails.
- Added automatic temporary-file cleanup when a Base64 source is destroyed.

### Technical

- PHP minimum requirement: 8.2.
- Imagick and Fileinfo extensions required.
- PHPUnit 13.5 used for development and testing.

---

Future releases will receive their own version sections above this entry.

