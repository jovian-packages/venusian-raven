---
type: Design
title: Video on Linux - the gstreamer driver
description: The design for TKVideo on Raven on Linux - a 'gstreamer' video driver in this package, jovian/venusian-gstreamer's playbin drawing into an appsink whose newest frame goes to a Raven viewport's texture after each pump, with a control bar of Raven's own; what was measured on Ubuntu 24.04; and the build stages.
tags: [raven, toolkits, video, design, linux, gstreamer]
status: approved
generated: { by: claude-opus/5.5, at: 2026-11-28T23:55:00Z }
sources:
  - id: video-design
    resource: design/video.md
    title: The approved video design (manager, drivers, interfaces; Linux left to its own design)
  - id: viewport
    resource: ../../php-io-extensions/raven/lib/raven/include/raven/raven_viewport.h
    title: Raven's viewport (texture mode, realtime redraw, native child window)
  - id: resources
    resource: ../../php-io-extensions/raven/lib/raven/include/raven/raven_resources.h
    title: Rtexture_create_from_pixels, Rtexture_update, Rtexture_create_from_svg
  - id: icons
    resource: ../../php-io-extensions/raven/lib/raven/src/resources/icons.c
    title: Raven's built-in icons (play, pause; no speaker)
  - id: player
    resource: ../venusian-gstreamer/src/GstreamerPlayer.php
    title: GstreamerPlayer (one playbin, the owner's video sink, busFd()/dispatch())
  - id: gtk-driver
    resource: ../venusian-gtk/src/Video/Gstreamer/GstreamerVideoDriver.php
    title: GTK's gstreamer driver (the same package, a suggestion checked when the driver is made)
  - id: window
    resource: src/RavenWindow.php
    title: RavenWindow::settle() (what the window does after each pump)
  - id: raven
    resource: src/Raven.php
    title: Raven::pump() (sliced waits on Linux, raven.wait_slice_ms)
---

# Status: approved, built

Angel approved this document on 2026-11-28 and it is built in this package, with two bindings added to ext-gstreamer (`gst_app_sink_pull_preroll`, `gst_app_sink_try_pull_preroll`, f9a0584). Angel checked stargazer2 with `TOOLKIT_DRIVER=raven` on the Mac (`RAVEN_VIDEO_DRIVER=gstreamer`) and on Ubuntu 24.04 (the default): library videos, APOD mp4 days and recordings play with sound, and seek. What building it changed from the draft is in [As built](#as-built).

# The problem

On Linux a `<Video>` on Raven has no player. The one driver, `webview`, plays in Raven's system web view, which Raven has on macOS alone (`Rsystem_web_view_is_supported()` is false on Linux), so the driver throws `VideoDriverUnsupported` and the view is an empty box. stargazer2 on Ubuntu 24.04 with `TOOLKIT_DRIVER=raven` plays no library video, no APOD mp4 day and no recording. The approved [video design](/design/video.md) left a Linux driver to a design of its own; this is it.

# The route

GStreamer plays the media: jovian/venusian-gstreamer's `GstreamerPlayer`, the playbin GTK's `gstreamer` driver already uses. Its video goes to an `appsink` that hands over RGBA frames; the newest one goes to a Raven texture shown by a `VIEWPORT` widget (texture mode). The sound goes to playbin's own audio sink (PulseAudio or PipeWire), with no Raven part in it.

| Route | Verdict |
|---|---|
| Viewport texture, frames through `Rtexture_update` | Chosen. Raven draws the texture like any widget: clipped by its parents (a scroll view, a drawer, `cornerRadius` with `clip`), with UI on top, following the layout. |
| Viewport native child window (`Rviewport_set_native`) and a GStreamer overlay sink on its X11 window | Rejected. Raven's header: "Raven cannot draw over or clip that area". The same fault as Qt's `QVideoWidget` on xcb, which stayed in place while its scroll view scrolled until venusian-qt 9b8f078 moved it into a `QGraphicsView`. |
| Viewport draw callback | Rejected. The callback runs on Raven's render thread, where PHP cannot run. |

Every Raven call is bound already: ext-raven's `Rviewport_set_texture`, `Rviewport_set_stretch`, `Rviewport_set_realtime`, `Rtexture_create_from_pixels`, `Rtexture_update`, `Rtexture_destroy`, `Rtexture_create_from_svg`; ext-gstreamer's `gst_app_sink_try_pull_sample`, `gst_sample_get_buffer`, `gst_sample_get_caps`, `gst_buffer_map` (`GstMapInfo::$data`), `gst_buffer_unmap`, `gst_video_info_new`, `gst_video_info_from_caps`, `gst_sample_unref`. ext-gstreamer gains the appsink's preroll pull (see [As built](#as-built)).

# Measured

On gamingpc (Ubuntu 24.04 x86_64, X11, GStreamer 1.24, Raven's Vulkan backend, PHP 8.4 NTS), a probe: one Raven window, one viewport of 640 x 360, `GstreamerPlayer` with the sink `appsink caps=video/x-raw,format=RGBA max-buffers=1 drop=true`, `Rwait_frame(1/60)` in a loop, after each wait `dispatch()` and one `gst_app_sink_try_pull_sample($sink, 0)` whose frame goes to `Rtexture_update`.

| Media | Frames to the texture | Waits | CPU, whole process | Sound |
|---|---|---|---|---|
| APOD 2026-11 SPHEREx mp4, 1280 x 800 H.264, no audio, 6.9 s | 165 in 6.9 s of media: every frame | 61/s | 12% of one core | none in the file |
| Library `A1Launch~medium.mp4`, 1280 x 720 H.264 + AAC, https | 30.0 fps over 9.6 s | 61/s | 13% of one core | PipeWire stream active on the default sink |

An RGBA row is 4 x width bytes, so `GstMapInfo::$data` goes to `Rtexture_update` whole. Each frame is copied twice in memory (the map into a PHP string, the string into the texture); at 720p30 that is about 110 MB/s of copying, which the 13% includes.

# Manager and driver

| Piece | File | What it is |
|---|---|---|
| `RavenVideoManager::createGstreamerDriver()` | `src/Video/RavenVideoManager.php` | Makes the `gstreamer` driver. |
| `GstreamerVideoDriver` | `src/Video/Gstreamer/GstreamerVideoDriver.php` | Checks what it needs when it is made, as GTK's does: ext-gstreamer loaded, `Jovian\Media\Gstreamer\GstreamerPlayer` present, `gst_init_check()`, the `appsink` element. Each missing piece throws `VideoDriverUnsupported` with what to install, so the view is an empty box that posts `VideoFailed` with `NO_PLAYER`, as today. `supported()` is true once made. |
| `GstreamerVideoPlayer` | `src/Video/Gstreamer/GstreamerVideoPlayer.php` | One per view: a `GstreamerPlayer`, the viewport, the texture and the control bar. Implements `RavenVideoPlayer` and `GstreamerPlayerListener`. Every line that knows GStreamer or a texture is in these two files. |

Dependency: jovian/venusian-gstreamer becomes a `suggest` of this package, worded as venusian-gtk's. venusian-raven requires nothing new; an app that wants video on Linux requires jovian/venusian-gstreamer and installs ext-gstreamer.

Config, `config/raven.php`:

```php
'video' => [
    'driver' => env('RAVEN_VIDEO_DRIVER', device_os_family() === 'linux' ? 'gstreamer' : 'webview'),
],
```

"Supported" in its comment becomes `"webview" (macOS), "gstreamer" (Linux)`.

# The player

## Widget

`widget()` is a Raven VBOX: the viewport, filling, then the control bar. The viewport shows the texture with `R_STRETCH_FIT` (the picture's proportions kept, letterboxed in black like the other toolkits' players). The texture is made once with `Rtexture_create_from_pixels` from one black pixel, and freed with `Rtexture_destroy` in `release()`.

## Frames

The sink is `appsink caps=video/x-raw,format=RGBA max-buffers=1 drop=true`: GStreamer keeps the newest frame and drops older ones, so a slow pump shows fewer frames, never late ones. `appsink` syncs on the clock, so the frame it holds is the one due now, and the sound sets the clock.

The frame is pulled on the PHP thread, after each pump. `RavenVideoPlayer` gains `frame(): void`, which `RavenVideo` calls from the window's `settle()` for each video it watches (the list that already holds the playing videos for `checkShown()`). The webview player's `frame()` does nothing. `frame()` calls the player's `dispatch()`, then `gst_app_sink_try_pull_sample($sink, 0)`; a sample is mapped, its size read from its caps, and `Rtexture_update` given the data; then unmapped.

While the media plays the viewport is realtime (`Rviewport_set_realtime`), so Raven draws every vsync and each `Rwait_frame()` returns once a frame (61 per second measured), which is when the frame is pulled. Paused, ended or failed, realtime is off and Raven sleeps; the frame a seek or a load prerolls is pulled at the next pump and drawn with `Rwidget_invalidate`.

Bus messages (loaded, buffering, end, errors) are read by `dispatch()` in `frame()`: on Linux the pump never waits longer than `raven.wait_slice_ms` (8 ms by default) before `settle()` runs, so a report is at most one slice late. `busFd()` is not watched.

## Rules

The rules `GstreamerPlayer` and GTK's `gstreamer` driver already follow: each source loads paused at its start (its first frame shown), the end pauses on the last frame and posts the end, `play()` after the end starts again from the start, looping never ends, a network source held while its buffer fills is not a pause, the first error of a load is the failure with GStreamer's message. Seeks are exact. A view that stops being shown pauses, as the webview driver's does today.

## Control bar

Raven has no media widget and no transport, so the player draws one while the view has controls, as venusian-qt's `qt` driver does: a play or pause button (Raven's `play` and `pause` icons), a position slider (seeks while dragged, follows the player otherwise), the time (`m:ss / m:ss`, `h:mm:ss` from an hour), and a sound button. Raven ships no speaker icon, so the package carries two SVGs in `resources/icons/` (Lucide's `volume-2` and `volume-x`, ISC, the license file beside them), made with `Rtexture_create_from_svg` in `currentColor` so they take the text color as Raven's own icons do. The sound button calls `videoMuted()` on the listener. Without controls the bar is hidden.

# Tests

* `tests/Windowless/VideoManagerTest.php`: on Linux the default driver is `gstreamer` and its player is a `GstreamerVideoPlayer`; each check the driver makes throws `VideoDriverUnsupported` with its text (ext-gstreamer missing is run in a child with `-n`); on macOS the default stays `webview`.
* `tests/Windowless/VideoTest.php`: the 12 existing cases run on both drivers (the dataset Qt's `VideoTest` uses), each on its own system: under Raven's Vulkan backend a fixture plays to its end, pauses and seeks, loops, mutes, fails on a missing file with GStreamer's message, and pauses when hidden. New cases: the texture holds the media's size once it loads; the viewport is realtime only while playing; the bar's play, slider and sound buttons.
* Run on gamingpc (Ubuntu 24.04, X11) and on the Mac, NTS and ZTS, each test file in its own process.

# Stages

1. The driver and the player: `GstreamerVideoDriver`, `GstreamerVideoPlayer`, `frame()` on `RavenVideoPlayer` and from `settle()`, the manager's `createGstreamerDriver()`, the config default, the suggest in `composer.json`, the two icons and their license. The tests above.
2. The [video design](/design/video.md) and [UI primitives](/architecture/ui-primitives.md) say Linux plays through `gstreamer`; [Config](/api/config.md) the new default; the README; the log.
3. stargazer2 on gamingpc with `TOOLKIT_DRIVER=raven`: requires jovian/venusian-gstreamer (a path repository, as its other packages are); a library video, an APOD mp4 day and a recording play with sound, scroll with the page and clip to the drawer's rounded frame, and stop when the drawer closes. That check is Angel's.

# As built

* **Missing pieces throw.** The driver checks ext-gstreamer, jovian/venusian-gstreamer, `gst_init_check()` and the `appsink` element when it is made, and a missing one throws a `RuntimeException` naming what to install, as GTK's `gstreamer` driver does: `RavenVideo` catches `VideoDriverUnsupported` alone, for a system with no player.
* **Frames for every view with a player.** `RavenWindow` keeps a second list beside the shown list: `watchFrames()` from the player's making to its release, so a paused view gets the frame a load or a seek prerolls. The webview player's `frame()` does nothing.
* **The paused frame.** A paused appsink holds the frame it prerolled and `gst_app_sink_try_pull_sample` does not hand it over; `gst_app_sink_try_pull_preroll` does, once, and a sample pulled before it while paused drops it (measured). ext-gstreamer did not bind the preroll pull; it does now. `frame()` pulls the preroll first while paused and the sample while playing, and does not upload a frame whose timestamp is the one in the texture.
* **Samples are unreffed.** ext-gstreamer frees no native object with its PHP object, so `frame()` calls `gst_sample_unref()` after each one; without it every frame leaked (3.7 MB at 720p).
* **The slider seeks on release.** A flushing seek made while another is on its way blocks the PHP thread until GStreamer takes it, 86 to 132 ms on a network source (Ubuntu 24.04, measured), and Raven reports every pointer move of a drag: dragging froze the window. `Rwidget_set_event_callback` on the slider sees the press and the release (the slider holds the pointer, so the release reaches it anywhere); held, the slider shows its time and the player's position does not move it; the release seeks once. A keyboard step seeks at once.
* **The slider's range follows the duration.** A network mp3 reports no duration until it plays (GStreamer 1.24.2: none at load and while paused, 3905 s after 3 s of playing; an mp4 has its duration once loaded), so the range is set whenever the bar shows the position, not once at load.

Tests: `tests/Windowless/VideoTest.php` runs its player cases on both drivers (the `video drivers` dataset), plus three gstreamer cases (the viewport and the bar; a file's frame in the texture at 160 x 120 before it plays, then played to its end; the slider's end at the duration); `tests/Windowless/VideoManagerTest.php` the Linux default and the driver's player. Under the null renderer, `--filter='VideoTest|VideoManagerTest'` on the Windowless suite: Mac 18 passed, 10 skipped (the webview cases and the Linux ones), NTS and ZTS; Ubuntu 24.04 16 passed, 12 skipped (the macOS ones).

