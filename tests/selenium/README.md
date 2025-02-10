# Selenium tests

For more information see https://www.mediawiki.org/wiki/Selenium

## Setup

With [Canasta](https://www.canasta.wiki/):

    canasta create -i titleicon -w main -n localhost -s selenium-test-password
    rm titleicon/config/settings/global/DefaultSettings.php
    canasta extension add TitleIcon --override --branch master -i titleicon

Removing `DefaultSettings.php` makes the wiki readable without logging in, which the tests need. The `--override` flag replaces the copy of TitleIcon bundled with Canasta with a checkout in `titleicon/extensions/TitleIcon`.

## Run all specs

Against Canasta, from `titleicon/extensions/TitleIcon`:

    npm ci
    npm run selenium-test-canasta

The settings for the wiki above are in `tests/selenium/canasta.env`.

Or, from this extension's directory against another running wiki:

    npm run selenium-test

## Run specific tests

Filter by file name:

    npm run selenium-test -- --spec tests/selenium/specs/[FILE-NAME]

Filter by file name and test name:

    npm run selenium-test -- --spec tests/selenium/specs/[FILE-NAME] --mochaOpts.grep [TEST-NAME]
