# Contributing to SDK Runtime

Work on a branch and open a pull request. Read [AGENTS.md](AGENTS.md) for the local workflow and [RELEASING.md](RELEASING.md) before requesting a release. Keep changes to the HTTP client, the runtime and the SDK generator in their respective projects.

For a public API change, include a concrete use case, a regression test and an example in the [usage guide](docs/usage.md). Record the change in the [changelog](CHANGELOG.md). Use synthetic data for tests and keep credentials out of the repository.

## Checks

Install PHP 8.4 or newer with cURL, SimpleXML and the extensions required by PHPUnit. Use a matching development version of SDK Client while working across both packages.

```sh
composer validate --strict --no-check-lock
composer install --no-interaction --prefer-dist
bash ci/run-tests.sh
composer audit --no-interaction
```

The test script expects installed dependencies. It lints PHP, checks the optimized autoloader and runs PHPUnit. PHP 8.5 also runs PHPStan at the maximum level on the runtime and demo, and at level 8 on tests. With PCOV enabled, pass `--coverage` for a Clover report.

CI covers PHP 8.4, 8.5 and 8.6 and the lowest compatible dependency set on PHP 8.4.
