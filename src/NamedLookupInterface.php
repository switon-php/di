<?php

declare(strict_types=1);

namespace Switon\Di;

/**
 * Explicit lookup contract for <code>Type#name</code> services.
 *
 * Guidance: Use a bare slot name when runtime data selects a service.
 *
 * A missing slot fails without trying the plain type fallback.
 *
 * Road-signs:
 * - explicit service selection: by()
 * - registered slot names: names()
 * - named definitions / fallback: FactoryInterface
 *
 * @template T of object
 *
 * @see \Switon\Di\NamedLookup
 * @see \Switon\Di\FactoryInterface
 * @see \Switon\Di\Container
 */
interface NamedLookupInterface
{
    /**
     * Pass a bare slot name such as `archive`, without a leading `#`.
     *
     * @template TService of T
     *
     * @param class-string<TService> $type
     *
     * @return TService
     *
     * @throws \Switon\Di\Exception\NotFoundException When the requested slot is absent.
     */
    public function by(string $type, string $name): object;

    /**
     * List suffixes of registered `Type#name` definitions without resolving any services.
     * A registered `#default` contributes `default`. The plain type contributes nothing.
     *
     * @param class-string<T> $type
     *
     * @return list<string>
     */
    public function names(string $type): array;
}
