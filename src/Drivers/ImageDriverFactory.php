<?php

declare(strict_types=1);

namespace Genie\Image\Drivers;

use Genie\Image\Drivers\Contracts\ImageDriverInterface;
use Genie\Image\Drivers\Imagick\ImagickDriver;

final class ImageDriverFactory
{
    /**
     * Creates the default image driver.
     *
     * @internal
     */
    public static function create(): ImageDriverInterface
    {
        return new ImagickDriver();
    }

    private function __construct()
    {
    }
}
