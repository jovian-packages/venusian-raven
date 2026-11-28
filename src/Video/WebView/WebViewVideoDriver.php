<?php

namespace Jovian\Toolkits\Raven\Video\WebView;

use Jovian\Toolkits\Raven\Video\RavenVideoDriver;
use Jovian\Toolkits\Raven\Video\RavenVideoPlayer;
use Jovian\Toolkits\Raven\Video\RavenVideoListener;
use Jovian\Toolkits\Raven\Video\VideoDriverUnsupported;

/**
 * The 'webview' video driver: each player is Raven's system web view (WKWebView on macOS)
 * showing one <video> element, Raven having no media widget of its own.
 *
 * macOS: built. Linux: Raven has no web view there, and the driver throws when it is made.
 * supported() is Raven's answer: false on macOS only where Raven runs with no window system
 * (the null renderer).
 */
class WebViewVideoDriver implements RavenVideoDriver
{
    /**
     * @throws VideoDriverUnsupported Anywhere but macOS.
     */
    public function __construct()
    {
        if (device_os_family() !== 'mac') {
            throw new VideoDriverUnsupported("The 'webview' video driver plays in Raven's system web view, which Raven has on macOS alone. Add a driver for this system with extend() and name it in raven.video.driver.");
        }
    }

    public function player(RavenVideoListener $listener): RavenVideoPlayer
    {
        return new WebViewVideoPlayer($listener);
    }

    public function supported(): bool
    {
        return Rsystem_web_view_is_supported() === R_TRUE;
    }
}
