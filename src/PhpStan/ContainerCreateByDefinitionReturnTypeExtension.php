<?php

declare(strict_types=1);

namespace Switon\Di\PhpStan;

use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use Switon\Di\Container;

/**
 * Infers createByDefinition() return type from definition shape (object, class array key, or class string).
 */
class ContainerCreateByDefinitionReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    public function getClass(): string
    {
        return Container::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'createByDefinition';
    }

    public function getTypeFromMethodCall(MethodReflection $methodReflection, MethodCall $methodCall, Scope $scope): ?Type
    {
        $args = $methodCall->getArgs();
        if (!isset($args[0])) {
            return null;
        }

        $definition = $scope->getType($args[0]->value);
        if ($definition->isArray()->yes()) {
            $key = new ConstantStringType('class');
            if (!$definition->hasOffsetValueType($key)->yes()) {
                return null;
            }
            $definition = $definition->getOffsetValueType($key);
        }

        if ($definition->isClassString()->yes()) {
            $definition = $definition->getClassStringObjectType();
        }

        // Invokable definitions produce a service instead of returning the factory itself.
        if (!$definition->isObject()->yes()) {
            return null;
        }
        $candidates = $definition instanceof UnionType ? $definition->getTypes() : [$definition];
        foreach ($candidates as $candidate) {
            if ($candidate->hasMethod('__invoke')->yes()) {
                return null;
            }
        }

        return $definition;
    }
}
