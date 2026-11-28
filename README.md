# Venusian Raven

[![Tests](https://github.com/jovian-packages/venusian-raven/actions/workflows/tests.yml/badge.svg)](https://github.com/jovian-packages/venusian-raven/actions/workflows/tests.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/jovian/venusian-raven.svg)](https://packagist.org/packages/jovian/venusian-raven)
[![Total Downloads](https://img.shields.io/packagist/dt/jovian/venusian-raven.svg)](https://packagist.org/packages/jovian/venusian-raven)
[![License](https://img.shields.io/packagist/l/jovian/venusian-raven.svg)](LICENSE)

## About Venusian Raven

> **Note:** This repository contains the Raven toolkit driver for the Venusian framework. If you want to build an application using Venusian, visit the main [Venusian skeleton repository](https://github.com/VenusianPHP/venusian).

Venusian Raven is the Raven toolkit driver for Venusian Topside: it starts Raven, opens its windows, builds their menu bars and turns Topside's views into Raven widgets through [ext-raven](https://github.com/php-io-extensions/raven), all in the Laravel-like syntax you already know.

Raven is a retained-mode GUI toolkit in C with its own Vulkan renderer and native Cocoa, X11 and Wayland windows. Want an app that looks the same everywhere and draws every pixel itself? Write your view once with Topside and Venusian Raven gives you buttons, text inputs and areas, tables, lists and trees, split and tab views, dialogs, the clipboard, and a menu bar with shortcuts and enabled states, themed Dark, Light, Glass or High Contrast, or from your own theme file.

Linux and macOS. Raven loads the Vulkan loader itself (MoltenVK on macOS).

Need video? A video view plays a file or an https URL through the player you pick in config. On macOS the default plays it in Raven's system web view; on Linux, where Raven has no web view, the default is a GStreamer player (with ext-gstreamer and `jovian/venusian-gstreamer`) whose frames Raven draws like any widget, under a play, position, time and sound bar.

Prefer a native toolkit? Reach for `jovian/venusian-qt`, `jovian/venusian-gtk` or `jovian/venusian-appkit` and keep the same views.

> **Built with AI assistance.** This package was developed LLM-assisted — not vibe-coded. Generated code was deliberately prompted and reviewed by a professional software engineer. See [AI-assisted development](#ai-assisted-development).

## Learning Venusian Raven

Venusian has documentation and guides on the [Venusian website](https://venusian.projectsaturnstudios.com/docs).

## AI-assisted development

This codebase was built with LLM assistance under human direction. Prompts, reviews, and architectural decisions were owned by a professional software engineer — the model accelerates drafting and exploration; it does not replace judgment on APIs, dependency direction, or what ships.

## Contributing

Thank you for considering contributing to Venusian Raven! The contribution guide can be found in the [Venusian documentation](https://venusian.projectsaturnstudios.com/docs/contributions).

## Code of Conduct

In order to ensure that the Venusian community is welcoming to all, please review and abide by the [Code of Conduct](https://venusian.projectsaturnstudios.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

Please review [our security policy](https://github.com/jovian-packages/venusian-raven/security/policy) on how to report security vulnerabilities.

## License

Venusian Raven is open-sourced software licensed under the [MIT license](LICENSE).
