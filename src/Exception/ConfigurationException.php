<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\Exception\ErrorCode;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
use KaririCode\Tenancy\Enum\ResolutionStrategy;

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
 * ```php
 * use KaririCode\Tenancy\Configuration\TenancyConfiguration;
 * use KaririCode\Tenancy\Exception\ConfigurationException;
 * use KaririCode\Tenancy\Exception\TenancyCode;
 *
 * try {
 *     TenancyConfiguration::fromConfig(['stategy' => 'rls_parameter']);
 * } catch (ConfigurationException $refused) {
 *     assert($refused->errorCode === TenancyCode::InvalidOption);
 *     assert($refused->option === 'stategy');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-007; ADR-008.
 *
 * @api
 */
final class ConfigurationException extends ConfigurationBase implements TenancyException
{
    /** The option a setup rule refuses. */
    public private(set) ?string $option = null;

    /** The container entry a binding rule refuses. */
    public private(set) ?string $serviceId = null;

    /** The type the provider needs for that entry. */
    public private(set) ?string $expectedType = null;

    /** The debug type the container returned, when it returned something. */
    public private(set) ?string $givenType = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-013).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    /** @param list<string> $known the options the configuration accepts */
    public static function optionUnknown(string $option, array $known): self
    {
        $unknown = new self(TenancyCode::InvalidOption, 'The tenancy option ' . self::quote($option) . ' is not a tenancy option; the options are ' . implode(', ', $known) . '.');
        $unknown->option = $option;

        return $unknown;
    }

    public static function strategyUnknown(): self
    {
        $unknown = new self(TenancyCode::InvalidOption, 'The tenancy option "strategy" must be one of ' . implode(', ', array_column(DatabaseIsolationStrategy::cases(), 'value')) . '.');
        $unknown->option = 'strategy';

        return $unknown;
    }

    public static function resolversNotAList(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "resolvers" must be a list of resolver names: ' . implode(', ', array_column(ResolutionStrategy::cases(), 'value')) . '.');
        $invalid->option = 'resolvers';

        return $invalid;
    }

    public static function optionNotAString(string $option): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option ' . self::quote($option) . ' must be a string.');
        $invalid->option = $option;

        return $invalid;
    }

    public static function optionNotAnInteger(string $option): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option ' . self::quote($option) . ' must be an integer.');
        $invalid->option = $option;

        return $invalid;
    }

    public static function hooksNotAListOfIds(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "hooks" must be a list of container ids.');
        $invalid->option = 'hooks';

        return $invalid;
    }

    public static function headerNameEmpty(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "header" must not be empty.');
        $invalid->option = 'header';

        return $invalid;
    }

    public static function jwtClaimEmpty(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "jwt_claim" must not be empty.');
        $invalid->option = 'jwt_claim';

        return $invalid;
    }

    public static function subdomainBasePartsBelowOne(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "subdomain_base_parts" must be 1 or more.');
        $invalid->option = 'subdomain_base_parts';

        return $invalid;
    }

    public static function pathSegmentBelowOne(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "path_segment" must be 1 or more.');
        $invalid->option = 'path_segment';

        return $invalid;
    }

    public static function pathSegmentBelowTwo(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "path_segment" must be 2 or more when a path prefix is required.');
        $invalid->option = 'path_segment';

        return $invalid;
    }

    public static function pathPrefixEmpty(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "path_prefix" must not be empty; null disables the prefix check.');
        $invalid->option = 'path_prefix';

        return $invalid;
    }

    public static function resolverChainEmpty(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "resolvers" must name at least one resolver.');
        $invalid->option = 'resolvers';

        return $invalid;
    }

    public static function rlsParameterMalformed(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "rls_parameter" must be two SQL identifiers joined by a dot, such as app.tenant_id.');
        $invalid->option = 'rls_parameter';

        return $invalid;
    }

    public static function cacheSeparatorInvalid(): self
    {
        $invalid = new self(TenancyCode::InvalidOption, 'The tenancy option "cache separator" must be one or more of A-Z, a-z, 0-9, _, . and -.');
        $invalid->option = 'cache separator';

        return $invalid;
    }

    public static function bindingMissing(string $id, string $expectedType): self
    {
        $missing = new self(TenancyCode::InvalidBinding, 'The container entry ' . self::quote($id) . " must be {$expectedType}; it is not bound.");
        $missing->serviceId = $id;
        $missing->expectedType = $expectedType;

        return $missing;
    }

    public static function bindingOfAnotherType(string $id, string $expectedType, string $givenType): self
    {
        $other = new self(TenancyCode::InvalidBinding, 'The container entry ' . self::quote($id) . " must be {$expectedType}; it is {$givenType}.");
        $other->serviceId = $id;
        $other->expectedType = $expectedType;
        $other->givenType = $givenType;

        return $other;
    }

    public static function bootBeforeRegister(): self
    {
        return new self(TenancyCode::BootBeforeRegister, 'TenancyServiceProvider::boot() ran before register().');
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, such as headerNameEmpty(), which does not take a text (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function invalidOption(string $option, string $constraint): self
    {
        return new self(TenancyCode::InvalidOption, 'The tenancy option ' . self::quote($option) . " {$constraint}.");
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use bindingMissing() or bindingOfAnotherType() (Specification 4.8.1 §8.4; ADR-013).
     */
    public static function invalidBinding(string $id, string $expected, string $actual): self
    {
        return new self(TenancyCode::InvalidBinding, 'The container entry ' . self::quote($id) . " must be {$expected}; it is {$actual}.");
    }
}
