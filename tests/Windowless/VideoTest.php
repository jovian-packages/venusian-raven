<?php

declare(strict_types=1);

use Jovian\Toolkits\Raven\UI\RavenVideo;
use Jovian\Toolkits\Raven\Video\VideoDriverUnsupported;
use Jovian\Toolkits\Raven\Video\WebView\WebViewVideoPlayer;
use Jovian\Toolkits\Raven\Video\Gstreamer\GstreamerVideoPlayer;
use Surface\Toolkits\ToolkitSession;
use Surface\Contracts\Toolkits\Mail\Views\VideoEnded;
use Surface\Contracts\Toolkits\Mail\Views\VideoFailed;
use Surface\Contracts\Toolkits\Mail\Views\VideoPaused;
use Surface\Contracts\Toolkits\Mail\Views\VideoPlaying;

/*
| Raven's null renderer: no OS window. Uses the helpers of MenuBarTest.php and
| LabelTruncateTest.php. A video's player comes from raven.video.driver, and each player case
| runs on both drivers. The 'webview' driver is Raven's system web view (WKWebView on macOS)
| showing one <video> element, its events back through window.raven.postMessage; the null
| renderer has no system web view, so there its cases skip. They run on Raven's Cocoa platform
| with the `vulkan` backend: in a workbench copy, ravenApp() in MenuBarTest.php registers no host
| platform and names the 'vulkan' backend; Raven windows then open on screen. The 'gstreamer'
| driver is jovian/venusian-gstreamer's playbin into an appsink whose frames go to a viewport's
| texture: it plays under the null renderer too, and its cases skip where ext-gstreamer or the
| package is missing. The fixtures (a 1.2 s 160 x 120 H.264 clip and a 1 s AAC tone) come from
| PHP's built-in server on 127.0.0.1, with byte ranges (fixtures/serve.php).
*/

dataset('video drivers', ['webview', 'gstreamer']);

/** The video mail the session holds, taken out. @return list<object> */
function ravenVideoMail(array $menus): array
{
    [, , $session] = $menus;
    $mail = Closure::bind(function (): array {
        [$mail, $this->outbox] = [$this->outbox, []];

        return $mail;
    }, $session, ToolkitSession::class)();

    return array_values(array_filter($mail, fn (object $m): bool => str_starts_with($m::class, 'Surface\Contracts\Toolkits\Mail\Views\Video')));
}

/** Frames until $done() holds or $seconds pass, collecting the video mail. @return list<object> */
function ravenVideoUntil(array $menus, object $window, Closure $done, float $seconds = 10.0): array
{
    $mail = [];
    $until = microtime(true) + $seconds;
    do {
        Rwait_frame(0.01);
        $window->settle();
        array_push($mail, ...ravenVideoMail($menus));
    } while (! $done($mail) && microtime(true) < $until);

    return $mail;
}

/** The fixture's address on a server started once for the process. */
function ravenVideoFixture(string $name): string
{
    static $port = null;
    if (is_null($port)) {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $dir = dirname(__DIR__).'/fixtures';
        $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", "{$dir}/serve.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $dir);
        register_shutdown_function(static fn () => proc_terminate($server));
        // Until it answers: a refused connection while it starts is expected, not a warning.
        set_error_handler(static fn (): bool => true);
        $until = microtime(true) + 5.0;
        while (! stream_socket_client("tcp://127.0.0.1:{$port}", $code, $text, 0.1) && microtime(true) < $until) {
            usleep(20_000);
        }
        restore_error_handler();
    }

    return "http://127.0.0.1:{$port}/{$name}";
}

/** Skips the test where $driver cannot be made here. */
function ravenVideoDriver(string $driver): void
{
    if ($driver === 'webview' && device_os_family() !== 'mac') {
        test()->markTestSkipped('The webview driver throws off macOS.');
    }
    if ($driver === 'gstreamer' && (! extension_loaded('gstreamer') || ! class_exists(\Jovian\Media\Gstreamer\GstreamerPlayer::class))) {
        test()->markTestSkipped('The gstreamer driver needs ext-gstreamer and jovian/venusian-gstreamer.');
    }
}

