<?php

namespace Jovian\Toolkits\Raven\Video\Gstreamer;

use REvent;
use GstSample;
use GstMapInfo;
use GstVideoInfo;
use WeakReference;
use Jovian\Media\Gstreamer\GstreamerPlayer;
use Jovian\Toolkits\Raven\Video\RavenVideoPlayer;
use Jovian\Toolkits\Raven\Video\RavenVideoListener;
use Jovian\Media\Gstreamer\GstreamerPlayerListener;

/**
 * One GstreamerPlayer for one video view: a Raven viewport showing a texture that holds the
 * media's newest frame, above a control bar shown while the view has controls: play or pause,
 * a position slider, the time and the sound. Raven has no media widget and no transport, so the
 * bar is this player's, as on GTK and Qt. The viewport fits the picture inside, whole; Raven
 * draws the texture like any widget, so the picture is clipped by what holds it and scrolls with
 * it.
 *
 * The video goes to an appsink of RGBA frames that keeps the newest one only (max-buffers=1,
 * drop=true); the appsink syncs on the clock, so the frame it holds is the one due now. After
 * each pump the view's window calls frame(): it reads the bus, pulls the frame if there is one
 * and puts it in the texture, and moves the bar. While the media plays the viewport is realtime,
 * so Raven draws every vsync and each wait of the pump returns once a frame; otherwise Raven
 * sleeps, and a frame a load or a seek prerolls is drawn at the next pump. The sound goes to
 * playbin's own audio sink.
 *
 * The slider seeks when it is let go (or at once from the keyboard): while it is held it moves
 * with the pointer and shows its time, and the player's position does not move it.
 *
 * What the player reports goes to the view's listener, held weakly; the bar's sound button
 * reports the muting.
 */
final class GstreamerVideoPlayer implements RavenVideoPlayer, GstreamerPlayerListener
{
    private const string SINK = 'appsink caps=video/x-raw,format=RGBA max-buffers=1 drop=true';

    /** The side of the bar's icons, in points. */
    private const float ICON = 18.0;

    private GstreamerPlayer $player;

    private int $host;

    private int $viewport;

    /** The texture the viewport shows: the newest frame; one black pixel before the first. */
    private int $texture;

    private int $bar;

    private int $toggle;

    private int $toggleImage;

    private int $scrub;

    private int $time;

    private int $sound;

    private int $soundImage;

    /** The package's speaker icons (Raven ships none): this player's textures. */
    private int $soundOn;

    private int $soundOff;

    private GstMapInfo $map;

    private GstVideoInfo $info;

    /** @var WeakReference<RavenVideoListener> */
    private WeakReference $listener;

    private bool $controls = false;

    private bool $realtime = false;

    /** The slider is held: it moves with the pointer and the player's position does not move it. */
    private bool $scrubbing = false;

    /** The slider's end: the duration it was last set to (1 while none is known). */
    private float $range = 1.0;

    /** The timestamp of the frame in the texture; null before the first of a load. */
    private ?int $shown = null;

    private bool $released = false;

    public function __construct(RavenVideoListener $listener)
    {
        $this->listener = WeakReference::create($listener);
        $this->player = new GstreamerPlayer($this, self::SINK);
        $this->map = new GstMapInfo();
        $this->info = gst_video_info_new();

        $this->host = Rwidget_create(R_WIDGET_VBOX);
        Rpanel_set_spacing($this->host, 4.0);
        $this->viewport = Rwidget_create(R_WIDGET_VIEWPORT);
        $this->texture = Rtexture_create_from_pixels("\0\0\0\xff", 1, 1);
        Rviewport_set_texture($this->viewport, $this->texture);
        Rviewport_set_stretch($this->viewport, R_STRETCH_FIT);
        Rwidget_add_child($this->host, $this->viewport);
        Rslot_set_fill($this->viewport, 1.0);

        $this->soundOn = self::svg('volume-2');
        $this->soundOff = self::svg('volume-x');
        $this->buildBar();
        Rwidget_add_child($this->host, $this->bar);
        Rwidget_set_visibility($this->bar, R_COLLAPSED);
    }

    public function widget(): int
    {
        return $this->host;
    }

    public function load(?string $url, bool $muted, bool $loop, bool $controls): void
    {
        Rtexture_update($this->texture, "\0\0\0\xff", 1, 1);
        $this->shown = null;
        $this->setMuted($muted);
        $this->setLoop($loop);
        $this->setControls($controls);
        $this->player->load($url);
        $this->range = 1.0;
        Rslider_set_range($this->scrub, 0.0, 1.0);
        $this->showPlaying(false);
    }

    public function play(): void
    {
        $this->player->play();
    }

    public function pause(): void
    {
        $this->player->pause();
    }

    public function seek(float $seconds): void
    {
        $this->player->seek($seconds);
    }

    public function setMuted(bool $muted): void
    {
        $this->player->setMuted($muted);
        Rimage_set_texture($this->soundImage, $muted ? $this->soundOff : $this->soundOn);
        Rwidget_set_tooltip($this->sound, $muted ? 'Unmute' : 'Mute');
        Rwidget_set_accessible_name($this->sound, $muted ? 'Unmute' : 'Mute');
    }

