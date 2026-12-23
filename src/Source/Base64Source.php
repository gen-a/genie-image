<?php

declare(strict_types=1);

namespace Genie\Image\Source;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Represents an image source provided as Base64 data.
 *
 * Decoded data is stored in a temporary file owned by this source.
 */
class Base64Source extends AbstractImageSource
{
    private ?string $tempFile = null;

    private const DEFAULT_MAX_SIZE = 50 * 1024 * 1024;

    /**
     * Creates a temporary file from Base64 data.
     *
     * @param string $data Base64 string or Base64 Data URI.
     * @param string|null $tempDirectory Directory for temporary files.
     * @param int $maxSize Maximum decoded size in bytes.
     */
    public function __construct(
        string $data,
        ?string $tempDirectory = null,
        int $maxSize = self::DEFAULT_MAX_SIZE
    ) {
        if ($maxSize <= 0) {
            throw new InvalidArgumentException(
                'Maximum size must be greater than zero.'
            );
        }

        $data = trim($data);

        // Extract Base64 payload from a Data URI.
        if (str_starts_with($data, 'data:')) {
            if (!preg_match(
                '/\Adata:[a-zA-Z0-9!#$&^_.+-]+\/[a-zA-Z0-9!#$&^_.+-]+(?:;[a-zA-Z0-9!#$&^_.+-]+=[^;,]*)*;base64,(.*)\z/s',
                $data,
                $matches
            )) {
                throw new InvalidArgumentException(
                    'Invalid image Data URI.'
                );
            }

            $data = $matches[1];
        }

        // Allow whitespace and line breaks in Base64 data.
        $data = preg_replace('/\s+/', '', $data);

        if ($data === null || $data === '') {
            throw new InvalidArgumentException(
                'Base64 data cannot be empty.'
            );
        }

        // Reject obviously oversized input before decoding.
        $estimatedSize = (int) (strlen($data) * 3 / 4);

        if ($estimatedSize > $maxSize + 2) {
            throw new InvalidArgumentException(
                'Base64 data exceeds the maximum allowed size.'
            );
        }

        $decoded = base64_decode($data, true);

        if ($decoded === false || $decoded === '') {
            throw new InvalidArgumentException(
                'Invalid Base64 data.'
            );
        }

        // Validate the exact decoded size.
        if (strlen($decoded) > $maxSize) {
            throw new InvalidArgumentException(
                'Decoded data exceeds the maximum allowed size.'
            );
        }

        $tempDirectory ??= sys_get_temp_dir() . '/genie-image';

        // Create the temporary directory when necessary.
        if (!is_dir($tempDirectory)) {
            if (
                !@mkdir($tempDirectory, 0o700, true)
                && !is_dir($tempDirectory)
            ) {
                throw new RuntimeException(
                    'Unable to create temporary directory.'
                );
            }
        }

        $resolvedDirectory = realpath($tempDirectory);

        if (
            $resolvedDirectory === false
            || !is_dir($resolvedDirectory)
            || !is_writable($resolvedDirectory)
        ) {
            throw new RuntimeException(
                'Temporary directory is not accessible or writable.'
            );
        }

        // Create exactly one temporary file.
        $tempFile = @tempnam($resolvedDirectory, 'genie_');

        if ($tempFile === false) {
            throw new RuntimeException(
                'Unable to create temporary file.'
            );
        }

        $resolvedTempFile = realpath($tempFile);

        // Ensure that the file was created in the requested directory.
        if (
            $resolvedTempFile === false
            || dirname($resolvedTempFile) !== $resolvedDirectory
        ) {
            @unlink($tempFile);

            throw new RuntimeException(
                'Temporary file was created outside the designated directory.'
            );
        }

        try {
            $written = @file_put_contents(
                $resolvedTempFile,
                $decoded,
                LOCK_EX
            );

            if ($written === false || $written !== strlen($decoded)) {
                throw new RuntimeException(
                    'Unable to write temporary image file.'
                );
            }

            // Validate the completed file through the parent constructor.
            parent::__construct($resolvedTempFile);

            // Take ownership only after successful initialization.
            $this->tempFile = $resolvedTempFile;
        } catch (Throwable $exception) {
            @unlink($resolvedTempFile);

            throw $exception;
        }
    }

    /**
     * Removes the temporary file owned by this source.
     */
    public function cleanup(): void
    {
        if ($this->tempFile === null) {
            return;
        }

        if (
            !is_file($this->tempFile)
            || @unlink($this->tempFile)
        ) {
            $this->tempFile = null;
        }
    }

    /**
     * Releases the temporary file when the source is destroyed.
     */
    public function __destruct()
    {
        $this->cleanup();
    }
}
