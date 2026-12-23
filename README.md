# Bluesky Dungeon Lab

Static frontend for creating and previewing branching story posts for Bluesky.

The optional [Tiger installation](TIGER.md) adds private drafts, OAuth-protected MCP tools and public HTML game releases. The static editor remains usable on its own.

## GitHub Pages

The entry point is `index.html`. To publish it, choose **Settings → Pages → Deploy from a branch**, then select `main` and `/(root)`.

## Current scope

This repository contains the static editor, the PHP backend for Tiger, the database schema, deployment configuration and a private ChatGPT plugin package. ChatGPT Sites hosting configuration and its Worker are not included.

On Tiger, projects and publication histories are stored centrally. Changes are saved automatically, with a browser recovery copy when available. The static version stores its projects in the browser. Both versions support JSON backups.

The [deploy directory](deploy/README.md) contains the current installation and server configuration. Historical update scripts are available in Git history.
