# Log

## 2026-12-02

* **New**: [UI primitives](/architecture/ui-primitives.md): `RavenCanvas`, a Raven viewport that shows a topside canvas's frame from its memory: no texture until the first frame, then one texture made from the memory's address and updated by it; rows of exactly width x 4 bytes or a `ToolkitException`; its size asked after every pump. Registered for `TKCanvas` in `RavenAdapterDriver`. Run by the Windowless suite's null renderer: `tests/Windowless/CanvasTest.php`, 8 passed.

## 2026-11-28

* **CI**: `.github/workflows/tests.yml` builds ext-gstreamer from its `0.11.x` branch next to ext-raven, and installs GStreamer (Homebrew's `gstreamer` on macOS; the `libgstreamer*-dev`, plugins-base, good and libav packages on Ubuntu 24.04, whose GStreamer 1.24.2 is ext-gstreamer's floor). `require-dev` has jovian/venusian-gstreamer, which requires ext-gstreamer, so `composer update` failed with ext-gstreamer missing; the `gstreamer` video driver's cases play an H.264 clip and an AAC tone.

* **Version**: 0.11.1 in composer.json, with ext-raven `^0.11.1`; nothing else changed.
* **New**: [Video on Linux - the gstreamer driver](/design/video-gstreamer.md), approved and built: the `gstreamer` video driver, the default on Linux (`raven.video.driver`, [Config](/api/config.md)). jovian/venusian-gstreamer's playbin into an RGBA appsink; after each pump the window calls `frame()` on every view with a player, which puts the frame due now (the preroll while paused) in a viewport's texture, the viewport realtime while it plays; a bar of play or pause, a slider that seeks on release and ends at the duration once known, the time and a sound button (Lucide icons in `resources/icons/`). Needs ext-gstreamer f9a0584 for the preroll pull; jovian/venusian-gstreamer is a suggestion. [UI primitives](/architecture/ui-primitives.md), README. Video tests under the null renderer: Mac 18 passed, 10 skipped, NTS and ZTS; Ubuntu 24.04 16 passed, 12 skipped. Checked by Angel in stargazer2 on macOS and Ubuntu 24.04.

## 2026-11-27

* **New**: [Video](/design/video.md), approved and built: a video manager with drivers in this package (`raven.video.driver`, [Config](/api/config.md)), the `webview` driver today's `RavenVideo` moved (throws `VideoDriverUnsupported` off macOS; each load numbered, a report from an earlier one dropped; a mute made in the page is the view's). `RavenVideo` catches that one class and has no player; while it plays, `RavenWindow::settle()` asks it whether it is still shown and it pauses when not. [UI primitives](/architecture/ui-primitives.md). `VideoManagerTest` (5, one Linux-only) and `VideoTest` (12): headless 8 passed and 9 skipped (no system web view), on Raven's Cocoa platform with `vulkan` 11 passed and 1 skipped (the null-renderer case), NTS and ZTS.
* **Update**: [UI primitives](/architecture/ui-primitives.md): `RavenVideo` for topside's `TKVideo` (topside adb4852), a `<video>` element in Raven's system web view, streams only (a page reads files of its own folder alone); no new bindings. `tests/Windowless/VideoTest.php` with fixtures served by PHP's built-in server with byte ranges; headless 47 passed and 5 skipped (no system web view under the null renderer), the player cases 6 passed with the `vulkan` backend, NTS and ZTS.
* **Update**: [UI primitives](/architecture/ui-primitives.md): a dropdown's option icons and icon-only face (topside 1a701c6): with an icon, or icon-only, a Raven button with the selected icon and the chevron, opening a standalone Raven menu of the options with their icons. The file-or-Raven icon moves to `UI/Support/RavenIcon`, shared with the button. Windowless 45 on NTS and ZTS.

## 2026-11-26