    public function setLoop(bool $loop): void
    {
        $this->player->setLoop($loop);
    }

    public function setControls(bool $controls): void
    {
        $this->controls = $controls;
        Rwidget_set_visibility($this->bar, $controls ? R_VISIBLE : R_COLLAPSED);
        $this->showPosition();
    }

    public function position(): float
    {
        return $this->player->position();
    }

    public function duration(): ?float
    {
        return $this->player->duration();
    }

    /**
     * Read the bus, put the frame due now in the texture, and move the bar while it plays.
     */
    public function frame(): void
    {
        if ($this->released) {
            return;
        }

        $this->player->dispatch();
        if ($this->released) {
            return;
        }

        // Playing, the appsink hands over the frame due now; paused, the frame a load or a seek
        // prerolled, once, and only if it is asked for first: a sample pulled while paused drops
        // it (measured). Playing from there hands over that frame again: it is not drawn twice.
        $sink = $this->player->videoSink();
        if (! is_null($sink)) {
            $sample = $this->player->isPlaying() ? null : gst_app_sink_try_pull_preroll($sink, 0);
            $sample ??= gst_app_sink_try_pull_sample($sink, 0);
            if (! is_null($sample)) {
                $this->show($sample);
                // The PHP object going does not release the sample: only its unref does.
                gst_sample_unref($sample);
            }
        }

        if ($this->controls && $this->player->isPlaying()) {
            $this->showPosition();
        }
    }

    /** The viewport the frames show in. */
    public function viewport(): int
    {
        return $this->viewport;
    }

    /** The texture that holds the newest frame. */
    public function texture(): int
    {
        return $this->texture;
    }

    /** The control bar, shown while the view has controls. */
    public function controls(): int
    {
        return $this->bar;
    }

    /** The GstreamerPlayer this view plays through. */
    public function gstreamer(): GstreamerPlayer
    {
        return $this->player;
    }