/** @return array{array, object, RavenVideo} */
function ravenVideo(object $test, string $driver = 'webview', bool $player = true): array
{
    ravenVideoDriver($driver);
    $menus = ravenMenus();
    config()->set('raven.video.driver', $driver);
    $test->opened[] = $window = ravenWindow($menus);
    /** @var RavenVideo $video */
    $video = $window->column('m')->video('player')->fill();
    laidOut($window);
    ravenVideoMail($menus);

    if ($player && ! $video->supported()) {
        test()->markTestSkipped('This Raven has no system web view (the null renderer has none).');
    }

    return [$menus, $window, $video];
}

$kinds = fn (array $mail): array => array_map(fn (object $m): string => (new ReflectionClass($m))->getShortName(), $mail);

it('is Raven\'s system web view where Raven has one, and an empty box where it has none', function (): void {
    [, , $video] = ravenVideo($this, 'webview', player: false);

    expect($video->supported())->toBe(Rsystem_web_view_is_supported() === R_TRUE)
        ->and(Rwidget_get_type($video->native()))->toBe($video->supported() ? R_WIDGET_SYSTEM_WEB_VIEW : R_WIDGET_VBOX);
});

it('with no system web view: every source posts VideoFailed with the reason, and nothing plays', function () use ($kinds): void {
    [$menus, $window, $video] = ravenVideo($this, 'webview', player: false);
    if ($video->supported()) {
        test()->markTestSkipped('This Raven has a system web view.');
    }
    $video->setControls(true)->setSource(ravenVideoFixture('clip.mp4'))->play();
    $mail = ravenVideoMail($menus);

    expect($kinds($mail))->toBe(['VideoFailed'])
        ->and($mail[0]->reason)->toBe(\Surface\Toolkits\UI\TKVideo::NO_PLAYER)
        ->and($video->isPlaying())->toBeFalse();
});

it('has no player when its driver cannot be made on this system', function () use ($kinds): void {
    $menus = ravenMenus();
    [, $driver] = $menus;
    $driver->video()->extend('nowhere', fn () => throw new VideoDriverUnsupported('No player here.'));
    config()->set('raven.video.driver', 'nowhere');
    $this->opened[] = $window = ravenWindow($menus);
    /** @var RavenVideo $video */
    $video = $window->column('m')->video('player')->fill();
    laidOut($window);
    ravenVideoMail($menus);
    $video->setSource(ravenVideoFixture('clip.mp4'))->play();
    $mail = ravenVideoMail($menus);

    expect($video->player())->toBeNull()
        ->and($video->supported())->toBeFalse()
        ->and(Rwidget_get_type($video->native()))->toBe(R_WIDGET_VBOX)
        ->and($kinds($mail))->toBe(['VideoFailed'])
        ->and($mail[0]->reason)->toBe(\Surface\Toolkits\UI\TKVideo::NO_PLAYER);
});

it('throws on a driver name the manager does not know', function (): void {
    $menus = ravenMenus();
    config()->set('raven.video.driver', 'nothing');
    $this->opened[] = $window = ravenWindow($menus);

    expect(fn () => $window->column('m')->video('player'))->toThrow(InvalidArgumentException::class, 'Driver [nothing] not supported.');
});

it('loads a file, reads its duration, plays it to the end, and is not playing after', function (string $driver) use ($kinds): void {
    [$menus, $window, $video] = ravenVideo($this, $driver);
    $video->setMuted(true)->setSource(ravenVideoFixture('clip.mp4'));
    ravenVideoUntil($menus, $window, fn (): bool => ! is_null($video->duration()));
    $duration = $video->duration();
    $video->play();
    $mail = ravenVideoUntil($menus, $window, fn (array $mail): bool => in_array('VideoEnded', $kinds($mail), true));

    expect($duration)->toEqualWithDelta(1.2, 0.1)
        ->and($kinds($mail))->toBe(['VideoPlaying', 'VideoEnded'])
        ->and($video->isPlaying())->toBeFalse();
})->with('video drivers');

