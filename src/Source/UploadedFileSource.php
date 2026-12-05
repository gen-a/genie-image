<?php

declare(strict_types=1);

namespace Genie\Image\Source;

use SplFileInfo;

/**
 * Represents an image source provided as a file object.
 */
class UploadedFileSource extends AbstractImageSource
{
    /**
     * Creates a source from an existing file object.
     */
    public function __construct(SplFileInfo $file)
    {
        parent::__construct($file->getPathname());
    }
}