* **New**: [UI primitives](/architecture/ui-primitives.md), [Window](/architecture/window.md): topside 9ca0235. A view reports its size (`RavenWindow::settle()` asks each registered view after a pump); a save panel (`Rfile_dialog_save`, run from the next frame with `Rtask_post` because it waits); `RavenFlow` on `TKFlow`, in the primitive map: `R_WIDGET_WRAP_BOX` in a border, `Rpanel_set_spacing`, `Rborder_set_padding`. No new bindings. `ViewResizedTest`, `SaveTest`, `FlowTest` (18 cases); Windowless 42 pass on 8.4 NTS and ZTS.
* **Update**: [UI primitives](/architecture/ui-primitives.md): a label truncates (topside dd88b89): the adapter cuts the text to the label's width with "…" (`Rfont_measure_text`), caps its desired width at 0 in a FILL slot, and the window cuts it again after each pump when its width changed. `tests/Windowless/LabelTruncateTest.php` (4 cases); Windowless 24 pass on 8.4 NTS and ZTS.
* **Update**: [UI primitives](/architecture/ui-primitives.md): margin in a fixed. The canvas reads no slot padding, so `RavenFixed` moves the slot position in by the left and top margin and covers past the right and bottom margin; a margin changed live re-frames the child. `tests/Windowless/FixedMarginTest.php`; Windowless 20 pass on 8.4 NTS and ZTS.
* **Update**: [Menu bar](/architecture/menu-bar.md): `StandardKind::PASTE_AND_MATCH_STYLE` sends Paste's chord. [Session](/architecture/session.md): `applyColorScheme()` picks the dark or light member of the theme's family. [UI primitives](/architecture/ui-primitives.md): an empty-label button with an icon holds the icon alone; frameless buttons are solid material, so no hover glass.
* **Update**: [UI primitives](/architecture/ui-primitives.md): `RavenScrollView` reports scrolling: Raven has no scroll callback, so while watched a 30 Hz timer compares `Rscroll_box_get_offset` (as the item views do); the position is the box's offset and rect against what its child asks to be. 6 real-window checks on 8.4 NTS and ZTS.
* **Update**: [UI primitives](/architecture/ui-primitives.md), [Window](/architecture/window.md): `ButtonStyle::HELP` drawn as DEFAULT (Raven has no help button); `openUrl()` through `Ropen_url`. Checked in the real app on 8.4 NTS and ZTS.

## 2026-11-25

* **Update**: [Window](/architecture/window.md): alerts (topside 85ef6af), a Raven dialog laid out as `Rmessage_box`. 18 real-window checks on 8.4 NTS and ZTS.
* **Fix**: [UI primitives](/architecture/ui-primitives.md): a fitted picture's height follows its width (once per frame before the layout, through Raven's frame callback: `RavenFrames`); a picture with differing corners is drawn by the border's effect inside its four radii (`resources/shaders/picture.spv`), on the Vulkan backend. Checked in a real app on both builds; the Windowless suite passes.
* **Update**: [UI primitives](/architecture/ui-primitives.md): `RavenWebView` on topside's `TKWebView` (c0bb08a) over Raven's system web view (WKWebView on macOS; `supported()` false elsewhere), loaded and failed from Raven's event callback, the YouTube embed shown; button padding as Raven's padding metrics at 0 and each side on the content's slot (per side, with an icon box too; the padding replaces the theme's). 26 real-window checks on 8.4 NTS and ZTS.

* **Correction**: [UI primitives](/architecture/ui-primitives.md): in a glass theme a set background showed as frosted glass with what is behind blurred through it; a widget given a background is now solid (`Rwidget_set_material`), its colour painted as given. 14 headless and 16 real-window checks on 8.4 NTS and ZTS.

* **Update**: [UI primitives](/architecture/ui-primitives.md): homogeneous columns and rows as equal fill slots, which Raven shares by coefficient alone. 15 headless and 3 real-window checks on 8.4 NTS and ZTS.

* **Update**: [UI primitives](/architecture/ui-primitives.md): label runs through Raven's Markdown (bold and italic; a run's colour not shown; a quarter line taller per line), maximum size (a ceiling keeps the view out of a FILL slot and a filling view asks for the whole ceiling), and the icon after a button's label. 31 headless and 5 real-window checks on 8.4 NTS and ZTS.

* **Update**: [UI primitives](/architecture/ui-primitives.md): clickable groups through an event callback on each group's border (a press and release on it or on passive content inside post `GroupClicked`; controls keep theirs; a list's items now keep their primary clicks too); MOVE transitions not shown (Raven cannot move a widget by its size), the view shows and hides at once. 36 headless and 7 real-window checks on 8.4 NTS and ZTS.

* **Update**: [UI primitives](/architecture/ui-primitives.md): `RavenOverlay` (`R_WIDGET_OVERLAY` in a border; a child that fills both ways is capped to no desired size, so it never sizes the overlay), each corner's own radius on borders (an image's picture and a button take one radius, square when they differ), and clip to the rectangle (Raven has no rounded clip). 27 headless and 18 real-window checks on 8.4 NTS and ZTS.

