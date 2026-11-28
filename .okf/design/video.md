---
type: Design
title: Video
description: The design for TKVideo on Raven - a video manager with drivers inside this package and one built-in driver, 'webview' (Raven's system web view, today's RavenVideo moved into a driver), made on macOS only; a view that pauses when it stops being shown; what Raven gives and what it does not; and the build stages.
tags: [raven, toolkits, video, design]
status: approved
generated: { by: claude-opus/5.5, at: 2026-11-28T23:55:00Z }
sources:
  - id: tkvideo
    resource: ../../venusian/topside/src/Surface/Toolkits/UI/TKVideo.php
    title: TKVideo (the hooks a toolkit fills in)
  - id: manager
    resource: ../../venusian/framework/src/Voyager/NutsAndBolts/Manager.php
    title: Manager (driver(), create{Name}Driver(), extend())
  - id: ravenvideo
    resource: src/UI/RavenVideo.php
    title: RavenVideo today (a video element in Raven's system web view, streams only)
  - id: window
    resource: src/RavenWindow.php
    title: RavenWindow::settle() (what the window compares after each pump)
  - id: gtk-design
    resource: ../venusian-gtk/.okf/design/video.md
    title: The GTK video design (the same manager and interfaces, built 2026-11-27)
  - id: qt-design
    resource: ../venusian-qt/.okf/design/video.md
    title: The Qt video design (the view pauses on hide; the listener's videoMuted)
  - id: appkit-design
    resource: ../venusian-appkit/.okf/design/video.md
    title: The AppKit video design (the media as the page, WebKit's error 204, the document-start script)
  - id: raven-controls
    resource: ../../php-io-extensions/raven/lib/raven/include/raven/raven_controls.h
    title: Raven's system web view (lines 1877-1967), where it is supported
  - id: raven-webkit
    resource: ../../php-io-extensions/raven/lib/raven/src/platform/apple/webkit_web_view.m
    title: Raven's WKWebView (its bridge script, its failure report, load_url on a file)
  - id: raven-widget
    resource: ../../php-io-extensions/raven/lib/raven/include/raven/raven_widget.h
    title: Rwidget_get_visibility, Rwidget_get_parent
  - id: stargazer
    resource: ../../apps/stargazer2/app/Library/MediaLibrary.php
    title: stargazer2's video sources (https mp4 files NASA serves), and app/Apod/StoryDay.php
---

# Status: approved, built

Angel approved this document on 2026-11-27, and it is built in this package. Nothing changed in topside, the framework, ext-raven or stargazer2. Angel checked stargazer2 with `TOOLKIT_DRIVER=raven` on 2026-11-27: a library video and an APOD mp4 day play, and a video stops when its drawer closes.

# What the author gets

`<Video>` on Raven plays through a player the app picks with one config value, as on AppKit, Qt and GTK. One driver is built in: `webview`, Raven's system web view. It plays an `http://` or `https://` source on macOS, which is every source stargazer2 has (the library's renditions and the APOD mp4 days are https files NASA serves). A view that stops being shown pauses. Nothing changes in topside, in the framework, in ext-raven or in stargazer2.

# What Raven gives

| Fact | Where |
|---|---|
| Raven has no media widget. | No header of `Raven.h` names video or media |
| Its system web view is WKWebView on macOS and WebView2 on Windows. On Linux `Rsystem_web_view_is_supported()` is false. ext-raven builds for Linux and macOS. | raven_controls.h:1877-1898 |
| With the null renderer (the tests) there is no system web view on macOS either. | `VideoTest`: the player cases skip there |

So there is no driver named `raven`: `gtk` and `qt` are named for the toolkit's own media, and Raven has none. As on AppKit, a driver is named for what plays the media.

# Manager and drivers

The same shape as GTK's, in this package's own classes.

| Piece | File | What it is |
|---|---|---|
| `RavenVideo` | `src/UI/RavenVideo.php` | The one `TKVideo` of this package (already in the primitive map). It keeps no player code: every `apply*` and `read*` hook forwards to its player, and `supported()` asks the driver. It implements `RavenVideoListener`, and pauses when it stops being shown (below). |
| `RavenVideoManager` | `src/Video/RavenVideoManager.php` | Extends the framework's `Manager`. `getDefaultDriver()` reads `raven.video.driver`. `createWebviewDriver()`; `extend()` for more. |
| `RavenVideoDriver` | `src/Video/RavenVideoDriver.php` | Interface: `player(RavenVideoListener $listener): RavenVideoPlayer`, and `supported(): bool`. A driver checks what it needs when it is made, and throws when something is missing. |
| `VideoDriverUnsupported` | `src/Video/VideoDriverUnsupported.php` | What a driver throws when this system has no player for it. `RavenVideo` catches it. |
| `RavenVideoPlayer` | `src/Video/RavenVideoPlayer.php` | Interface, one per view: `widget(): int` (the Raven widget, placed like any native), `load(?string $url, bool $muted, bool $loop, bool $controls)`, `play()`, `pause()`, `seek(float)`, `setMuted(bool)`, `setLoop(bool)`, `setControls(bool)`, `position(): float`, `duration(): ?float`, `release()`. |
| `RavenVideoListener` | `src/Video/RavenVideoListener.php` | Interface the player reports to: `videoPlaying()`, `videoPaused()`, `videoEnded()`, `videoFailed(?string $reason)`, `videoMuted(bool $muted)`. |
| `WebViewVideoDriver`, `WebViewVideoPlayer` | `src/Video/WebView/` | The `webview` driver. Every line that knows about a web view, a page or a script is in these two files. |

How the view reaches the manager: `RavenAdapterDriver::video(): RavenVideoManager`, built once with the framework core, and `RavenWindow::adapter(): RavenAdapterDriver` (the window already holds its driver), as on GTK.

Config, in `config/raven.php`:

```php
'video' => [
    'driver' => 'webview',
],
```

A driver name the manager does not know throws the manager's own "Driver [x] not supported."

# The webview driver

## When it is made

The constructor throws `VideoDriverUnsupported` (`src/Video/VideoDriverUnsupported.php`, a `RuntimeException`) unless `device_os_family()` is `mac`:

> The 'webview' video driver plays in Raven's system web view, which Raven has on macOS alone. Add a driver for this system with extend() and name it in raven.video.driver.

This is the reverse of GTK's `gtk` driver, which throws on macOS and leaves Linux open: here macOS is built and Linux is the system that throws.

`supported()` is `Rsystem_web_view_is_supported() === R_TRUE`. On macOS that is false only where Raven runs with no window system (the null renderer).

## What the view does with that throw

`RavenVideo` asks the manager for its driver once, when it is built, and catches `VideoDriverUnsupported` there, in this package. A view whose driver cannot be made on this system has no player: `supported()` is false, its native is an empty box (as today's view is where Raven has no web view), and topside posts `VideoFailed` with `TKVideo::NO_PLAYER` for every source itself. That is `TKVideo`'s own answer for a toolkit with no player, so the view stays the concrete of `TKVideo` and adds nothing of its own: an app hears `VideoFailed` on its `failed` handler, as it does for any source that cannot play. GTK's view does the same with its `gtk` driver on macOS.

Only that class is caught. The manager's own "Driver [x] not supported." for a name it does not know is a mistake in the config, and it still throws.

## The player

Today's `RavenVideo` code, moved behind the interface, with two additions. What stays as it is (each line of it ran in `VideoTest` with the `vulkan` backend on 2026-11-27, NTS and ZTS):

* One `Rsystem_web_view_create()` per player. A stream loads as an HTML page holding one `<video>` element, with `Rsystem_web_view_load_html()` and the stream's origin as the base URL. The page is built with the load's muting, looping and controls.
* The page reports through `window.raven.postMessage` (`Rsystem_web_view_set_message_callback`) as JSON: event, position, duration, error. `playing`, `pause`, `ended` and `error` go to the listener; `position()` and `duration()` are the last report.
* WebKit sends `pause` before `ended` at the end, with the position at the duration. That pause is dropped.
* `play()`, `pause()`, `seek()`, `setMuted()`, `setLoop()` and `setControls()` run with `Rsystem_web_view_run_javascript()` once `R_SYSTEM_WEB_VIEW_LOADED` arrives. Until then they wait.
* `R_SYSTEM_WEB_VIEW_FAILED` is `videoFailed()` with `Rsystem_web_view_get_error()`.
* `release()` clears both callbacks, stops the load and loads an empty page, in that order. Both callbacks hold the player weakly.

The two additions:

* **Muting from the transport.** The page also reports the element's `volumechange` with its `muted` value, and the player calls `videoMuted()`. `RavenVideo` then sets its own muting, as the Qt and GTK views do. Today a mute made with WebKit's own control is not known to the view.
* **Each load has its number.** A report carries the number of the load whose page sent it, and a report from an earlier load is dropped, as on AppKit and Qt. Today a report from the page a new source replaced can arrive after the new load starts.

## What it plays

| Source | Result |
|---|---|
| `http://`, `https://` | plays |
| `file://` | `videoFailed()` with `WebViewVideoPlayer::NO_FILES` (today's `RavenVideo::NO_FILES`, moved) |
| null | an empty page |

Why a file does not play, in Raven's own code:

* An HTML string reads no file (WebKit; measured for the AppKit design).
* The route AppKit uses is the media file as the page. Raven's `Rsystem_web_view_load_url()` does load a file with read access to its folder (webkit_web_view.m:338-341). But WebKit ends every media document's navigation with `WebKitErrorDomain` 204, which a player must tell from a failure, and Raven reports a failure as its localized text alone, with no domain and no code (webkit_web_view.m:160-164). A player also takes the element with its own script at document start, and the one script Raven adds there is its own bridge (webkit_web_view.m:273).
* ext-raven binds Raven as it is, and Raven's library is upstream code, not edited.

# A view that stops being shown

A video in a container that hides (a drawer sliding away) must stop, as on Qt and GTK. `VideoTest` has the case since 9235e66; `RavenVideo` has no code for it.

Raven reports no change of visibility, and has no call that says whether a widget is shown: `Rwidget_get_visibility()` is the widget's own setting. `RavenWindow::settle()` already runs after every pump and asks what Raven does not report (a label's width, a view's size). The video joins it:

* `RavenWindow::watchShown(object $view)` and `unwatchShown()`, held in a `WeakMap`, as `watchSize()` is. `settle()` calls `checkShown()` (`@internal`) on each.
* `RavenVideo` is watched from `videoPlaying()` until it pauses, ends, fails or is released, so a window with no playing video walks nothing.
* `checkShown()` reads `Rwidget_get_visibility()` on the view's native and on each parent up (`Rwidget_get_parent()`). When one is not `R_VISIBLE`, the view calls its player's `pause()`. It does not start again when it is shown again.

This is in the view, not the player, so it holds for every driver, as on Qt.

# Tests

* `tests/Windowless/VideoTest.php`: today's eight cases stay, the hide case among them. New cases: a mute made in the page becomes the view's; a new source while one plays posts nothing for the old one. The file case reads `WebViewVideoPlayer::NO_FILES`.
* `tests/Windowless/VideoManagerTest.php`: the default is `webview`; the default is read from `raven.video.driver`; an unknown name throws; a driver added with `extend()` is the one used; `supported()` is the driver's answer; on macOS the `webview` driver is made, and on Linux it throws `VideoDriverUnsupported` with the text above (each of the two runs only on its system); a view whose driver throws it is an empty box, answers `supported()` with false and posts `VideoFailed` with `NO_PLAYER` (a driver added with `extend()` that throws it, so the case runs on both systems).
* The player cases need Raven's system web view, so they run with the `vulkan` backend, which opens a window. The manager cases and the no-player cases run with the null renderer.
* Only these two files; NTS and ZTS.

# Stages

1. The manager, the three interfaces, the config key, `RavenAdapterDriver::video()`, `RavenWindow::adapter()`, and `VideoManagerTest`.
2. The `webview` driver: today's code moved, with the macOS check, the load number and the mute report. `RavenVideo` on the interfaces.
3. The view pauses when it stops being shown: `RavenWindow::watchShown()` and `RavenVideo::checkShown()`.
4. `VideoTest` on both builds.
5. The README line, this bundle's UI primitives page, config page, index and log.
6. stargazer2 with `TOOLKIT_DRIVER=raven`: a library video and an APOD mp4 day play, and a video stops when its drawer closes. Angel's check is the acceptance.

# Not in this work

* A driver for Linux. Raven has no web view there. Built 2026-11-28 as its own design, [Video on Linux - the gstreamer driver](/design/video-gstreamer.md), with `createGstreamerDriver()`.
* Local files in the `webview` driver. They need Raven's library to report a failure's domain and code and to take a script at document start.
* A mail that says "ready to play": its own topside design, as on AppKit.
