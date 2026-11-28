<?php

namespace Jovian\Toolkits\Raven\Video\Gstreamer;

use RuntimeException;
use Jovian\Media\Gstreamer\GstreamerPlayer;
use Jovian\Toolkits\Raven\Video\RavenVideoDriver;
use Jovian\Toolkits\Raven\Video\RavenVideoPlayer;
use Jovian\Toolkits\Raven\Video\RavenVideoListener;

/**
 * The 'gstreamer' video driver: each player is jovian/venusian-gstreamer's GstreamerPlayer, a
 * playbin whose frames go through an appsink to a Raven viewport's texture. The package is a
 * suggestion of this one, checked when the driver is made with everything else it needs. It
 * plays on Linux, where Raven has no web view, and on macOS.
 */
class GstreamerVideoDriver implements RavenVideoDriver
{
    /**
     * @throws RuntimeException When ext-gstreamer, jovian/venusian-gstreamer, GStreamer itself or
     *     its appsink element is missing.
     */
    public function __construct()
    {
        if (! extension_loaded('gstreamer')) {
            throw new RuntimeException("The 'gstreamer' video driver needs ext-gstreamer. Install it with 'pie install php-io-extensions/gstreamer'");
        }

        if (! class_exists(GstreamerPlayer::class)) {
            throw new RuntimeException("The 'gstreamer' video driver needs jovian/venusian-gstreamer. Install it with 'composer require jovian/venusian-gstreamer'");
        }

        if (! gst_init_check($argv)) {
            throw new RuntimeException("The 'gstreamer' video driver cannot initialize GStreamer.");
        }

        $sink = gst_element_factory_make('appsink', null);
        if (is_null($sink)) {
            throw new RuntimeException("The 'gstreamer' video driver needs GStreamer's appsink. Install it with 'brew install gstreamer' on macOS or 'apt install gstreamer1.0-plugins-base' on Debian");
        }
        gst_object_unref($sink);
    }

    public function player(RavenVideoListener $listener): RavenVideoPlayer
    {
        return new GstreamerVideoPlayer($listener);
    }

    public function supported(): bool
    {
        return true;
    }
}