it('posts VideoPaused on pause, and seeks', function (string $driver) use ($kinds): void {
    [$menus, $window, $video] = ravenVideo($this, $driver);
    $video->setMuted(true)->setSource(ravenVideoFixture('tone.m4a'))->play();
    ravenVideoUntil($menus, $window, fn (array $mail): bool => in_array('VideoPlaying', $kinds($mail), true));
    $video->pause();
    $paused = ravenVideoUntil($menus, $window, fn (array $mail): bool => in_array('VideoPaused', $kinds($mail), true));
    $video->seek(0.5);
    ravenVideoUntil($menus, $window, fn (): bool => false, 0.5);

    expect($kinds($paused))->toBe(['VideoPaused'])
        ->and($video->position())->toEqualWithDelta(0.5, 0.05);
})->with('video drivers');

it('posts VideoFailed with the engine\'s message for a stream it cannot play', function (string $driver) use ($kinds): void {
    [$menus, $window, $video] = ravenVideo($this, $driver);
    $video->setSource(ravenVideoFixture('missing.mp4'));
    $mail = ravenVideoUntil($menus, $window, fn (array $mail): bool => in_array('VideoFailed', $kinds($mail), true));
    $failed = array_values(array_filter($mail, fn (object $m): bool => $m instanceof VideoFailed));

    expect($failed)->toHaveCount(1)
        ->and($failed[0]->source)->toBe(ravenVideoFixture('missing.mp4'))
        ->and($failed[0]->reason)->not->toBeEmpty();
})->with('video drivers');

it('posts VideoFailed for a file, which Raven\'s web view cannot read', function () use ($kinds): void {
    [$menus, $window, $video] = ravenVideo($this);
    $video->setSource(dirname(__DIR__).'/fixtures/clip.mp4');
    $mail = ravenVideoMail($menus);

    expect($kinds($mail))->toBe(['VideoFailed'])
        ->and($mail[0]->reason)->toBe(WebViewVideoPlayer::NO_FILES);
});

it('takes a muting made in the page, as by its own controls', function (): void {
    [$menus, $window, $video] = ravenVideo($this);
    $video->setControls(true)->setSource(ravenVideoFixture('clip.mp4'));
    ravenVideoUntil($menus, $window, fn (): bool => ! is_null($video->duration()));
    Rsystem_web_view_run_javascript($video->native(), 'document.getElementById("player").muted=true;', null, null);
    ravenVideoUntil($menus, $window, fn (): bool => $video->isMuted(), 2.0);

    expect($video->isMuted())->toBeTrue();
});

it('posts nothing for a source it moved on from', function (string $driver) use ($kinds): void {
    [$menus, $window, $video] = ravenVideo($this, $driver);
    $video->setMuted(true)->setSource(ravenVideoFixture('clip.mp4'))->play();
    ravenVideoUntil($menus, $window, fn (array $mail): bool => in_array('VideoPlaying', $kinds($mail), true));
    $video->setSource(ravenVideoFixture('tone.m4a'));
    $mail = ravenVideoUntil($menus, $window, fn (): bool => false, 2.0);

    expect($mail)->toBe([])
        ->and($video->duration())->toEqualWithDelta(1.0, 0.1);
})->with('video drivers');

it('posts nothing from a removed video', function (string $driver) use ($kinds): void {
    [$menus, $window, $video] = ravenVideo($this, $driver);
    $video->setMuted(true)->setSource(ravenVideoFixture('clip.mp4'))->play();
    $video->remove();
    $mail = ravenVideoUntil($menus, $window, fn (): bool => false, 1.5);

    expect($mail)->toBe([]);
})->with('video drivers');

