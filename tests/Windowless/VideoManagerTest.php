<?php

declare(strict_types=1);

use Jovian\Toolkits\Raven\Video\RavenVideoDriver;
use Jovian\Toolkits\Raven\Video\RavenVideoPlayer;
use Jovian\Toolkits\Raven\Video\RavenVideoListener;
use Jovian\Toolkits\Raven\Video\RavenVideoManager;
use Jovian\Toolkits\Raven\Video\VideoDriverUnsupported;
use Jovian\Toolkits\Raven\Video\WebView\WebViewVideoDriver;
use Jovian\Toolkits\Raven\Video\WebView\WebViewVideoPlayer;
use Jovian\Toolkits\Raven\Video\Gstreamer\GstreamerVideoDriver;
use Jovian\Toolkits\Raven\Video\Gstreamer\GstreamerVideoPlayer;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;

/*
| The video manager: which driver a video's player comes from. Uses the helpers of
| MenuBarTest.php. Nothing is put on screen.
*/

/** A manager on a core whose raven.video.driver is $driver. */
function ravenVideoManager(string $driver): RavenVideoManager
{
    $app = new RenderedInstance(sys_get_temp_dir());
    $app->registerInstance('config', new Repository(['raven' => ['video' => ['driver' => $driver]]]));

    return new RavenVideoManager($app);
}

function ravenSilentListener(): RavenVideoListener
{
    return new class implements RavenVideoListener {
        public function videoPlaying(): void {}

        public function videoPaused(): void {}

        public function videoEnded(): void {}

        public function videoFailed(?string $reason): void {}

        public function videoMuted(bool $muted): void {}
    };
}

it('makes the webview driver by default on macOS, once, and one manager for the toolkit', function (): void {
    if (device_os_family() !== 'mac') {
        test()->markTestSkipped('The webview driver throws off macOS.');
    }
    [, $driver] = ravenMenus();
    $manager = $driver->video();

    expect($manager->driver())->toBeInstanceOf(WebViewVideoDriver::class)
        ->and($manager->driver())->toBe($manager->driver('webview'))
        ->and($driver->video())->toBe($manager)
        ->and($manager->driver()->supported())->toBe(Rsystem_web_view_is_supported() === R_TRUE);
});

it('refuses the webview driver off macOS, naming what to do', function (): void {
    if (device_os_family() === 'mac') {
        test()->markTestSkipped('The webview driver is made on macOS.');
    }

    expect(fn () => ravenVideoManager('webview')->driver())->toThrow(VideoDriverUnsupported::class, "The 'webview' video driver plays in Raven's system web view, which Raven has on macOS alone. Add a driver for this system with extend() and name it in raven.video.driver.");
});

it('takes the default from raven.video.driver', function (): void {
    $manager = ravenVideoManager('elsewhere');
    $driver = new class implements RavenVideoDriver {
        public function player(RavenVideoListener $listener): RavenVideoPlayer
        {
            throw new LogicException('not used');
        }

        public function supported(): bool
        {
            return true;
        }
    };
    $manager->extend('elsewhere', fn () => $driver);

    expect($manager->driver())->toBe($driver)
        ->and($manager->driver()->supported())->toBeTrue();
});

it('refuses a driver it does not know', function (): void {
    expect(fn () => ravenVideoManager('nothing')->driver())->toThrow(InvalidArgumentException::class, 'Driver [nothing] not supported.');
});

it('gives the webview driver a player on Raven\'s system web view, nothing loaded', function (): void {
    if (device_os_family() !== 'mac') {
        test()->markTestSkipped('The webview driver throws off macOS.');
    }
    ravenMenus();
    $player = ravenVideoManager('webview')->driver()->player(ravenSilentListener());

    expect($player)->toBeInstanceOf(WebViewVideoPlayer::class)
        ->and(Rwidget_get_type($player->widget()))->toBe(R_WIDGET_SYSTEM_WEB_VIEW)
        ->and($player->position())->toBe(0.0)
        ->and($player->duration())->toBeNull();
    $player->release();
    Rwidget_destroy($player->widget());
});

it('makes the gstreamer driver by default on Linux', function (): void {
    if (device_os_family() === 'mac') {
        test()->markTestSkipped('The default on macOS is the webview driver.');
    }
    if (! extension_loaded('gstreamer') || ! class_exists(\Jovian\Media\Gstreamer\GstreamerPlayer::class)) {
        test()->markTestSkipped('The gstreamer driver needs ext-gstreamer and jovian/venusian-gstreamer.');
    }
    [, $driver] = ravenMenus();

    expect($driver->video()->driver())->toBeInstanceOf(GstreamerVideoDriver::class)
        ->and($driver->video()->driver()->supported())->toBeTrue();
});

it('gives the gstreamer driver a player on a viewport, nothing loaded', function (): void {
    if (! extension_loaded('gstreamer') || ! class_exists(\Jovian\Media\Gstreamer\GstreamerPlayer::class)) {
        test()->markTestSkipped('The gstreamer driver needs ext-gstreamer and jovian/venusian-gstreamer.');
    }
    ravenMenus();
    $player = ravenVideoManager('gstreamer')->driver()->player(ravenSilentListener());

    expect($player)->toBeInstanceOf(GstreamerVideoPlayer::class)
        ->and(Rwidget_get_type($player->viewport()))->toBe(R_WIDGET_VIEWPORT)
        ->and(Rtexture_is_valid($player->texture()))->toBe(R_TRUE)
        ->and($player->position())->toBe(0.0)
        ->and($player->duration())->toBeNull();
    $player->release();
    Rwidget_destroy($player->widget());
});
