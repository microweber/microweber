# Microweber Testing Guide

Microweber includes a comprehensive test suite covering core functionality, modules, and APIs.

## Test Environment Setup
1. Install testing dependencies:
```bash
composer require --dev phpunit/phpunit
```

2. Configure test environment:
```bash
cp .env.testing.example .env.testing
```

## Running Tests

### Basic Test Commands
```bash
# Run the WHOLE suite — use run-tests.sh, NOT `php artisan test`
bash run-tests.sh

# Named suites only
bash run-tests.sh Unit Core

# Only the module groups
bash run-tests.sh --modules

# List the available suites
bash run-tests.sh --list
```

> **Why not `php artisan test` for the full suite?** `php artisan test` (and
> `composer test`) run all ~12,000 tests in **one PHP process**. The suite has a
> ~6 MB/test memory leak, so a single process OOMs (~2 GB RSS) at scale and the
> exhausted process then *pollutes* unrelated tests — producing a few hundred
> spurious failures even though the code is fine. `run-tests.sh` runs **each
> suite in its own process** (bounded budget), which is why CI uses it and why
> the same code is green there but red under a single-process `artisan test`.
> `php artisan test` is fine for a small slice (e.g. one filter), not the whole
> suite.

### Targeted Testing
```bash
# Run a specific test class / method (small slice → artisan/phpunit is fine)
php vendor/bin/phpunit --filter 'ContactFormTest'

# Run a single test file
php vendor/bin/phpunit path/to/Test.php

# run-tests.sh has no passthrough filter — call PHPUnit directly for a slice.
```

> **Do NOT use** `RunInSeparateProcess`, `DatabaseTransactions`, or
> `RefreshDatabase` — the suite manages its own DB lifecycle and these break it.
> Filament/Livewire tests opt into `RunTestsInSeparateProcesses` at the class
> level instead.

### Code Coverage
```bash
# Generate HTML coverage report
php artisan test --coverage-html coverage/

# Generate clover XML report (for CI)
php artisan test --coverage-clover coverage.xml

# Minimum coverage enforcement
php artisan test --min-coverage 80
```

## Test Groups

### Core Test Groups
- `modules` - Module functionality tests
- `forms` - Form builder and validation
- `api` - REST API endpoints
- `ui` - Frontend interaction tests
- `integration` - System integration tests

### Writing Tests
Tests are located in `tests/` directory. Example test structure:

```php
class ExampleTest extends TestCase
{
    public function test_basic_example()
    {
        $response = $this->get('/');
        $response->assertStatus(200);
    }
}
```

## CI/CD Integration

### GitHub Actions Example (PHPUnit)
```yaml
name: Tests
on: [push, pull_request]
jobs:
  phpunit:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v2
      - run: composer install
      - run: npm install
      - run: php artisan test

  dusk:
    needs: phpunit
    runs-on: ubuntu-latest
    services:
      selenium:
        image: selenium/standalone-chrome
        ports:
          - 4444:4444
    steps:
      - uses: actions/checkout@v2
      - run: composer install
      - run: npm install && npm run build
      - run: php artisan dusk:chrome-driver
      - run: php artisan dusk
      env:
        APP_URL: "http://127.0.0.1:8000"
        DB_CONNECTION: sqlite
        DB_DATABASE: ":memory:"
```

### Dusk-Specific Setup
1. Install Dusk:
```bash
composer require --dev laravel/dusk
php artisan dusk:install
```

2. Configure GitHub Secrets:
- Add `APP_KEY` from your .env file as a repository secret
- Add any other sensitive environment variables

3. Chrome Driver Management:
```bash
# Update Chrome Driver version
php artisan dusk:chrome-driver --detect
```

### Important Testing Notes

#### Parallel Testing
Avoid parallel execution for Dusk tests because:
- Browser tests must run sequentially (stateful operations)
- Parallel runs cause resource contention and flaky results
- Failure debugging becomes extremely difficult
- Not supported by Dusk's architecture

Instead:
1. Run tests headlessly: `APP_ENV=dusk.local`
2. Optimize individual test speed
3. Split test suites logically (by module/feature)
4. Scale CI resources vertically

