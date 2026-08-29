<?php

declare(strict_types=1);

namespace Switon\Di\Tests\PhpStan;

use Switon\Core\ClockInterface;
use Switon\Di\Invoker;
use Switon\Di\InvokerInterface;

use function PHPStan\Testing\assertType;

class Target
{
    public function __invoke(ClockInterface $clock): float
    {
        return $clock->microtime();
    }

    public function label(int $id): string
    {
        return "item-$id";
    }
}

final class StaticTarget
{
    public static function now(ClockInterface $clock): float
    {
        return $clock->microtime();
    }
}

function checkInvokerTypes(InvokerInterface $invoker, Invoker $concrete, Target $target, callable $unknown): void
{
    assertType('string', $invoker->invoke([$target, 'label'], ['id' => 1]));
    assertType('float', $invoker->invoke($target));
    assertType('string', $concrete->invoke(parameters: [1], callable: [$target, 'label']));
    assertType(ClockInterface::class, $invoker->invoke(static fn (ClockInterface $clock): ClockInterface => $clock));
    assertType('mixed', $invoker->invoke($unknown));
    assertType('float', $invoker->invoke(StaticTarget::class . '::now'));
    assertType('float', $invoker->invoke([StaticTarget::class, 'now']));
}
