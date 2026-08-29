<?php

declare(strict_types=1);

namespace Switon\Di;

/**
 * Inspect service definitions and instances, replace bindings or remove them.
 *
 * Guidance: Use this only when code needs definition mutation, inspection, or explicit container-side overrides.
 *
 * Interface conventions cover plain IDs. Named slots require registration.
 *
 * Road-signs:
 * - property injection: {@see \Switon\Core\Attribute\Autowired}
 * - binding overrides: set() / replace() / remove()
 * - definition inspection: getDefinition() / getDefinitions()
 * - resolved singletons: getInstances()
 * - named service registration: FactoryInterface
 *
 * @see \Switon\Core\ContainerInterface
 * @see \Switon\Di\Container
 * @see \Switon\Di\FactoryInterface
 */
interface ContainerInterface extends \Switon\Core\ContainerInterface
{
    /**
     * Remove one definition and its cached instance. Removing a factory type leaves named slots registered.
     */
    public function remove(string $id): static;

    /**
     * Remove this ID and its cached instance before registering the replacement.
     *
     * Passing the conventional interface-to-class mapping restores automatic lookup.
     * Existing consumers and previously resolved aliases retain their own references.
     * A rejected replacement does not restore the previous definition.
     */
    public function replace(string $id, mixed $definition): static;

    /**
     * Check for a cached instance, definition or conventional class candidate.
     * A positive result does not validate constructor arguments, bindings or dependency resolution.
     */
    public function has(string $id): bool;

    /**
     * Read the stored definition without constructing a service.
     *
     * Returns `null` when the ID has no explicit definition, including conventional
     * bindings that `get()` can still resolve.
     */
    public function getDefinition(string $id): mixed;

    /**
     * @return array<string, mixed> All registered definitions keyed by service ID.
     */
    public function getDefinitions(): array;

    /**
     * @return array<string, mixed> All resolved singleton instances keyed by service ID.
     */
    public function getInstances(): array;
}