#### Test Suite Names
The actual test suite names are defined in `phpunit.xml` and may differ from:
- The group names used in `@group` annotations
- The terminology used in documentation
- The CLI filter patterns

Always verify suite names in:
```xml
<!-- phpunit.xml -->
<testsuites>
    <testsuite name="Unit">...</testsuite>
    <testsuite name="Feature">...</testsuite>
    <testsuite name="Modules">...</testsuite>
</testsuites>
```



## GitHub Actions workflows (this repo)

The pipeline is split across several workflow files under `.github/workflows/`,
each isolated so one failure doesn't hide the others:

| Workflow | What it runs | Notes |
|---|---|---|
| **PHP Tests (PHPUnit)** | `bash run-tests.sh` (all PHPUnit suites, per-process) | The authoritative PHPUnit gate. |
| **Dusk** | `run-tests.sh` pre-flight, then `php artisan serve` + `php artisan dusk` | Browser suite (Chromedriver, sqlite DB). |
| **Dusk Apache / Dusk Apache Big theme** | Same, but served by Apache (`thunder/apache-shiva-php-action`) | Pinned to `ubuntu-24.04`. |
| **Microweber build & upload** | `bash run-tests.sh` as the "Test before build" gate | Must stay isolated — see the OOM note above. |
| **PHP Templates Tests** | `composer require microweber-templates/<name>` + install, per template (matrix) | Pulls templates from `modules.microweberapi.com` (authed). |

### Dusk pipeline — known gotchas

These are hard-won and easy to re-break:

- **Serve with `php artisan serve`, not `serve-test-code-coverage`.** The custom
  `ServeCodeCoverageTestCommand` extends Laravel's `ServeCommand`, which declares
  `$signature = 'serve …'`; a `$signature` takes precedence over a subclass
  `$name`, so on Laravel 13 / Symfony 7 the custom name is unregistered and the
  command collapses to `serve`. `php artisan serve-test-code-coverage` therefore
  errors with *"Command … is not defined"* and the server never starts (every
  browser test then fails with `net::ERR_CONNECTION_REFUSED`).
- **Start the server after the DB + `.env.dusk` are in place, and wait for it.**
  Start it in the *same* step as `php artisan dusk` (a server backgrounded in its
  own step can be torn down when that step ends) and gate on a readiness poll of
  `http://127.0.0.1:8000`. Log the server output so a boot crash is diagnosable
  instead of surfacing only as a refused connection.
- **Don't pass `--group` / `--exclude-group` to `php artisan dusk`.** In this
  Laravel 13 / Symfony 7 setup laravel/dusk's `ignoreValidationErrors()` isn't
  honored for unknown options, so `php artisan dusk --group=…` errors with *"The
  --group option does not exist."* (the `--` separator mis-parses it into a test
  path, and PHPUnit's CLI takes only one positional path). Run the full suite in
  one `php artisan dusk`.
- **Chrome uses a shared per-process profile** (`storage/app/chrome-profiles/shared-{pid}-{seq}`)
  with auto-recycle. If Chrome fails to *create* a session
  ("session not created: Chrome instance exited"), `DuskTestCase::createBrowsersFor`
  rotates the profile and retries so one bad launch doesn't cascade into every
  remaining test failing. Keep the Chrome args built once (duplicated
  `--user-data-dir` args have bitten this before).
- **PHPUnit pre-flight is `continue-on-error`.** A pre-existing, environment-only
  `Closure::__set_state()` boot artifact can fatal `ContentFieldPackageIntegration
  Test` in the Dusk runner (it doesn't reproduce locally or in the PHP Tests
  workflow); the pre-flight is marked `continue-on-error` so it never blocks the
  browser tests, and the PHP Tests workflow remains the real PHPUnit gate.

## Troubleshooting

### Common Issues
- Database connection errors: Ensure test database is configured
- Environment variables: Verify .env.testing is properly set up
- Timeouts: Increase timeout with `--process-timeout=6000`
- Check the error log at `storage/logs/laravel.log`

### Debugging Tests
```bash
# With Xdebug
php -d xdebug.mode=debug artisan test --filter FailingTest

# With dump statements
php artisan test --filter FailingTest --debug

```
