# Contributing to KaririCode Tenancy

Part of the KaririCode Framework. Contributions follow **ARFA 1.3 (Level 1)**
and the **KaririCode Specification V4.11.0**. A pull request is mergeable only
when `composer check` passes.

## Requirements

- PHP 8.4+ and Composer 2
- [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`),
  the release that `.github/workflows/ci.yml` pins by version and SHA-256;
  pcov or Xdebug for mutation testing

There is no QA tool in `require-dev`, no Docker and no Makefile: kcode
installs the toolchain pinned in `devkit.php` into `.kcode/` and runs it
with the configs committed at the root (ADR-011). `require-dev` holds
only the KaririCode packages the suites run against: configurator, database,
http and runtime.

```bash
git clone https://github.com/KaririCode-PHP/tenancy.git
cd tenancy
composer install     # the runtime and the suites' packages, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
```

## Quality Gates

| Gate | Command | Must report |
|---|---|---|
| Tests | `composer test` (`kcode test --testsuite=unit` for one suite) | OK, no warnings, notices, risky tests or deprecations |
| Conformance | `composer test-conformance` | OK |
| PHPStan, level max, strict and PHPUnit rules, cognitive complexity ≤ 15, `src` and `tests` | `composer phpstan` | `[OK] No errors` |
| Psalm, error level 1 | `composer psalm` | `No errors found!` |
| PER Coding Style | `composer cs-check` (`composer cs-fix` to apply) | 0 files to fix |
| Complexity (§13) | `composer complexity` (`kcode complexity`) | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4; `tools/complexity-baseline.json` may only shrink |
| Mutation testing | `composer mutation` | MSI ≥ 80 and covered MSI ≥ 80 |
| Security | `composer security` (`kcode secret:scan`) | valid manifest and lock, no advisories in either lock, no secrets, `fail-closed` tests OK |
| SBOM | `composer sbom` (`kcode sbom`) | CycloneDX 1.5 written to `sbom.cdx.json` |

A surviving mutant is either killed with a test or documented as equivalent
in the newest record in `docs/quality`. The `fail-closed` group
(`kcode test --group=fail-closed`) holds the cases of SPEC-001 §9.6.

## Code Standards

1. `declare(strict_types=1)` in every file; one class, interface, enum or
   trait per file.
2. Concrete classes are `final`; values, resolvers, scopes, bridges,
   `ResolveTenant` and the middleware are `final readonly`.
3. No `toArray()`/`fromArray()`/`jsonSerialize()`, no getters without logic
   (public readonly properties instead), no Manager/Helper/Util names, no
   duck typing (`method_exists()` and its kin).
4. No shared mutable state (Spec V4.11.0 §12): the request's tenant lives in
   the ContextStorage; the only mutable state is the registry's hook record,
   the fallback storage and the provider's container, and the conformance
   suite lists them.
5. Resolvers never throw and never repeat request values in traces; a
   malformed request is unresolved (ADR-002).
6. Every exception carries a code from block TN 9200–9299, implements
   `Exception\TenancyException` and belongs to one kariricode/contract
   family through its kariricode/exception base (ADR-008); `src` throws no
   SPL exception, and messages never contain request values.
7. SQL identifiers are quoted in `DatabaseScope` only; values reach the
   database bound, or validated as UUIDs (ADR-003, ADR-010).
8. Only `DatabaseConnectionHook`, `RuntimeSandboxAdapter` and the provider
   import an optional package; PSR interfaces come from direct requirements.
9. Patterns anchor with `\A` and `\z`; comparisons are strict.
10. Calls with three or more arguments name them (Spec V4.11.0 §30).

### Documentation

- Every type has a docblock with its role, preconditions, thread safety,
  side effects, an example and references (Spec V4.11.0 §17).
- No tautological docs ("Gets the…", "Represents a…") and no
  `{@inheritDoc}`.

### Testing

- Every behaviour change comes with a test; every bug fix with a regression
  test, and the defect is reproduced on the previous code first.
- Requests are real PSR-7 objects (kariricode/http); connections and caches are
  recorded in memory, so the suites touch no database.
- Resolver suites cover what each resolver finds, every reason it declines
  (with the trace) and its constructor's checks.
- Registry and middleware suites cover every failure path and assert that
  nothing stays bound.
- Build exceptions inside a test, not in a data provider, so coverage and
  mutation testing attribute them to it.

## Architecture Decisions

Read `docs/adr/` before structural changes. New decisions get an ADR named
`ADR-NNN-title.md` with the sections Status, Date, Context (with Prior
Art), Decision, Consequences (Positive, Negative), Alternatives Considered
and References.

## Pull Request Process

1. Branch from `main`.
2. Write the failing test first.
3. Implement, then run `composer check`.
4. Add an entry under `[Unreleased]` in `CHANGELOG.md`.
5. Reference the ADRs and SPEC sections your change touches.
