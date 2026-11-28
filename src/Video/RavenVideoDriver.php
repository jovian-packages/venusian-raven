<?php

namespace Jovian\Toolkits\Raven\Video;

/**
 * Makes the players of one kind. A driver checks what it needs when it is made, and throws
 * with the fix when something is missing.
 */
interface RavenVideoDriver
{
    /**
     * A player for one video view, nothing loaded, reporting to $listener.
     */
    public function player(RavenVideoListener $listener): RavenVideoPlayer;

    /**
     * Whether this driver's players can play media here.
     */
    public function supported(): bool;
}
