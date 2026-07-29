# Instant Lead Alerts — WordPress plugin

Sends WordPress form submissions to the [Instant Lead Alerts](https://instantleadalerts.com) API for SMS lead notifications.

## Requirements

- WordPress 5.8+
- A site API key from your Instant Lead Alerts dashboard (Connect page)

## Install

1. Download `instant-lead-alerts-wp.zip` from [GitHub Releases](https://github.com/AirWingWebDesignSEO/instant-lead-alerts-wp/releases/latest).
2. In WordPress admin: **Plugins → Add New → Upload Plugin**.
3. Choose the zip file, install, and activate.
4. Go to **Settings → Instant Lead Alerts**.
5. Set **API URL** to `https://instantleadalerts.com/api/leads` (or your staging URL).
6. Paste your **API key** and save.
7. Submit a test form.

## Supported form plugins

- Fluent Forms
- Contact Form 7

The plugin injects a honeypot + page-load timestamp into forms. On Fluent Forms,
those values are stripped from the saved entry (Fluent only keeps configured
fields) but Instant Lead Alerts still reads them from the raw request so spam
scoring can use them.

Phones, alert policy, and service ZIPs are managed in the hosted dashboard — the plugin only stores the API URL and key.

## Updates

The plugin uses [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) against this GitHub repo. When you publish a new release, installed sites see an update in **Dashboard → Plugins**.

## Release process (maintainers)

1. Bump `Version` in `instant-lead-alerts.php` and `ILA_PLUGIN_VERSION`.
2. Run `./scripts/release.sh` from this repo (creates a clean zip).
3. Commit, tag `vX.Y.Z`, and create a GitHub Release attaching `instant-lead-alerts-wp.zip`.

```bash
./scripts/release.sh
git add instant-lead-alerts.php
git commit -m "Release vX.Y.Z"
git tag vX.Y.Z
git push && git push --tags
gh release create vX.Y.Z instant-lead-alerts-wp.zip
```
