# ADR-007: Configuration Checked Before the First Request

## Status

Accepted — 2026-09-29 (4.0.1); amended 2026-12-06 (4.2.0), replacing
the configuration sources

## Date

2026-09-29

## Context

The tenancy options choose the isolation strategy and the resolvers. A
configuration that silently falls back to defaults can downgrade
isolation unnoticed: in the 4.0.0 draft a configuration the provider
could not read was ignored (T-09, T-18), an unknown resolver name was
dropped (T-08), and errors surfaced on the first request (T-21).

### Prior Art

- kariricode/mapper, kariricode/i18n and kariricode/observability: the
  provider takes its configuration in the constructor.
- kariricode/console: a `ConfiguratorBridge` built from a closure, so
  the package does not depend on the configurator.

## Decision

4.0.1 read the `tenancy` section from kariricode/configurator's
`Configurator` when bound, else from the container's `config` entry, and
validated it in `boot()`. 4.2.0 keeps the validation and replaces the
sources:

- `Configuration\TenancyConfiguration` holds the options as typed
  values; `TenancyServiceProvider` takes it in its constructor.
  `TenancyConfiguration::fromConfig()` reads the `tenancy` section of
  any configuration source the application uses.
- `fromConfig()` refuses an unknown option and a value of the wrong type
  (9240). An unknown option is refused because a misspelled `stategy`
  left the default strategy in place unnoticed in 4.0.1, which ignored
  unknown keys.
- Ranges and formats are checked by the services that use them (the
  resolvers, `DatabaseScope`, `TenantRegistry` with its hooks), which
  `boot()` builds, so a wrong option or hook fails the boot, not the
  first request.
- The `jwt` alias of the 4.0.0 draft is not accepted; the resolver name
  is `jwt_claim`.

## Consequences

### Positive

- No silent fallback: every mistake fails the boot.
- No dependency on the configurator, unpublished in its 4.x line, or on
  a container entry's shape.

### Negative

- The application passes the section itself:
  `TenancyConfiguration::fromConfig($config['tenancy'] ?? [])`.

## Alternatives Considered

- **Read the configurator from the container (4.0.1):** couples the
  provider to an unpublished contract and to the container's shape, and
  needed stand-ins in the suites.
- **Ignore unknown options:** the silent downgrade this ADR closes.

## References

- SPEC-001 §7; ADR-008 (codes).
