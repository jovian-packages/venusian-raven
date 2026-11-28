<?php

namespace Jovian\Toolkits\Raven\UI;

use Surface\Toolkits\UI\TKVideo;
use Jovian\Toolkits\Raven\RavenWindow;
use Jovian\Toolkits\Raven\Video\RavenVideoDriver;
use Jovian\Toolkits\Raven\Video\RavenVideoPlayer;
use Jovian\Toolkits\Raven\Video\RavenVideoListener;
use Jovian\Toolkits\Raven\Video\VideoDriverUnsupported;
use Jovian\Toolkits\Raven\UI\Concerns\RavenNative;

/**
 * A video view. The player is made by the video manager's driver (raven.video.driver): this
 * view places the player's widget and hands it every call. What the player reports comes back
 * through RavenVideoListener and is posted as Topside's video mail; a muting the player's own
 * transport makes is this view's muting too.
 *
 * The view asks the manager for its driver once. A driver made on a system it has no player
 * for throws VideoDriverUnsupported (the 'webview' driver off macOS): the view catches it and
 * has no player, and so has a driver that is made but cannot play here (supported() false).
 * The view is then an empty box that lays out like any primitive, supported() is false, and
 * topside answers every source with VideoFailed (TKVideo::NO_PLAYER) itself. Every other throw
 * (a driver name the manager does not know, a driver missing what it needs) goes on.
 *
 * Raven reports no change of visibility, so while the media plays the view's window asks it
 * after every pump whether it is still shown (checkShown()): when the view or a container above
 * it is no longer visible (a drawer sliding away), the media pauses. It does not start again
 * when it is shown again.
 *
 * A player that draws its frames itself (the 'gstreamer' driver's, into a texture) shows each
 * one when the window calls frame() after a pump; the window does so for every view that has a
 * player, playing or not, so a frame a load or a seek prerolls is shown too.
 */
class RavenVideo extends TKVideo implements RavenVideoListener
{
    use RavenNative {
        releaseNative as private releaseWidget;
    }

    private ?RavenVideoPlayer $player = null;

    /** The driver; null when this system has no player for it. */
    private ?RavenVideoDriver $driver = null;

    /** The manager was asked for the driver. */
    private bool $asked = false;

    /** The window asks after each pump whether the view is still shown. */
    private bool $watching_shown = false;

    public function supported(): bool
    {
        return $this->driver()?->supported() ?? false;
    }

    protected function bootstrapNative(): void
    {
        if (! $this->supported()) {
            // No player here: an empty box lays out like any primitive.
            $this->adoptNative(Rwidget_create(R_WIDGET_VBOX), wrapped: false);

            return;
        }

        $this->player = $this->driver->player($this);
        $this->adoptNative($this->player->widget(), wrapped: false);
        /** @var RavenWindow $window */
        $window = $this->window();
        $window->watchFrames($this);
    }

    /**
     * The player goes first, so a removed view hears nothing more.
     */
    protected function releaseNative(): void
    {
        $this->watchShown(false);
        if (! is_null($this->player)) {
            /** @var RavenWindow $window */
            $window = $this->window();
            $window->unwatchFrames($this);
        }
        $this->player?->release();
        $this->player = null;
        $this->releaseWidget();
    }

    protected function applySource(?string $url): void
    {
        $this->player->load($url, $this->muted, $this->looping, $this->controls);
    }

    protected function applyPlay(): void
    {
        $this->player->play();
    }

    protected function applyPause(): void
    {
        $this->player->pause();
    }

    protected function applySeek(float $seconds): void
    {
        $this->player->seek($seconds);
    }

    protected function applyMuted(bool $muted): void
    {
        $this->player->setMuted($muted);
    }

    protected function applyLoop(bool $loop): void
    {
        $this->player->setLoop($loop);
    }

    protected function applyControls(bool $controls): void
    {
        $this->player->setControls($controls);
    }

    protected function readPosition(): float
    {
        return $this->player->position();
    }

    protected function readDuration(): ?float
    {
        return $this->player->duration();
    }

    /** The player the driver made for this view; null when it has none here. */
    public function player(): ?RavenVideoPlayer
    {
        return $this->player;
    }

    public function videoPlaying(): void
    {
        $this->playing();
        $this->watchShown(! $this->isRemoved());
    }

    public function videoPaused(): void
    {
        $this->watchShown(false);
        $this->paused();
    }

    public function videoEnded(): void
    {
        $this->watchShown(false);
        $this->ended();
    }

    public function videoFailed(?string $reason): void
    {
        $this->watchShown(false);
        $this->failed($reason);
    }

    public function videoMuted(bool $muted): void
    {
        if (! $this->isRemoved()) {
            $this->setMuted($muted);
        }
    }

    /**
     * After each pump: the player shows the frame due now (a player whose widget draws its own
     * does nothing).
     *
     * @internal RavenWindow
     */
    public function frame(): void
    {
        $this->isRemoved() || $this->player?->frame();
    }

    /**
     * Pause when the view or a container above it is no longer visible.
     *
     * @internal RavenWindow
     */
    public function checkShown(): void
    {
        if ($this->isRemoved()) {
            $this->watchShown(false);

            return;
        }

        for ($widget = $this->native; $widget !== 0 && $widget !== R_INVALID_ID; $widget = Rwidget_get_parent($widget)) {
            if (Rwidget_get_visibility($widget) !== R_VISIBLE) {
                $this->watchShown(false);
                $this->pause();

                return;
            }
        }
    }

    private function watchShown(bool $on): void
    {
        if ($on === $this->watching_shown) {
            return;
        }

        $this->watching_shown = $on;
        /** @var RavenWindow $window */
        $window = $this->window();
        $on ? $window->watchShown($this) : $window->unwatchShown($this);
    }

    /**
     * The driver, asked for once; null when it cannot be made on this system.
     */
    private function driver(): ?RavenVideoDriver
    {
        if (! $this->asked) {
            $this->asked = true;
            /** @var RavenWindow $window */
            $window = $this->window();
            try {
                $this->driver = $window->adapter()->video()->driver();
            } catch (VideoDriverUnsupported) {
                $this->driver = null;
            }
        }

        return $this->driver;
    }
}
