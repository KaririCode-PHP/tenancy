# QD-V480-COMPLIANCE: kariricode/tenancy

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `6e12b01330f711885ecd7d9c693803e44e3659b1`
(2026-12-21), [run 50887537991](https://github.com/KaririCode-PHP/tenancy/actions/runs/50887537991), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 5.2.2, released from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 88 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 161 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 44 file(s) in 39 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4) | tenancy-resolve 23,684,092 (opcache) and 15,855,561 (jit) instructions per steady pass of 1,000 requests, PHP 8.4.28, +0.00% of the baseline with `opcache.file_update_protection=0`; 5.0.0 counts the same on the same lane (local run; ADR-013) | pass |
| Unit tests | `composer test` | every suite passes; failOn* set | 336 tests, 4396 assertions | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 100%, mutation code coverage 100%, 0 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 8 examples: 1 passed, 0 failed, 7 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. `psalm.xml` suppresses `NoInterfaceProperties` (see the file).

The warning of `kcode spec:check` says that kcode 1.9.0 checks against the
4.8.0 manifest it bundles while the component declares 4.8.1, a patch that
changes no rule (E-093).

## Reproduction

CI repeats every row above but the instruction counts on each push to `main`
and on each pull request. CI does not install Valgrind: `composer
perf-cachegrind` runs where it is installed, against the baseline in
`tools/quality/devkit-instructions.json` (PHP 8.4.28, OPcache with and
without the JIT; ADR-013).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
