<?php

declare(strict_types=1);

namespace Switon\Di\Tests\PhpStan;

use Switon\Di\Container;
use Switon\Di\NamedLookupInterface;
use Closure;
use DateTime;
use DateTimeImmutable;

use function PHPStan\Testing\assertType;

final class LocalService
{
}

function checkMake(Container $container, string $id, bool $mutable): void
{
    assertType(LocalService::class, $container->make(LocalService::class));
    assertType('DateTime|DateTimeImmutable', $container->make($mutable ? DateTime::class : DateTimeImmutable::class));
    assertType('mixed', $container->make('alias'));
    assertType('mixed', $container->make($id));
}

/** @param NamedLookupInterface<object> $lookup */
function checkNamedLookup(NamedLookupInterface $lookup, bool $mutable): void
{
    assertType(LocalService::class, $lookup->by(LocalService::class, 'archive'));
    assertType('DateTime|DateTimeImmutable', $lookup->by($mutable ? DateTime::class : DateTimeImmutable::class, 'archive'));
}

final class DefinitionTypes extends Container
{
    public function checkDefinitions(bool $mutable): void
    {
        assertType('class-string', $this->resolveClassName('alias'));
        assertType(LocalService::class, $this->createByDefinition(LocalService::class));
        $definition = $mutable ? ['class' => DateTime::class] : ['class' => DateTimeImmutable::class];
        assertType('DateTime|DateTimeImmutable', $this->createByDefinition($definition));
        assertType('object', $this->createByDefinition('alias'));
        assertType('object', $this->createByDefinition($mutable ? LocalService::class : Closure::class));
        assertType('object', $this->createByDefinition(static fn () => new LocalService()));
    }
}