    /**
     * The textures go with the player; the widgets go with the view's widget, which the view
     * releases after this.
     */
    public function release(): void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;
        $this->player->release();
        foreach ([$this->toggle, $this->sound] as $button) {
            if (Rwidget_is_valid($button) === R_TRUE) {
                Rbutton_set_clicked_callback($button, null, null);
            }
        }
        if (Rwidget_is_valid($this->scrub) === R_TRUE) {
            Rslider_set_changed_callback($this->scrub, null, null);
            Rwidget_set_event_callback($this->scrub, null, null);
        }
        if (Rwidget_is_valid($this->viewport) === R_TRUE) {
            Rviewport_set_realtime($this->viewport, R_FALSE);
            Rviewport_set_texture($this->viewport, R_INVALID_ID);
        }
        if (Rwidget_is_valid($this->soundImage) === R_TRUE) {
            Rimage_set_texture($this->soundImage, R_INVALID_ID);
        }
        foreach ([$this->texture, $this->soundOn, $this->soundOff] as $texture) {
            Rtexture_is_valid($texture) === R_TRUE && Rtexture_destroy($texture);
        }
        gst_video_info_free($this->info);
    }

    public function gstreamerLoaded(): void
    {
        $this->showPosition();
    }

    public function gstreamerPlaying(): void
    {
        $this->showPlaying(true);
        $this->listener->get()?->videoPlaying();
    }

    public function gstreamerPaused(): void
    {
        $this->showPlaying(false);
        $this->listener->get()?->videoPaused();
    }

    public function gstreamerEnded(): void
    {
        $this->showPlaying(false);
        $this->listener->get()?->videoEnded();
    }

    public function gstreamerFailed(?string $reason): void
    {
        $this->showPlaying(false);
        $this->listener->get()?->videoFailed($reason);
    }

    /** The sample's frame in the texture: an RGBA row is four bytes a pixel, so the data goes whole. */
    private function show(GstSample $sample): void
    {
        $caps = gst_sample_get_caps($sample);
        $buffer = gst_sample_get_buffer($sample);
        if (is_null($caps) || is_null($buffer) || $buffer->pts() === $this->shown) {
            return;
        }
        if (! gst_video_info_from_caps($this->info, $caps) || ! gst_buffer_map($buffer, $this->map, GST_MAP_READ)) {
            return;
        }
        $this->shown = $buffer->pts();

        Rtexture_update($this->texture, $this->map->data, $this->info->width(), $this->info->height());
        gst_buffer_unmap($buffer, $this->map);
        $this->map->data = '';
        Rwidget_invalidate($this->viewport);
    }

    /** The control bar: play or pause, the position, the time, the sound. */
    private function buildBar(): void
    {
        $this->bar = Rwidget_create(R_WIDGET_HBOX);
        Rpanel_set_spacing($this->bar, 8.0);
        [$this->toggle, $this->toggleImage] = self::barButton(Ricon_get('play'), 'Play');
        $this->scrub = Rwidget_create(R_WIDGET_SLIDER);
        Rslider_set_range($this->scrub, 0.0, 1.0);
        Rwidget_set_accessible_name($this->scrub, 'Position');
        $this->time = Rlabel_create('0:00 / 0:00');
        [$this->sound, $this->soundImage] = self::barButton($this->soundOn, 'Mute');
        foreach ([$this->toggle, $this->scrub, $this->time, $this->sound] as $child) {
            Rwidget_add_child($this->bar, $child);
            Rslot_set_valign($child, R_VALIGN_CENTER);
        }
        Rslot_set_fill($this->scrub, 1.0);

        $self = WeakReference::create($this);
        $live = static fn (): ?self => ($player = $self->get()) === null || $player->released ? null : $player;
        Rbutton_set_clicked_callback($this->toggle, static function () use ($live): void {
            $player = $live();
            is_null($player) || ($player->player->isPlaying() ? $player->pause() : $player->play());
        }, null);
        Rbutton_set_clicked_callback($this->sound, static function () use ($live): void {
            $player = $live();
            if (! is_null($player)) {
                $muted = ! $player->player->isMuted();
                $player->setMuted($muted);
                $player->listener->get()?->videoMuted($muted);
            }
        }, null);
        // The user's move only: Rslider_set_value() from showPosition() reports none. Held, the
        // slider shows the time it is at, and the seek waits for the release: a flushing seek
        // made while another is on its way blocks the PHP thread until GStreamer takes it (about
        // 100 ms on a network source, measured), and Raven reports every pointer move.
        Rslider_set_changed_callback($this->scrub, static function (int $slider, float $value) use ($live): void {
            $player = $live();
            if (is_null($player)) {
                return;
            }
            $player->scrubbing ? $player->showTime(max(0.0, $value)) : $player->seek(max(0.0, $value));
        }, null);
        // The press comes before the slider moves; the release reaches the slider while it holds
        // the pointer, wherever the pointer is.
        Rwidget_set_event_callback($this->scrub, static function (int $slider, REvent $event) use ($live): int {
            $player = $live();
            if (is_null($player) || $event->button !== R_MOUSE_LEFT) {
                return R_FALSE;
            }
            if ($event->type === R_EVENT_MOUSE_DOWN) {
                $player->scrubbing = true;
            } elseif ($event->type === R_EVENT_MOUSE_UP && $player->scrubbing) {
                $player->scrubbing = false;
                $player->seek(max(0.0, Rslider_get_value($slider)));
            }

            return R_FALSE;
        }, null);
    }

    /** @return array{int, int} a flat button holding an icon alone, and the icon's image */
    private static function barButton(int $texture, string $name): array
    {
        $button = Rbutton_create('');
        Rbutton_set_style($button, R_BUTTON_FLAT);
        $label = Rwidget_get_child($button, 0);
        Rwidget_remove_child($button, $label);
        Rwidget_destroy($label);

        $image = Rwidget_create(R_WIDGET_IMAGE);
        Rimage_set_stretch($image, R_STRETCH_FIT);
        Rimage_set_texture($image, $texture);
        Rwidget_set_size($image, self::ICON, self::ICON);
        Rwidget_add_child($button, $image);
        Rwidget_set_tooltip($button, $name);
        Rwidget_set_accessible_name($button, $name);

        return [$button, $image];
    }

    /** One of the package's icons, drawn in currentColor so it takes the text's color. */
    private static function svg(string $name): int
    {
        $svg = (string) file_get_contents(dirname(__DIR__, 3)."/resources/icons/{$name}.svg");

        return Rtexture_create_from_svg($svg, strlen($svg), 2.0);
    }

    private function showPlaying(bool $playing): void
    {
        Rimage_set_texture($this->toggleImage, Ricon_get($playing ? 'pause' : 'play'));
        Rwidget_set_tooltip($this->toggle, $playing ? 'Pause' : 'Play');
        Rwidget_set_accessible_name($this->toggle, $playing ? 'Pause' : 'Play');
        if ($playing !== $this->realtime && Rwidget_is_valid($this->viewport) === R_TRUE) {
            Rviewport_set_realtime($this->viewport, $playing ? R_TRUE : R_FALSE);
            $this->realtime = $playing;
        }
        $this->showPosition();
    }

    /**
     * The slider and the time at the player's position, unless the slider is held. The slider
     * ends at the duration once the media reports one: a network mp3 reports none until it
     * plays (measured on GStreamer 1.24), where an mp4 has one once loaded.
     */
    private function showPosition(): void
    {
        if ($this->scrubbing) {
            return;
        }

        $range = max(1.0, $this->player->duration() ?? 0.0);
        if ($range !== $this->range) {
            $this->range = $range;
            Rslider_set_range($this->scrub, 0.0, $range);
        }

        $position = $this->player->position();
        Rslider_set_value($this->scrub, $position);
        $this->showTime($position);
    }

    private function showTime(float $position): void
    {
        Rlabel_set_text($this->time, self::clock($position).' / '.self::clock($this->player->duration() ?? 0.0));
    }

    /** m:ss, or h:mm:ss from an hour. */
    private static function clock(float $seconds): string
    {
        $s = (int) floor(max(0.0, $seconds));

        return $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
    }
}
