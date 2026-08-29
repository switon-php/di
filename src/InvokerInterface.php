<?php

declare(strict_types=1);

namespace Switon\Di;

/**
 * Invokes callables with resolved parameters.
 *
 * Use when framework code needs a callable execution contract without interceptor semantics.
 * For fixed parameters, position wins over name, then a declared default wins over a type key.
 * Variadics take a named list, a type-keyed list, or the remaining positional arguments.
 * Object parameters can resolve a named slot using the parameter name.
 *
 * @see \Switon\Invoking\InvokerInterface Method guards and interceptors (switon/invoker)
 * @see \Switon\Di\Container
 * @see \Switon\Di\Injector::resolveDependency()
 */
interface InvokerInterface
{
    /**
     * Invoke a callable, including invokable objects, with resolved parameters.
     *
     * @param callable $callable Public static methods accept both [Type::class, 'method'] and Type::class . '::method'.
     * @param array<int|string, mixed> $parameters Positional, named, type-keyed, or variadic overrides
     *
     * @return mixed The callable's result. PHPStan infers its type from the callable signature.
     */
    public function invoke(callable $callable, array $parameters = []): mixed;
}
