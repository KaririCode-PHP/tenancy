<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: ConfigurationException ────────────────────────────────
// The setup is wrong: an option, a binding, the boot order (9240–9242).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a mistake in the setup, found before any request is served: an
 * option that is unknown, of the wrong type or out of range, in the
 * tenancy configuration or in the constructor of a resolver or a scope
 * (9240); a container entry that is not an instance of the type the
 * provider needs (9241); TenancyServiceProvider::boot() run before
 * register() (9242). A silent fallback could downgrade the isolation
 * strategy, so none of these is ignored (ADR-007).
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw ConfigurationException::invalidOption('strategy', 'must be one of schema_search_path, rls_parameter, query_condition');
 *
 * References: ADR-007; ADR-008.
 *
 * @api
 */
final class ConfigurationException extends ConfigurationBase implements TenancyException
{
    public static function invalidOption(string $option, string $constraint): self
    {
        return new self(TenancyCode::InvalidOption, 'The tenancy option ' . self::quote($option) . " {$constraint}.");
    }

    public static function invalidBinding(string $id, string $expected, string $actual): self
    {
        return new self(TenancyCode::InvalidBinding, 'The container entry ' . self::quote($id) . " must be {$expected}; it is {$actual}.");
    }

    public static function bootBeforeRegister(): self
    {
        return new self(TenancyCode::BootBeforeRegister, 'TenancyServiceProvider::boot() ran before register().');
    }
}