it('pauses when it stops being shown, as a container above it hides', function (string $driver) use ($kinds): void {
    ravenVideoDriver($driver);
    $menus = ravenMenus();
    config()->set('raven.video.driver', $driver);
    $this->opened[] = $window = ravenWindow($menus);
    $drawer = $window->column('m')->column('drawer')->fill();
    /** @var RavenVideo $video */
    $video = $drawer->video('player')->fill();
    laidOut($window);
    ravenVideoMail($menus);
    if (! $video->supported()) {
        test()->markTestSkipped('This Raven has no system web view (the null renderer has none).');
    }
    $video->setMuted(true)->setLoop(true)->setSource(ravenVideoFixture('clip.mp4'))->play();
    ravenVideoUntil($menus, $window, fn (array $mail): bool => in_array('VideoPlaying', $kinds($mail), true));
    $drawer->hide();
    $mail = ravenVideoUntil($menus, $window, fn (array $mail): bool => in_array('VideoPaused', $kinds($mail), true), 3.0);

    expect($kinds($mail))->toBe(['VideoPaused'])
        ->and($video->isPlaying())->toBeFalse();
})->with('video drivers');

it('is a viewport above a hidden bar on the gstreamer driver', function (): void {
    [, , $video] = ravenVideo($this, 'gstreamer');
    /** @var GstreamerVideoPlayer $player */
    $player = $video->player();

    expect($video->supported())->toBeTrue()
        ->and($player)->toBeInstanceOf(GstreamerVideoPlayer::class)
        ->and(Rwidget_get_type($video->native()))->toBe(R_WIDGET_VBOX)
        ->and(Rwidget_get_type($player->viewport()))->toBe(R_WIDGET_VIEWPORT)
        ->and(Rwidget_get_visibility($player->controls()))->toBe(R_COLLAPSED)
        ->and($player->position())->toBe(0.0)
        ->and($player->duration())->toBeNull();
    $video->setControls(true);
    expect(Rwidget_get_visibility($player->controls()))->toBe(R_VISIBLE);
});

it('plays a file on the gstreamer driver, its frame in the texture at the media\'s size', function () use ($kinds): void {
    [$menus, $window, $video] = ravenVideo($this, 'gstreamer');
    /** @var GstreamerVideoPlayer $player */
    $player = $video->player();
    $video->setMuted(true)->setSource(dirname(__DIR__).'/fixtures/clip.mp4');
    ravenVideoUntil($menus, $window, function () use ($player): bool {
        Rtexture_get_size($player->texture(), $width, $height);

        return $width === 160;
    }, 5.0);
    Rtexture_get_size($player->texture(), $width, $height);
    $video->play();
    $mail = ravenVideoUntil($menus, $window, fn (array $mail): bool => in_array('VideoEnded', $kinds($mail), true));

    expect([$width, $height])->toBe([160, 120])
        ->and($kinds($mail))->toBe(['VideoPlaying', 'VideoEnded']);
});

it('ends its slider at the duration once the media reports one, on the gstreamer driver', function (): void {
    [$menus, $window, $video] = ravenVideo($this, 'gstreamer');
    /** @var GstreamerVideoPlayer $player */
    $player = $video->player();
    $video->setControls(true)->setMuted(true)->setSource(ravenVideoFixture('clip.mp4'));
    ravenVideoUntil($menus, $window, fn (): bool => ! is_null($video->duration()));
    ravenVideoUntil($menus, $window, fn (): bool => false, 0.1);
    $slider = Rwidget_get_child($player->controls(), 1);
    Rslider_get_range($slider, $minimum, $maximum, $step);

    expect($minimum)->toBe(0.0)
        ->and($maximum)->toEqualWithDelta($video->duration(), 0.01);
});
