<?php

namespace Jovian\Toolkits\Raven\Video\WebView;

use WeakReference;
use Jovian\Toolkits\Raven\Video\RavenVideoPlayer;
use Jovian\Toolkits\Raven\Video\RavenVideoListener;

/**
 * Raven's system web view (Rsystem_web_view_create: WKWebView on macOS) showing one <video>
 * element. The element plays audio files too, and its controls are the web engine's own
 * transport.
 *
 * The page reports the element's events with window.raven.postMessage (Raven's message
 * callback): playing, pause, ended and error go to the listener, a volumechange's muting too,
 * and every report carries the position and the duration, which position() and duration()
 * read. A pause the element reports at its end is not a pause: WebKit sends it before ended,
 * with the position already at the duration, so a pause there is dropped. Each load has its
 * own number, and a report from an earlier load is dropped. What the player is told goes to
 * the element with Rsystem_web_view_run_javascript once the page has loaded; until then it
 * waits, and the page is built with the muting, looping and controls already set.
 *
 * A stream (http, https) loads as the page's HTML with the stream's origin as its base URL.
 * A file does not play: Raven's web view lets a page read files only in the page's own
 * folder (loadFileURL:allowingReadAccessToURL: on the page's folder; an HTML string has no
 * file access at all), and the media as the page needs what Raven does not give (a failure's
 * domain and code, a script of the player's at document start), so a file source fails with
 * NO_FILES.
 *
 * Both callbacks hold the player weakly: a strong capture would be a cycle through
 * ext-raven's held callbacks that PHP's collector cannot see. The listener is held weakly too.
 */
final class WebViewVideoPlayer implements RavenVideoPlayer
{
    public const string NO_FILES = "Raven's web view reads no files outside the page it shows, so it plays streams (http, https) and no local file.";

    private int $view;

    /** @var WeakReference<RavenVideoListener> */
    private WeakReference $listener;

    /** The current load's number; reports carry it. */
    private int $load = 0;

    /** A stream is loaded: the view's events are its page's. */
    private bool $streaming = false;

    /** The page has loaded: scripts reach the element. */
    private bool $ready = false;

    /** @var list<string> scripts waiting for the page */
    private array $waiting = [];

    private float $at = 0.0;

    private ?float $length = null;

    private bool $released = false;

    public function __construct(RavenVideoListener $listener)
    {
        $this->listener = WeakReference::create($listener);
        $this->view = Rsystem_web_view_create();

        $self = WeakReference::create($this);
        Rsystem_web_view_set_event_callback($this->view, static function (int $view, int $event, mixed $data) use ($self): void {
            $player = $self->get();
            if (is_null($player) || $player->released || ! $player->streaming) {
                return;
            }

            match ($event) {
                R_SYSTEM_WEB_VIEW_LOADED => $player->pageLoaded(),
                R_SYSTEM_WEB_VIEW_FAILED => $player->listener->get()?->videoFailed(self::text(Rsystem_web_view_get_error($view))),
                default => null,
            };
        }, null);
        Rsystem_web_view_set_message_callback($this->view, static function (int $view, ?string $message, mixed $data) use ($self): void {
            $player = $self->get();
            if (! is_null($player) && ! $player->released && $player->streaming) {
                $player->heard($message);
            }
        }, null);
    }

    public function widget(): int
    {
        return $this->view;
    }

    public function load(?string $url, bool $muted, bool $loop, bool $controls): void
    {
        $this->load++;
        [$this->ready, $this->waiting, $this->at, $this->length] = [false, [], 0.0, null];
        $this->streaming = ! is_null($url) && preg_match('#^https?://#i', $url) === 1;

        if (! $this->streaming) {
            Rsystem_web_view_load_html($this->view, '', null);
            is_null($url) || $this->listener->get()?->videoFailed(self::NO_FILES);

            return;
        }

        Rsystem_web_view_load_html($this->view, $this->page($url, $muted, $loop, $controls), self::originOf($url));
    }

    public function play(): void
    {
        $this->tell('document.getElementById("player").play().catch(function(){});');
    }

    public function pause(): void
    {
        $this->tell('document.getElementById("player").pause();');
    }

    public function seek(float $seconds): void
    {
        $this->at = $seconds;
        $this->tell('document.getElementById("player").currentTime='.json_encode($seconds).';');
    }

    public function setMuted(bool $muted): void
    {
        $this->tell('document.getElementById("player").muted='.($muted ? 'true' : 'false').';');
    }

