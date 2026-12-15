# Testing

HideSidebar's tests run inside a MediaWiki installation, the same way CI runs them.

## Layout

- `tests/phpunit/unit/`: tests that need no services (`MediaWikiUnitTestCase`).
  - `HideSidebarHooksTest`: the registered-user path and the handler's signature.
  - `ExtensionJsonTest`: structure checks on `extension.json` (hook name, autoload paths, config entry form).
- `tests/phpunit/integration/`: tests under the real service container (`MediaWikiIntegrationTestCase`).
  - `HideSidebarHooksIntegrationTest`: hook registration, the anonymous-user path with a real
    `Special:UserLogin` URL, the hook run through `HookContainer`, `Skin::buildSidebar()` end to end, and
    rendering an article on Minerva Neue for an anonymous user. The Minerva test is skipped unless the
    MinervaNeue skin is installed; CI installs it in the PHPUnit job.

## Running locally

Clone the extension into `extensions/HideSidebar` of a MediaWiki checkout with Composer dependencies
installed, add `wfLoadExtension( 'HideSidebar' );` to `LocalSettings.php` (or install with
`--with-extensions`), then from the MediaWiki root:

```bash
./vendor/bin/phpunit -- extensions/HideSidebar/tests/phpunit
```

Or only one suite, from the extension directory:

```bash
composer phpunit
```

```bash
composer phpunit:integration
```

Code style and static analysis:

```bash
composer test
```

```bash
composer phan
```

## CI

`.github/workflows/ci.yml` runs lint, PHP_CodeSniffer, minus-x, Phan, and PHPUnit against
MediaWiki REL1_39, REL1_43, REL1_44, and REL1_45.
