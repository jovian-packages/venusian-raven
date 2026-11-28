<?php

namespace Jovian\Toolkits\Raven\Video;

use Voyager\NutsAndBolts\Manager;
use Jovian\Toolkits\Raven\Video\WebView\WebViewVideoDriver;
use Jovian\Toolkits\Raven\Video\Gstreamer\GstreamerVideoDriver;

/**
 * The players this package's videos are made with: one driver per name, made the first time
 * it is asked for. The default is raven.video.driver. 'webview' (Raven's system web view) and
 * 'gstreamer' (a GStreamer playbin into a viewport's texture) are built in; another package or
 * the app adds a driver with extend().
 */
class RavenVideoManager extends Manager
{
    public function getDefaultDriver(): ?string
    {
        return $this->config->get('raven.video.driver');
    }

    public function driver(?string $driver = null): RavenVideoDriver
    {
        return parent::driver($driver);
    }

    public function createWebviewDriver(): WebViewVideoDriver
    {
        return new WebViewVideoDriver();
    }

    public function createGstreamerDriver(): GstreamerVideoDriver
    {
        return new GstreamerVideoDriver();
    }
}