    public function setLoop(bool $loop): void
    {
        $this->tell('document.getElementById("player").loop='.($loop ? 'true' : 'false').';');
    }

    public function setControls(bool $controls): void
    {
        $this->tell('document.getElementById("player").controls='.($controls ? 'true' : 'false').';');
    }

    public function position(): float
    {
        return $this->at;
    }

    public function duration(): ?float
    {
        return $this->length;
    }

    /** The web view draws its own frames. */
    public function frame(): void
    {
    }

    /**
     * The callbacks go first: ext-raven would otherwise hold them until it next sweeps.
     */
    public function release(): void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;
        if (Rwidget_is_valid($this->view) === R_TRUE) {
            Rsystem_web_view_set_event_callback($this->view, null, null);
            Rsystem_web_view_set_message_callback($this->view, null, null);
            Rsystem_web_view_stop($this->view);
            Rsystem_web_view_load_html($this->view, '', null);
        }
    }

    private function pageLoaded(): void
    {
        $this->ready = true;
        [$scripts, $this->waiting] = [$this->waiting, []];
        foreach ($scripts as $script) {
            Rsystem_web_view_run_javascript($this->view, $script, null, null);
        }
    }

    /**
     * One report from the page: {"load": n, "event": ..., "position": s, "duration": s|null,
     * "muted": bool, "error": ...}. One from an earlier load, or not from the page this player
     * built, is dropped.
     */
    private function heard(?string $message): void
    {
        $report = is_null($message) ? null : json_decode($message, true);
        if (! is_array($report) || ($report['load'] ?? null) !== $this->load || ! is_string($report['event'] ?? null)) {
            return;
        }

        if (is_int($report['position'] ?? null) || is_float($report['position'] ?? null)) {
            $this->at = max(0.0, (float) $report['position']);
        }
        $duration = $report['duration'] ?? null;
        $this->length = (is_int($duration) || is_float($duration)) && $duration > 0 ? (float) $duration : null;

        $listener = $this->listener->get();
        match ($report['event']) {
            'playing' => $listener?->videoPlaying(),
            'pause' => $listener?->videoPaused(),
            'ended' => $listener?->videoEnded(),
            'error' => $listener?->videoFailed(is_string($report['error'] ?? null) && $report['error'] !== '' ? $report['error'] : null),
            'volume' => $listener?->videoMuted((bool) ($report['muted'] ?? false)),
            default => null,
        };
    }

    /** Run $script on the element now, or once the page has loaded. */
    private function tell(string $script): void
    {
        if ($this->ready) {
            Rsystem_web_view_run_javascript($this->view, $script, null, null);
        } else {
            $this->waiting[] = $script;
        }
    }

    /**
     * The page: the element filling a black page, the picture whole, and the script that
     * reports its events with this load's number.
     */
    private function page(string $url, bool $muted, bool $loop, bool $controls): string
    {
        $src = htmlspecialchars($url, ENT_QUOTES | ENT_HTML5);
        $flags = implode(' ', array_keys(array_filter(['controls' => $controls, 'muted' => $muted, 'loop' => $loop])));

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            .'html,body{margin:0;height:100%;overflow:hidden;background:#000}'
            .'video{display:block;width:100%;height:100%;object-fit:contain}'
            .'</style></head><body>'
            ."<video id=\"player\" src=\"{$src}\" preload=\"metadata\" playsinline {$flags}></video>"
            .'<script>(function(){var v=document.getElementById("player"),load='.$this->load.';'
            .'function say(e,x){var d=v.duration;window.raven.postMessage(JSON.stringify({load:load,event:e,position:v.currentTime,duration:isFinite(d)?d:null,muted:v.muted,error:x||null}));}'
            .'["playing","ended","loadedmetadata","durationchange","timeupdate","seeked"].forEach(function(e){v.addEventListener(e,function(){say(e);});});'
            .'v.addEventListener("volumechange",function(){say("volume");});'
            .'v.addEventListener("pause",function(){if(!v.ended&&!(v.currentTime>=v.duration)){say("pause");}});'
            .'v.addEventListener("error",function(){var m=v.error;say("error",m?(m.message||("Media error "+m.code+".")):null);});'
            .'})();</script></body></html>';
    }

    /** A stream's origin: what the page resolves against, and the origin it has. */
    private static function originOf(string $url): ?string
    {
        $parts = parse_url($url);

        return isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').'/'
            : null;
    }

    private static function text(?string $text): ?string
    {
        return is_null($text) || $text === '' ? null : $text;
    }
}
