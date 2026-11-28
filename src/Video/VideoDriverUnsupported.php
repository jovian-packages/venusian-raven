<?php

namespace Jovian\Toolkits\Raven\Video;

use RuntimeException;

/**
 * What a driver throws when it is made on a system it has no player for. RavenVideo catches it:
 * a view whose driver cannot be made here has no player.
 */
class VideoDriverUnsupported extends RuntimeException
{
}
