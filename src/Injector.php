<?php

declare(strict_types=1);

namespace Switon\Di;

use Psr\EventDispatcher\EventDispatcherInterface;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use Switon\Core\Attribute\Autowired;
use Switon\Core\Attributes;
use Switon\Core\ClassName;
use Switon\Core\ContainerInterface;
use Switon\Core\InjectorInterface;
use Switon\Core\Lazy;
use Switon\Di\Event\FactoryObjectInjected;
use Switon\Di\Exception\InterfaceAutowiringException;
use Switon\Di\Exception\MissingConfigurationException;
use Switon\Di\Exception\MissingTypeDeclarationException;
use Switon\Di\Exception\NotFoundException;
use Switon\Di\Exception\ServiceInjectionException;
use Traversable;

use function array_key_exists;
use function count;
use function interface_exists;
use function is_array;
use function is_string;
use function iterator_to_array;
use function str_contains;
use function str_ends_with;
use function str_starts_with;

/**
 * Fills typed `#[Autowired]` properties before the container calls the constructor.
 *
 * Guidance: Use a required interface for automatic lookup, a nullable interface for explicit
 * opt-in, or a union with `Lazy` for deferred lookup.
 *
 * Road-signs:
 * - Property-name overrides take precedence over type-keyed overrides.
 * - Without either, nullable objects receive `null` even if a matching service exists.
 * - Required lookup tries `Type#property` before `Type`.
 * - Explicit missing IDs fail instead of falling back.
 * - `instances: true` resolves array entries after merging defaults.
 *
 * @see \Switon\Core\InjectorInterface
 * @see \Switon\Core\Attribute\Autowired
 * @see \Switon\Di\Container
 * @see \Switon\Di\Injector::resolveDependency()
 * @see \Switon\Di\Event\FactoryObjectInjected
 */
