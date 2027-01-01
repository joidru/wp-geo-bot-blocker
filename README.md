# WP Geo Bot Blocker

WordPress plugin for country-based traffic filtering, bot detection and request rate limiting.

## Features

- country allowlist with monitoring and blocking modes;
- verified Google and Yandex crawler bypass using forward-confirmed reverse DNS;
- editable User-Agent keyword filter;
- IP and URL allowlists;
- per-IP request rate limiting;
- compact event log and statistics;
- automatic updates through GitHub Releases.

## Installation

1. Download `wp-geo-bot-blocker.zip` from the latest release.
2. In WordPress open **Plugins → Add New → Upload Plugin**.
3. Activate the plugin.
4. Open **Settings → WP Geo Bot Blocker** and begin with monitoring mode.

## Updates

Installed copies check the latest GitHub Release through the public GitHub API. When a newer release contains the `wp-geo-bot-blocker.zip` asset, WordPress displays its standard **Update now** action.

## Publishing a release

Create and push a tag such as `v1.5.1`. The included GitHub Actions workflow packages the plugin and publishes a release containing `wp-geo-bot-blocker.zip`.

## License

GPL-3.0-only.

For versions before 1.5.0, deactivate SpamBlock first and install the new ZIP manually. Existing options are reused.
