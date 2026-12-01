# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## [1.2.0] - 2026-12-01

### Added

- `--isolate-db` option: for parallel `integration` / `integration-all` runs,
  each ParaTest worker gets its own database (`<db-name>_<worker>`), created
  with `CREATE DATABASE IF NOT EXISTS`. Existing databases are never modified
  or dropped, and `install-config-mysql.php` is never rewritten: per-worker
  configs and a bootstrap wrapper are written to a run-scoped directory under
  `dev/tests/integration/.parallel-tests-plus-runs/`.
- A warning before the run when the installed ParaTest and PHPUnit versions
  are a known-incompatible pair. Best effort: it never blocks a run.
- Extension points, overridable through `di.xml` preferences:
  `ProcessRunnerInterface`, `DatabaseProvisionerInterface`,
  `DbIsolationManagerInterface` and `ParatestCompatibilityCheckerInterface`.

### Changed

- `brianium/paratest` constraint widened to `^6.0 || ^7.4`, so the module
  installs alongside PHPUnit 9 (Magento 2.4.4 to 2.4.6).
- The test suite mapping is now read from the core `DevTestsRunCommand`
  instead of a hand-copied duplicate, so core changes to suite paths are
  picked up automatically. A static copy is kept only as a fallback.
- ParaTest is now run through `symfony/process` with an argument array
  instead of a shell string. New dependency: `symfony/process`.

### Fixed

- `di.xml` preferences for the module's services are now honored: constructor
  arguments are required instead of nullable with a default.
- The working directory is no longer changed with `chdir()`, so a failed or
  interrupted run no longer leaves the CLI in another directory.
- `--arguments` values are no longer interpreted by a shell: quoted values
  stay one argument, and shell metacharacters are passed through literally.

## [1.1.1] - 2026-12-01

### Changed

- Same code as 1.1.0, republished on the corrected Git history.

## [1.1.0] - 2026-08-30

### Added

- CI pipeline (PHPStan, PHP-CS-Fixer, PHPUnit) via GitHub Actions.
- `CONTRIBUTING.md` and `SECURITY.md`.
- `phpunit.xml.dist`, `phpstan.neon.dist` and `.php-cs-fixer.dist.php`.

### Fixed

- The command no longer silently `chdir()`s into a missing `dev/tests/*`
  directory; it now reports the missing directory and fails that suite
  instead of possibly running paratest from an unintended working directory.

### Changed

- Clarified in the README that the DI override is a declarative `preference`
  (not "zero core overrides"), and documented that installing via Composer
  requires a Magento Marketplace `auth.json`.

## [1.0.0] - 2025-11-22

### Added

- Initial release.
- DI override of `Magento\Developer\Console\Command\DevTestsRunCommand` to run
  developer tests through ParaTest.
- `--processes` option to set the number of ParaTest worker processes.
- `--runner` option to select the ParaTest runner (default: `WrapperRunner`).
- Support for static, unit, integration and integrity test suites.

[1.2.0]: https://github.com/CleatSquad/module-parallel-tests-plus/releases/tag/v1.2.0
[1.1.1]: https://github.com/CleatSquad/module-parallel-tests-plus/releases/tag/v1.1.1
[1.1.0]: https://github.com/CleatSquad/module-parallel-tests-plus/releases/tag/v1.1.0
[1.0.0]: https://github.com/CleatSquad/module-parallel-tests-plus/releases/tag/v1.0.0
