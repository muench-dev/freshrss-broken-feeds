# Broken Feeds for FreshRSS

Find failed subscriptions across all categories, sorted by the most recent
failed update. Select **Feed settings** to see the reason alongside the normal
FreshRSS form. Use **Broken feeds** above the form to return to the list.

## Installation

Run this from your FreshRSS directory:

```sh
git clone https://github.com/muench-dev/freshrss-broken-feeds.git
cp -R freshrss-broken-feeds/xExtension-BrokenFeeds extensions/
```

Enable **Broken Feeds** under **Configuration → Extensions** for your account.
Open the gear menu and select **Broken feeds**. The interface is available
in English and German. Tested with FreshRSS 1.31.1 and PHP 8.4.

## Where the reasons come from

The list includes muted feeds with a recorded update error. A successful
refresh clears the error. Opening the list does not fetch any feeds.

FreshRSS records a failure time on each feed. The extension matches that time
and the feed URL against your account's log. It explains common HTTP, network,
certificate, XPath and parsing errors without displaying raw log messages.
Details may be unavailable if the log was cleared, the URL changed, the
timestamp is missing or the message format is unfamiliar.

## Tests

From this repository, with PHP 8.4 and the FreshRSS dependencies installed:

```sh
git clone -b 1.31.1 --depth 1 https://github.com/FreshRSS/FreshRSS.git freshrss
php tests/run.php
```

The suite starts a local PHP server with temporary SQLite accounts and
synthetic logs. It exercises activation, access control, settings, diagnostics,
translations and recovery.

GitHub Actions adapts the [FreshRSS extension checks][upstream] for this PHP
extension. Pushes and pull requests to `main` run the suite, syntax checks,
PHP_CodeSniffer, PHPStan, Markdown linting, spelling and a workflow audit.

[upstream]: https://github.com/FreshRSS/Extensions/tree/main/.github
