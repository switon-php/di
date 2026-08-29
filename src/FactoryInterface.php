<?php

declare(strict_types=1);

namespace Switon\Di;

/**
 * Named-definition contract for one service type.
 *
 * Guidance: Register the factory before looking up named services and reserve the plain type for fallback.
 *
 * The factory expands `Type#name` definitions. The plain type maps to `Type#default`.
 * A missing default fails when the fallback is requested.
 *
 * Road-signs:
 * - named service definitions: Factory
 * - property-based selection: Injector::resolveDependency()
 * - runtime selection by name: NamedLookupInterface
 *
 * @see \Switon\Di\Factory
 * @see \Switon\Di\NamedLookupInterface
 * @see \Switon\Di\Injector::resolveDependency()
 */
interface FactoryInterface
{
    /**
     * Register named definitions for one service type.
     *
     * Guidance: Keep the plain type reserved for fallback lookup.
     */
    public function register(string $type, ContainerInterface $container): void;

    /**
     * @return array<string, mixed> Name => definition mapping (class string, config array, reference, or object).
     */
    public function getDefinitions(): array;

    /**
     * @return list<string> Registered names.
     */
    public function getNames(): array;
}