class Injector implements InjectorInterface
{
    protected ContainerInterface $container;

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
    }

    /**
     * {@inheritDoc}
     */
    public function inject(object $object, array $parameters = [], ?ReflectionClass $rClass = null): void
    {
        $rClass ??= new ReflectionClass($object);

        $properties = $rClass->getProperties(
            ReflectionProperty::IS_PUBLIC | ReflectionProperty::IS_PROTECTED | ReflectionProperty::IS_PRIVATE
        );

        foreach ($properties as $property) {
            // Only process properties with #[Autowired] attribute
            $autowiredAttribute = Attributes::first($property, Autowired::class);
            if ($autowiredAttribute === null) {
                continue;
            }

            $rType = $property->getType();
            if ($rType === null) {
                MissingTypeDeclarationException::raise('{class}::${property} marked with #[Autowired] must have a type declaration', ['class' => $object::class, 'property' => $property->getName()]);
            }

            $first = $rType instanceof ReflectionUnionType ? $rType->getTypes()[0] : $rType;
            $type = $this->requireNamedType($first, $property, $object);
            if (!$type->isBuiltin()) {
                $this->injectAutowiredObject($property, $object, $parameters);
            } elseif ($type->getName() !== 'array') {
                $this->injectAutowiredScalar($property, $object, $parameters);
            } elseif ($autowiredAttribute->isInstances()) {
                $this->injectInstances($property, $object, $parameters);
            } else {
                $this->injectAutowiredArray($property, $object, $parameters);
            }
        }
    }

    /** A union member can itself be an intersection, such as (A&B)|C. */
    private function requireNamedType(ReflectionType $type, ReflectionProperty $property, object $object): ReflectionNamedType
    {
        if (!$type instanceof ReflectionNamedType) {
            ServiceInjectionException::raise(
                '{class}::${property} uses intersection type {type} which is not supported for autowiring, use a single type instead',
                ['class' => $object::class, 'property' => $property->getName(), 'type' => (string)$type]
            );
        }

        return $type;
    }

    /** Return the string form of a reflection type. */
    protected function getTypeName(ReflectionType $rType): string
    {
        return $rType instanceof ReflectionNamedType ? $rType->getName() : (string)$rType;
    }

    /** Dispatch DI event when dispatcher is available. */
    protected function dispatchEvent(object $event): void
    {
        // Match Container's lifecycle boundary: do not create the dispatcher solely to emit an event.
        if ($this->container instanceof Container) {
            $dispatcher = $this->container->getInstances()[EventDispatcherInterface::class] ?? null;
            if ($dispatcher instanceof EventDispatcherInterface) {
                $dispatcher->dispatch($event);
            }
            return;
        }

        if (!$this->container->has(EventDispatcherInterface::class)) {
            return;
        }

        // A custom container binding may return an object that does not implement the ID's contract.
        /** @var mixed $dispatcher */
        $dispatcher = $this->container->get(EventDispatcherInterface::class);
        if ($dispatcher instanceof EventDispatcherInterface) {
            $dispatcher->dispatch($event);
        }
    }


    /**
     * {@inheritDoc}
     *
     * An explicit ID bypasses fallback. A leading `#` makes it relative to the requested type.
     * With no ID, try the named slot before the plain type.
     */
    public function resolveDependency(string $type, string $name, ?string $value): object
    {
        if ($value !== null) {
            if (str_contains($value, '#')) {
                $this->dispatchEvent(new FactoryObjectInjected($this, $type, $name, str_starts_with($value, '#') ? "$type$value" : $value));
            }
            $value = $this->container->get(str_starts_with($value, '#') ? "$type$value" : $value);
        } else {
            $alias = "$type#$name";
            if ($this->container->has($alias)) {
                $this->dispatchEvent(new FactoryObjectInjected($this, $type, $name, $alias));
                $value = $this->container->get($alias);
            } else {
                $value = $this->container->get($type);
            }
        }

        return $value;
    }

    /**
     * Inject non-builtin <code>#[Autowired]</code> object properties.
     *
     * Supports explicit IDs, <code>Type#property</code> aliases, union selection, and <code>Lazy|Type</code>.
     *
     * @param array<string, mixed> $parameters
     */
    protected function injectAutowiredObject(ReflectionProperty $property, object $object, array $parameters): void
    {
        $name = $property->getName();

        $rType = $property->getType();
        if ($rType === null) {
            MissingTypeDeclarationException::raise('{class}::${property} marked with #[Autowired] must have a type declaration', ['class' => $object::class, 'property' => $name]);
        }

        $this->guardInterfaceFirstAutowired($rType, $object, $name);

        $hasParameter = isset($parameters[$name]);
        $value = $hasParameter ? $parameters[$name] : null;

        // Also check by type name (allows passing [ContainerInterface::class => $instance] or [ContainerInterface::class => '#cache'])
        // Supports both object instances and string references (like '#cache')
        // Only check type name if property name didn't provide a value
        if (!$hasParameter) {
            if ($rType instanceof ReflectionUnionType) {
                // For union types, try to find a matching type in parameters
                foreach ($rType->getTypes() as $member) {
                    $type = $this->requireNamedType($member, $property, $object);
                    $typeName = $type->getName();
                    if ($typeName !== Lazy::class && !$type->isBuiltin()) {
                        if (isset($parameters[$typeName])) {
                            $value = $parameters[$typeName];
                            $hasParameter = true;
                            break;
                        }
                    }
                }
            } else {
                $type = $this->getTypeName($rType);
                if (isset($parameters[$type])) {
                    $value = $parameters[$type];
                    $hasParameter = true;
                }
            }
        }

        if (!$hasParameter && $rType->allowsNull()) {
            $property->setValue($object, null);
            return;
        }

        // Inline array: make() it. Has 'class' → use it; no 'class' → use property type (container resolves interface).
        if (is_array($value)) {
            $className = $value['class'] ?? $this->getTypeName($rType);
            unset($value['class']);
            $value = $this->container->make($className, $value);
        }

        if ($value === null || is_string($value)) {
            if ($rType instanceof ReflectionUnionType) {
                $types = $rType->getTypes();

                $hasLazy = false;
                $interfaceTypes = [];
                $nonFlagTypes = [];

                foreach ($types as $member) {
                    $type = $this->requireNamedType($member, $property, $object);
                    $typeName = $type->getName();

                    if ($typeName === Lazy::class) {
                        $hasLazy = true;
                        continue;
                    }

                    if ($type->isBuiltin()) {
                        continue;
                    }

                    $nonFlagTypes[] = $typeName;

                    if (str_ends_with($typeName, 'Interface') && interface_exists($typeName)) {
                        $interfaceTypes[] = $typeName;
                    }
                }
                if (count($interfaceTypes) > 1) {
                    ServiceInjectionException::raise(
                        '{class}::${property} union type contains multiple interfaces ({interfaces}), use a single interface or bind the property explicitly in config',
                        ['class' => $object::class, 'property' => $name, 'interfaces' => implode(', ', $interfaceTypes)]
                    );
                } elseif (count($interfaceTypes) === 1 || count($nonFlagTypes) === 1) {
                    $type = count($interfaceTypes) === 1 ? $interfaceTypes[0] : $nonFlagTypes[0];
                    if ($hasLazy) {
                        // If Lazy is declared, always use lazy proxy
                        // This respects user's intent to defer resolution
                        $value = new LazyPropertyProxy($this->container, $property, $object, $type, $value);
                    } else {
                        $value = $this->getAutowiredObjectOrThrow($type, $object::class, $name, $value);
                    }
                } else {
                    $allTypes = !empty($nonFlagTypes) ? implode(', ', $nonFlagTypes) : 'none';
                    ServiceInjectionException::raise(
                        '{class}::${property} union type has {count} ambiguous types ({types}), use single type or Lazy|Type pattern',
                        ['class' => $object::class, 'property' => $name, 'count' => count($nonFlagTypes), 'types' => $allTypes]
                    );
                }
            } else {
                $type = $this->getTypeName($rType);
                $value = $this->getAutowiredObjectOrThrow($type, $object::class, $name, $value);
            }
        }

        $property->setValue($object, $value);
    }

    protected function guardInterfaceFirstAutowired(ReflectionType $rType, object $object, string $propertyName): void
    {
        if ($rType instanceof ReflectionUnionType) {
            return;
        }

        $typeName = $this->getTypeName($rType);
        if ($typeName === Lazy::class || ClassName::isInterface($typeName)) {
            return;
        }

        $interfaceName = $typeName . 'Interface';
        if (!interface_exists($interfaceName)) {
            return;
        }

        InterfaceAutowiringException::raise(
            'Inject interface {interface} instead of concrete class {class} at {owner}::${property} (Dependency Inversion Principle)',
            ['interface' => $interfaceName, 'class' => $typeName, 'owner' => $object::class, 'property' => $propertyName]
        );
    }

    /**
     * Resolve one object dependency or raise a user-facing injection error.
     */
    protected function getAutowiredObjectOrThrow(string $type, string $class, string $property, ?string $value): object
    {
        try {
            return $this->resolveDependency($type, $property, $value);
        } catch (NotFoundException) {
            // Build simple error message showing what was tried
            $specificId = "$type#$property";
            $tried = $value === null
                ? "$specificId, $type"
                : (str_starts_with($value, '#') ? "$type$value" : $value);

            $hint = str_ends_with($type, 'Interface')
                ? 'Check spelling or register implementation in config'
                : 'Check namespace, spelling, or register in config. Read the container binding before adding a fallback.';

            ServiceInjectionException::raise(
                '{class}::${property} cannot resolve service of type {type}: not registered in container (tried: {tried}). Hint: {hint}',
                [
                    'class' => $class,
                    'property' => $property,
                    'type' => $type,
                    'tried' => $tried,
                    'hint' => $hint,
                ]
            );
        }
    }

    /** Apply null/default fallback when an autowired value is missing. */
    protected function injectAutowiredNoValue(ReflectionProperty $property, object $object): void
    {
        $rType = $property->getType();

        // If property type allows null, set it to null (optional dependency)
        // This handles nullable types gracefully without requiring explicit configuration
        if ($rType !== null && $rType->allowsNull()) {
            $property->setValue($object, null);
        } else {
            // Non-nullable type without value - this is an error
            // User must provide value via parameters or default value
            MissingConfigurationException::raise('{class}::${property} is not nullable and has no default value, provide value in config', ['class' => $property->class, 'property' => $property->getName()]);
        }
    }

    /**
     * Inject scalar autowired values from parameters or defaults.
     *
     * @param array<string, mixed> $parameters
     */
    protected function injectAutowiredScalar(ReflectionProperty $property, object $object, array $parameters): void
    {
        $name = $property->getName();

        // 1. Parameters take priority (allows runtime configuration override)
        // This enables injecting scalar values (strings, ints, etc.) from config at object creation
        if (array_key_exists($name, $parameters)) {
            $value = $parameters[$name];
            $property->setValue($object, $value);
            return;
        }

        // 2. If has default value, use it (no injection needed)
        // Default values are already set by PHP, so we just leave them as-is
        if ($property->hasDefaultValue()) {
            return;
        }

        // 3. No value found, handle based on type nullability
        // Nullable types get null, non-nullable types throw exception
        if ($property->hasType()) {
            $this->injectAutowiredNoValue($property, $object);
        }
    }

    /**
     * Merge array config with the property default; null removes keys.
     *
     * @return array<int|string, mixed>
     */
    protected function mergeArrayWithDefault(mixed $configValue, ReflectionProperty $property): array
    {
        // 1. Handle Traversable (full override, no merging)
        // When user provides Traversable, they want full control - no merging with default
        if ($configValue instanceof Traversable) {
            return $this->handleTraversableValue($configValue);
        }

        // 2. Handle array with default value
        if (is_array($configValue) && $property->hasDefaultValue()) {
            $defaultValue = $property->getDefaultValue();

            // Only merge if default value is not empty (empty defaults are overridden directly)
            if (!empty($defaultValue)) {
                return $this->mergeWithDefault($configValue, $defaultValue);
            }
        }

        // 3. Handle array without default or non-array
        // No default value means config is used directly (after filtering nulls)
        return $this->filterNullValues(is_array($configValue) ? $configValue : []);
    }

    /**
     * Convert Traversable config to plain array.
     *
     * @param Traversable<int|string, mixed> $value
     *
     * @return array<int|string, mixed>
     */
    protected function handleTraversableValue(Traversable $value): array
    {
        return iterator_to_array($value);
    }

    /**
     * Remove default keys explicitly nulled by config.
     *
     * @param array<int|string, mixed> $default
     * @param array<int|string, mixed> $config
     *
     * @return array<int|string, mixed>
     */
    protected function removeNullKeysFromDefault(array $default, array $config): array
    {
        foreach ($default as $key => $defaultVal) {
            if (array_key_exists($key, $config) && $config[$key] === null) {
                unset($default[$key], $config[$key]);
            }
        }

        return $default;
    }

    /**
     * Merge config over default and filter null markers from the result.
     *
     * @param array<int|string, mixed> $config
     * @param array<int|string, mixed> $default
     *
     * @return array<int|string, mixed>
     */
    protected function mergeWithDefault(array $config, array $default): array
    {
        // Remove keys from default when config has null (null removes keys)
        $default = $this->removeNullKeysFromDefault($default, $config);

        // If default becomes empty after removing keys, return filtered config
        // This preserves the structure of config when all defaults are removed
        if (empty($default)) {
            return $this->filterNullValues($config);
        }

        // Merge: default first, then config (config overrides default)
        $result = [...$default, ...$config];

        // Remove null values (null only used to remove keys, not to keep in final result)
        return $this->filterNullValues($result);
    }

    /**
     * Drop null values from a merged array result.
     *
     * @param array<int|string, mixed> $array
     *
     * @return array<int|string, mixed>
     */
    protected function filterNullValues(array $array): array
    {
        return array_filter($array, static fn ($value) => $value !== null, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Inject plain array autowired values with default merge semantics.
     *
     * @param array<string, mixed> $parameters
     */
    protected function injectAutowiredArray(ReflectionProperty $property, object $object, array $parameters): void
    {
        $name = $property->getName();

        // 1. Parameters take priority (allows runtime configuration override)
        // This enables dependency injection with custom values at object creation time
        if (array_key_exists($name, $parameters)) {
            $value = $this->mergeArrayWithDefault($parameters[$name], $property);

            $property->setValue($object, $value);
            return;
        }

        // 2. If has default value, use it (no injection needed)
        // Default values are already set by PHP, so we just leave them as-is
        if ($property->hasDefaultValue()) {
            return;
        }

        // 3. No value found, handle based on type nullability
        // Nullable types get null, non-nullable types throw exception
        if ($property->hasType()) {
            $this->injectAutowiredNoValue($property, $object);
        }
    }

    /**
     * Inject <code>#[Autowired(instances: true)]</code> arrays.
     *
     * Each entry must be a service ID string or an inline definition with <code>class</code>.
     *
     * @param array<string, mixed> $parameters
     */
    protected function injectInstances(ReflectionProperty $property, object $object, array $parameters): void
    {
        $name = $property->getName();

        // Get array from parameters or default value
        // Instances mode requires array of service IDs that will be converted to objects
        if (array_key_exists($name, $parameters)) {
            $paramValue = $parameters[$name];

            // Validate that parameter is array or Traversable
            // Traversable is allowed because it can be converted to array
            if (!is_array($paramValue) && !($paramValue instanceof Traversable)) {
                MissingConfigurationException::raise(
                    '{class}::${property} with #[Autowired(instances: true)] requires array config, got {type}',
                    ['class' => $property->class, 'property' => $name, 'type' => get_debug_type($paramValue)]
                );
            }

            // Merge with default if default exists (allows partial overrides)
            $array = $this->mergeArrayWithDefault($paramValue, $property);
        } elseif ($property->hasDefaultValue()) {
            // Use default value if no parameter provided
            $array = $property->getDefaultValue();
        } else {
            // No value and no default - this is required for instances mode
            MissingConfigurationException::raise(
                '{class}::${property} with #[Autowired(instances: true)] requires config or default value',
                ['class' => $property->class, 'property' => $name]
            );
        }

        // Double-check after merging (merge might return non-array in edge cases)
        if (!is_array($array)) {
            MissingConfigurationException::raise(
                '{class}::${property} with #[Autowired(instances: true)] requires array, got {type} after merge',
                ['class' => $property->class, 'property' => $name, 'type' => get_debug_type($array)]
            );
        }

        $instances = [];
        foreach ($array as $key => $entry) {
            if (is_string($entry)) {
                $id = $entry;
            } elseif (is_array($entry)) {
                $id = $entry['class'] ?? MissingConfigurationException::raise(
                    '{class}::${property}["{key}"]: inline definition requires "class" key',
                    ['class' => $property->class, 'property' => $name, 'key' => $key]
                );
            } else {
                MissingConfigurationException::raise(
                    '{class}::${property}["{key}"]: expected string (service ID) or array with "class" key, got {type}',
                    ['class' => $property->class, 'property' => $name, 'key' => $key, 'type' => get_debug_type($entry)]
                );
            }

            try {
                $instances[$key] = is_string($entry)
                    ? $this->container->get($id)
                    : $this->container->make($id, $entry);
            } catch (NotFoundException) {
                ServiceInjectionException::raise(
                    '{class}::${property}["{key}"]: service "{service}" not found in container',
                    ['class' => $property->class, 'property' => $name, 'service' => $id, 'key' => $key]
                );
            }
        }

        $property->setValue($object, $instances);
    }
}
