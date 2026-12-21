# ADR-011: Quality Gates through KaririCode Devkit 1.3.1

## Status

Accepted — V4.2.0

## Date

2026-12-06

## Context

The 4.0.1 tarball listed PHP-CS-Fixer, PHPStan, PHPUnit, Psalm and the
cognitive-complexity rules in `require-dev`, ran them through composer
scripts, had no lock, no mutation testing and no CI; the repository was
empty. Spec V4.3.3 §29.1 names eight gates and §32 a pinned supply
chain; the KaririCode libraries run them through KaririCode Devkit
(`kcode`), which since 1.3.0 also ships the complexity check, the secret
scan and the SBOM.

### Prior Art

- kariricode/mapper, kariricode/normalizer and kariricode/parser: no
  QA tool in `require-dev`, no Docker or Makefile; kcode installs the
  toolchain pinned in `devkit.php` and runs it with the root configs.

## Decision

- `devkit.php` pins PHPUnit 11.5.56, PHPStan 2.3.7 with
  phpstan-strict-rules 2.1.2, phpstan-phpunit 2.1.4 and
  tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer
  3.95.27 and Infection 0.35.10, with `root_configs` on.
- `composer check` runs style, PHPStan (level max on `src` and `tests`),
  Psalm (level 1), `kcode complexity` against
  `tools/complexity-baseline.json`, the three suites and mutation
  testing (MSI ≥ 80); `composer security` validates the manifest,
  audits both locks and runs `kcode secret:scan` with its self-test;
  `composer sbom` runs `kcode sbom`.
- `require-dev` holds only the packages the suites run against,
  kariricode/database (the `Connection` of DatabaseConnectionHook) and
  kariricode/http (real PSR-7 requests and a PSR-17 factory); no QA tool.
- kariricode/runtime is not on Packagist yet, so the suites, PHPStan,
  Psalm and Infection read stand-ins of its contract (ADR-001).
- CI pins kcode 1.3.1 by version and SHA-256 and every action by commit
  SHA, runs the gates on PHP 8.4 and the suites on PHP 8.5 with the
  lowest dependencies, and reviews dependencies on pull requests.
- Psalm 6.19 does not model PHP 8.4 interface properties:
  `NoInterfaceProperties` is suppressed in `psalm.xml`, as in the other
  libraries; PHP and PHPStan check those properties.

## Consequences

### Positive

- Every contributor and CI run the same tools at the same versions.
- The package's development dependencies are the two it is tested
  against.

### Negative

- Contributors install kcode once.

## Alternatives Considered

- **QA tools in `require-dev`:** the tarball's state; versions drift
  between libraries and pollute applications' dependency graphs.
- **Mock PSR-7 requests:** header case-insensitivity, repeated headers
  and URI parsing would be the mocks' behaviour, not PSR-7's.

## References

- Spec V4.3.3 §29.1, §32; KaririCode Devkit 1.3.1.
