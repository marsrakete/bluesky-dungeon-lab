# Bluesky Dungeon Lab

Static frontend for creating and previewing branching story posts for Bluesky.

The optional [Tiger installation](TIGER.md) adds private drafts, OAuth-protected MCP tools and public HTML game releases. The static editor remains usable on its own.

## GitHub Pages

The entry point is `index.html`. To publish it, choose **Settings → Pages → Deploy from a branch**, then select `main` and `/(root)`.

## Current scope

This repository contains the static frontend only. ChatGPT Sites hosting configuration and its Worker are not included. The image generation API and centralized storage are intentionally left for a separate implementation.

The app currently stores project data and publication history in the browser. Keep using **Dungeon-Projekt sichern** for backups until cross-device storage is implemented.

No API keys or personal dungeon projects are included in this repository.
