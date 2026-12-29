# QD-V4110-COMPLIANCE: kariricode/tenancy

Quality record of version 5.3.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-29 on revision [`fc93654d5`](https://github.com/KaririCode-PHP/tenancy/commit/fc93654d59116fba9de049cefa9921e2a36a2849),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results, the day of the release and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 87 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 164 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 44 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | tenancy-resolve: 21,954,085 opcache (-7.30%), 15,994,553 jit (+0.88%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 349 tests, 4,473 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 100.00% (507 of 507), domain 100.00% (215 of 215); branches: 97.82% (404 of 413), domain 98.60% (212 of 215); counted on a copy of `src/` in which the 22 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 99%, 588 mutants, 1 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 44 tests, 3,536 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 110 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 45 run, 8 illustrative | pass |

## Reproduction

[CI run 52510741882](https://github.com/KaririCode-PHP/tenancy/actions/runs/52510741882) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`. Xdebug 3.4.5 had one correction there, a bounds check that it lacks when a generator resumes and without which it can end the process.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

The same lanes in 5.2.2, counted with the same image:

| Lane | 5.2.2 | 5.3.0 | Change |
|---|---:|---:|---:|
| `tenancy-resolve`, OPcache | 27,512,085 | 21,954,085 | −20.2% |
| `tenancy-resolve`, JIT | 19,420,555 | 15,994,553 | −17.6% |

## Not automated

An independent reviewer decided these gates on 2026-12-29, on revision
`fc93654d59116fba9de049cefa9921e2a36a2849`. The reviewer is an AI agent (Claude) that wrote
the correction of `TenantRegistry::set()` with its tests (commit fc93654) and the wording of the
corrections of documents that it asked for, and none of the other changes. The coordinating agent
read all of it line by line. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | This review read the whole 5.3.0 section of the changelog, the README, SECURITY.md, SPEC-001 and the decision records that changed, compared them with the code, and checked what they say about PostgreSQL on versions 16 and 17 and about updating, with and without kariricode/framework, in a simulation with Composer. The reviewer wrote the corrected passages: the changelog says first how to get this version, and all three exceptions to the compatibility promise are named. |
| G3: a manual review for P0 issues | Accepted, no P0 | 300,000 random sequences of binding and releasing tenants, with nested work, fibers, and hooks and storages that fail, and 360,000 requests gave the same tenants and the same failures as 5.2.2; the hosts that this version refuses on purpose were left out. This review found one regression, a tenant that stayed bound when a storage of the application refused the next one; the reviewer wrote the correction and its tests, and the commit states that the coordinating agent read them line by line. |
| G4: the declared levels have evidence | Accepted | composer.json, the README and SPEC-001 declare ARFA 1.3 level 1 and ASVS 5.0 level 2, and SECURITY.md names the same ASVS level as its target. This review checked the two rows of the threat table that changed, on SQL identifiers (V1.2.4) and on two tenants in one schema (V8.4.1), against the code, their tests and PostgreSQL 16 and 17; the 44 conformance tests and the 110 tests of the refusals pass. |

The decision covers the commits after that revision as well: they add 2 corrections of documents in the reviewer's own words and this record,
and change nothing else.

This review ran on PHP 8.4.21 and sent the statements that the library writes to PostgreSQL 16.16 and 17.12, without a pooler or a replica; it did not repeat mutation testing or the static analysis of the whole library, which run in CI. The library identifies the tenant and does not authorize the caller; it does not notice an open transaction, cache prefixes of your own that overlap, or a schema name that PostgreSQL keeps for itself, and the README names these limits. A storage of the application that refuses to release a tenant keeps it bound, as in earlier versions, and the worker must be recycled. Seven follow-up points, all older than this release, are kept in a public issue.