## 2026-11-24

* **Correction**: [UI primitives](/architecture/ui-primitives.md): a borderless or link button showed no background at rest (Raven's flat button paints none); with a background it is now Raven's default button with its line taken away and the background as its control colours. Flat stays for no background. 20 headless and 10 real-window checks on 8.4 NTS and ZTS.

* **Update**: [UI primitives](/architecture/ui-primitives.md): topside's new settings where Raven shows them natively: per-side live padding, margin, cursor, tooltip and border on every primitive; the button's style, font, text colour, alignment and icon; the search, borderless, read-only and maximum-length field; the link colour. Margin in a fixed, the GRAB cursors and button roles are not shown (Raven has none). A flat button's background no longer brings its hover fill back; a field's background shows over its own fill. 101 headless and 19 real-window checks on 8.4 NTS and ZTS.

* **Manifest**: venusian/framework and venusian/topside required for development at `^0.11.0` (the Windowless suite boots both). Version stays 0.11.0, with ext-raven `^0.11.0`.
* **CI**: `.github/workflows/tests.yml` runs the Windowless suite on ubuntu-24.04 and macos-15, PHP 8.4 and 8.5, NTS and ZTS, on Raven's host platform with the null renderer (no display, no Vulkan loader). ext-raven is built from its `0.11.x` branch (Linux needs only the X11 headers) and venusian/topside resolved from its `0.11.x` checkout.
* **README**: house style (badges, about, learning, AI note, contributing, conduct, security, license); the reference moves to the docs.

## 2026-11-22

* **Creation**: [Menu bar](/architecture/menu-bar.md): `RavenMenuBar` on topside's `TKMenuBar`, with Raven's own API only. [Window](/architecture/window.md) reports activation to topside's menus and takes the bar first in its box; [Session](/architecture/session.md) answers Raven's own Quit with the shown bar's and shows the About dialog. 15 windowless checks on Raven's host platform pass on 8.4 NTS and ZTS (`phpunit.xml`, `tests/Windowless`).
* **Correction**: an image cleared with `setFile(null)` kept its picture (0 passed for no texture); it is `R_INVALID_ID`.
* **Update**: [UI primitives](/architecture/ui-primitives.md): list, collection and tree on Topside's TK classes, in the primitive map.
* **Update**: [UI primitives](/architecture/ui-primitives.md): table and text area on Topside's TK classes, in the primitive map.
* **Update**: [UI primitives](/architecture/ui-primitives.md): scroll view, tab view, split view and grid on Topside's TK classes, in the primitive map.
* **Update**: [UI primitives](/architecture/ui-primitives.md): separator, progress bar, spinner, slider, toggle button, segmented control and image on Topside's TK classes, in the primitive map.

## 2026-11-21

* **Update**: [UI primitives](/architecture/ui-primitives.md): `RavenComboBox` is Raven's editable combo box with no timer watching it; Return under completions submits; a text input takes its font's size. Needs the ext-raven nightly.
* **Correction**: [UI primitives](/architecture/ui-primitives.md): the text input's font size, the focus timer and Return under completions were recorded as Raven's limits; they are this adapter's. The close-time segfault is fixed upstream (`cb77806`).
* **Update**: [UI primitives](/architecture/ui-primitives.md): text input, combo box, date picker and link on Topside's TK classes; text styling moved from the label to `RavenText`. 30 real-window checks pass.
* **Update**: [UI primitives](/architecture/ui-primitives.md): check box, switch and dropdown on Topside's `TKCheckbox`, `TKToggle`, `TKDropdown`, in the primitive map. 11 real-window checks pass.
* **Creation**: [UI primitives](/architecture/ui-primitives.md): column, row, fixed, label and button on Topside's TK classes; the driver declares the primitive map and the window mounts the content column. 35 real-window harness checks pass. Commit d5650d6.
* **Initialization**: bundle created for the Surface toolkit adapter: [Session](/architecture/session.md) (`Raven`, `RavenSession`, `RavenAdapterDriver`), [Window](/architecture/window.md) (`RavenWindow` on Topside's `ToolkitWindow` lifecycle) and [Config](/api/config.md). The bridge-era code is under `deprecated2/` and has no concepts here. Commit `1ebc6c1`.
* Checked in a scratch topside-dev: open, resize from code, confirm-close and `close()` post the right mail. The provider is on `ToolkitAdapterServiceProvider` and builds no driver until `toolkits.default` asks for `raven`.
