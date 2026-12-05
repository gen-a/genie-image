<?php

declare(strict_types=1);

namespace Genie\Image\Source;

use RuntimeException;
use InvalidArgumentException;

/**
 * Represents an image source provided as Base64 data.
 */
class Base64Source extends AbstractImageSource
{
    private string $tempFile;

    private const DEFAULT_MAX_SIZE = 50 * 1024 * 1024;

    /**
     * Creates a temporary file from Base64 data.
     *
     * @param string $data Base64 string or Data URI.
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

        $data = preg_replace('/\s+/', '', $data);

        if ($data === '' || $data === null) {
            throw new InvalidArgumentException(
                'Base64 data cannot be empty.'
            );
        }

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

        if (strlen($decoded) > $maxSize) {
            throw new InvalidArgumentException(
                'Decoded data exceeds the maximum allowed size.'
            );
        }

        $tempDirectory ??= sys_get_temp_dir() . '/genie-image';

        if (!is_dir($tempDirectory)) {
            if (!mkdir($tempDirectory, 0700, true) && !is_dir($tempDirectory)) {
                throw new RuntimeException(
                    'Unable to create temporary directory.'
                );
            }
        }

        $resolvedDirectory = realpath($tempDirectory);

        if (
            $resolvedDirectory === false ||
            !is_dir($resolvedDirectory) ||
            !is_writable($resolvedDirectory)
        ) {
            throw new RuntimeException(
                'Temporary directory is not accessible or writable.'
            );
        }

        $tempFile = @tempnam($resolvedDirectory, 'genie_');

        if ($tempFile === false) {
            throw new RuntimeException(
                'Unable to create temporary file.'
            );
        }

        $resolvedTempFile = realpath($tempFile);

        if (
            $resolvedTempFile === false ||
            dirname($resolvedTempFile) !== $resolvedDirectory
        ) {
            @unlink($tempFile);

            throw new RuntimeException(
                'Temporary file was created outside the designated directory.'
            );
        }

        $this->tempFile = $resolvedTempFile;

        if (!is_dir($tempDirectory)) {
            if (!mkdir($tempDirectory, 0700, true) && !is_dir($tempDirectory)) {
                throw new RuntimeException(
                    'Unable to create temporary directory.'
                );
            }
        }

        if (!is_writable($tempDirectory)) {
            throw new RuntimeException(
                'Temporary directory is not writable.'
            );
        }

        $tempFile = tempnam($tempDirectory, 'genie_');

        if ($tempFile === false) {
            throw new RuntimeException(
                'Unable to create temporary file.'
            );
        }

        $written = file_put_contents($tempFile, $decoded, LOCK_EX);

        if ($written === false || $written !== strlen($decoded)) {
            @unlink($tempFile);

            throw new RuntimeException(
                'Unable to write temporary image file.'
            );
        }

        $this->tempFile = $tempFile;

        try {
            parent::__construct($tempFile);
        } catch (\Throwable $exception) {
            @unlink($tempFile);
            throw $exception;
        }
    }

    /**
     * Removes the temporary file owned by this source.
     */
    public function cleanup(): void
    {
        if (isset($this->tempFile) && is_file($this->tempFile)) {
            @unlink($this->tempFile);
        }
    }
}
