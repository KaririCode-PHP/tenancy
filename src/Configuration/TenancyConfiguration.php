<?php

declare(strict_types=1);

namespace KaririCode\Tenancy\Configuration;

use Closure;
use KaririCode\Tenancy\Enum\ResolutionStrategy;
use KaririCode\Tenancy\Exception\ConfigurationException;
use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;

// ── Configuration: TenancyConfiguration ──────────────────────────────
// The tenancy options TenancyServiceProvider builds the services from.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds the options of the package: the isolation strategy and its row-
 * level security parameter, the resolver chain in order with each
 * resolver's settings, and the container ids of the lifecycle hooks.
 * fromConfig() reads the `tenancy` section of the application's
 * configuration and refuses an unknown option or a value of the wrong
 * type: a misspelled `stategy` must not leave the default strategy in
 * place unnoticed (ADR-007). Ranges and formats are checked by the
 * services that use them, when TenancyServiceProvider::boot() builds
 * them, before the first request.
 *
 * Options of fromConfig(), with their defaults:
 *
 *   strategy              'schema_search_path' | 'rls_parameter' | 'query_condition'
 *   rls_parameter         'app.tenant_id'
 *   resolvers             ['jwt_claim', 'header'] (also 'subdomain', 'path_prefix'), in order
 *   header                'X-Tenant-ID'
 *   jwt_claim             'tenant_id'
 *   subdomain_base_parts  2 (3 for *.example.com.br)
 *   path_segment          2 (/tenants/{id})
 *   path_prefix           'tenants' (null disables the check)
 *   hooks                 [] (container ids of TenantLifecycleHook services, in order)
 *
 * Preconditions: fromConfig() throws ConfigurationException (9240) for an
 * unknown option or a value of the wrong type.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Tenancy\Configuration\TenancyConfiguration;
 * use KaririCode\Tenancy\Core\Scope\DatabaseIsolationStrategy;
 * use KaririCode\Tenancy\Enum\ResolutionStrategy;
 *
 * $configuration = TenancyConfiguration::fromConfig([
 *     'strategy' => 'rls_parameter',
 *     'resolvers' => ['subdomain'],
 * ]);
 *
 * assert($configuration->strategy === DatabaseIsolationStrategy::RlsParameter);
 * assert($configuration->resolvers === [ResolutionStrategy::Subdomain]);
 * assert($configuration->header === 'X-Tenant-ID');
 * ```
 *
 * References: ADR-007; SPEC-001 §7.
 *
 * @api
 */
final readonly class TenancyConfiguration
{
    private const array OPTIONS = ['strategy', 'rls_parameter', 'resolvers', 'header', 'jwt_claim', 'subdomain_base_parts', 'path_segment', 'path_prefix', 'hooks'];

    /**
     * @param list<ResolutionStrategy> $resolvers the chain, in order
     * @param list<string>             $hooks     container ids of TenantLifecycleHook services, activated in order
     */
    public function __construct(
        public DatabaseIsolationStrategy $strategy = DatabaseIsolationStrategy::SchemaSearchPath,
        public string $rlsParameter = 'app.tenant_id',
        public array $resolvers = [ResolutionStrategy::JwtClaim, ResolutionStrategy::Header],
        public string $header = 'X-Tenant-ID',
        public string $jwtClaim = 'tenant_id',
        public int $subdomainBaseParts = 2,
        public int $pathSegment = 2,
        public ?string $pathPrefix = 'tenants',
        public array $hooks = [],
    ) {}

    /**
     * @param array<mixed> $section the `tenancy` section; absent options keep their defaults
     *
     * @throws ConfigurationException 9240 for an unknown option or a value of the wrong type
     */
    public static function fromConfig(array $section): self
    {
        foreach (array_keys($section) as $option) {
            if (!in_array(needle: $option, haystack: self::OPTIONS, strict: true)) {
                throw ConfigurationException::optionUnknown((string) $option, self::OPTIONS);
            }
        }

        $defaults = new self();

        return new self(
            strategy: self::read(section: $section, option: 'strategy', default: $defaults->strategy, parse: self::strategy(...)),
            rlsParameter: self::read(section: $section, option: 'rls_parameter', default: $defaults->rlsParameter, parse: self::text(...)),
            resolvers: self::read(section: $section, option: 'resolvers', default: $defaults->resolvers, parse: self::resolvers(...)),
            header: self::read(section: $section, option: 'header', default: $defaults->header, parse: self::text(...)),
            jwtClaim: self::read(section: $section, option: 'jwt_claim', default: $defaults->jwtClaim, parse: self::text(...)),
            subdomainBaseParts: self::read(section: $section, option: 'subdomain_base_parts', default: $defaults->subdomainBaseParts, parse: self::integer(...)),
            pathSegment: self::read(section: $section, option: 'path_segment', default: $defaults->pathSegment, parse: self::integer(...)),
            pathPrefix: self::read(section: $section, option: 'path_prefix', default: $defaults->pathPrefix, parse: self::optionalText(...)),
            hooks: self::read(section: $section, option: 'hooks', default: $defaults->hooks, parse: self::hooks(...)),
        );
    }

    /**
     * @template T
     *
     * @param array<mixed>               $section
     * @param T                          $default
     * @param Closure(mixed, string): T  $parse
     *
     * @return T
     */
    private static function read(array $section, string $option, mixed $default, Closure $parse): mixed
    {
        return array_key_exists($option, $section) ? $parse($section[$option], $option) : $default;
    }

    private static function strategy(mixed $value, string $option): DatabaseIsolationStrategy
    {
        $strategy = is_string($value) ? DatabaseIsolationStrategy::tryFrom($value) : null;

        return $strategy ?? throw ConfigurationException::strategyUnknown();
    }

    /** @return list<ResolutionStrategy> */
    private static function resolvers(mixed $value, string $option): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw ConfigurationException::resolversNotAList();
        }

        return array_map(static fn(mixed $name): ResolutionStrategy => (is_string($name) ? ResolutionStrategy::tryFrom($name) : null) ?? throw ConfigurationException::resolversNotAList(), $value);
    }

    private static function text(mixed $value, string $option): string
    {
        return is_string($value) ? $value : throw ConfigurationException::optionNotAString($option);
    }

    private static function optionalText(mixed $value, string $option): ?string
    {
        return $value === null ? null : self::text($value, $option);
    }

    private static function integer(mixed $value, string $option): int
    {
        return is_int($value) ? $value : throw ConfigurationException::optionNotAnInteger($option);
    }

    /** @return list<string> */
    private static function hooks(mixed $value, string $option): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw ConfigurationException::hooksNotAListOfIds();
        }

        return array_map(static fn(mixed $id): string => is_string($id) && $id !== '' ? $id : throw ConfigurationException::hooksNotAListOfIds(), $value);
    }
}
