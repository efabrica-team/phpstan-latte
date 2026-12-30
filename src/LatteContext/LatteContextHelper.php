<?php

declare(strict_types=1);

namespace Efabrica\PHPStanLatte\LatteContext;

use Efabrica\PHPStanLatte\Template\Variable;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable as VariableExpr;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ThisType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use function in_array;
use function is_array;
use function strpos;

final class LatteContextHelper
{
    /**
     * @return Variable[]
     */
    public static function variablesFromType(Type $type): array
    {
        $type = TypeCombinator::removeNull($type);

        // toArray() returns constant array only for final classes, because child classes can have more properties
        $propertyTypes = [];
        foreach ($type->getObjectClassReflections() as $classReflection) {
            foreach ($classReflection->getNativeReflection()->getProperties() as $property) {
                if (!$property->isPublic() || $property->isStatic()) {
                    continue;
                }
                $propertyTypes[$property->getName()][] = $classReflection->getNativeProperty($property->getName())->getReadableType();
            }
        }

        $variables = [];
        foreach ($propertyTypes as $variableName => $types) {
            $variables[$variableName] = new Variable($variableName, TypeCombinator::union(...$types), !$type->hasProperty($variableName)->yes());
        }

        foreach ($type->toArray()->getConstantArrays() as $constantArrayType) {
            $keyTypes = $constantArrayType->getKeyTypes();
            $valueTypes = $constantArrayType->getValueTypes();
            $optionalKeys = $constantArrayType->getOptionalKeys();
            foreach ($keyTypes as $k => $arrayKeyType) {
                $constantStringTypes = $arrayKeyType->getConstantStrings();
                foreach ($constantStringTypes as $constantStringType) {
                    $variableName = $constantStringType->getValue();
                    if (isset($propertyTypes[$variableName]) || strpos($variableName, "\0") === 0) {
                        continue; // property of object converted to array
                    }
                    $variables[$variableName] = new Variable($variableName, $valueTypes[$k], in_array($k, $optionalKeys, true));
                }
            }
        }
        return $variables;
    }

    /**
     * @return Variable[]
     */
    public static function variablesFromTemplateType(string $class): array
    {
        return self::variablesFromType(new ObjectType($class));
    }

    /**
     * @return Variable[]
     */
    public static function variablesFromExpr(?Expr $expr, Scope $scope): array
    {
        if ($expr === null) {
            return [];
        }

        return LatteContextHelper::variablesFromType($scope->getType($expr));
    }

    /**
     * @param class-string|class-string[] $classes
     */
    public static function isClass(Node $node, Scope $scope, $classes): bool
    {
        if (!is_array($classes)) {
            $classes = [$classes];
        }

        $var = null;
        if ($node instanceof VariableExpr) {
            $var = $node;
        } elseif ($node instanceof MethodCall) {
            $var = $node->var;
        } elseif ($node instanceof PropertyFetch) {
            $var = $node->var;
        }

        if ($var === null) {
            return false;
        }

        $type = $scope->getType($var);
        if ($type instanceof ThisType) {
            $type = $type->getStaticObjectType();
        }

        foreach ($classes as $class) {
            $allowedType = new ObjectType($class);
            if ($type instanceof UnionType) {
                foreach ($type->getTypes() as $unionType) {
                    if ($allowedType->isSuperTypeOf($unionType)->yes()) {
                        return true;
                    }
                }
            }

            if ($allowedType->isSuperTypeOf($type)->yes()) {
                return true;
            }
        }

        return false;
    }
}
