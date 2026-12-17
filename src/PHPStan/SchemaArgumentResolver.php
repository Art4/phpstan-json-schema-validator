<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Scalar\MagicConst\Dir;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Constant\ConstantStringType;

/**
 * Finds the schema argument of a call and resolves it to the strings it can have.
 *
 * PHPStan itself does not treat `__DIR__` as a constant, so `__DIR__ . '/user.schema.json'`
 * is resolved here, from the syntax tree.
 *
 * @internal
 */
final readonly class SchemaArgumentResolver
{
    private const SCHEMA_ARGUMENT_POSITION = 1;

    /**
     * The parameter of each SchemaValidator method that takes the schema.
     */
    private const SCHEMA_PARAMETERS = [
        'validateFile' => 'schemaPath',
        'validateJson' => 'schemaJson',
    ];

    /**
     * The name of the schema parameter of a SchemaValidator method, null if the method has none.
     */
    public function parameterOf(string $method): ?string
    {
        return self::SCHEMA_PARAMETERS[$method] ?? null;
    }

    /**
     * @return list<string> all values the argument can have, empty if they are not known
     */
    public function resolve(MethodCall $methodCall, string $parameterName, Scope $scope): array
    {
        $argument = $this->findArgument($methodCall, $parameterName);

        return $argument instanceof Arg ? $this->resolveStrings($argument->value, $scope) : [];
    }

    private function findArgument(MethodCall $methodCall, string $parameterName): ?Arg
    {
        $position = 0;

        foreach ($methodCall->getArgs() as $arg) {
            if ($arg->name !== null) {
                if ($arg->name->toString() === $parameterName) {
                    return $arg;
                }

                continue;
            }

            if ($position === self::SCHEMA_ARGUMENT_POSITION) {
                return $arg;
            }

            ++$position;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function resolveStrings(Expr $expr, Scope $scope): array
    {
        if ($expr instanceof Dir) {
            return [\dirname($scope->getFile())];
        }

        if ($expr instanceof Concat) {
            $strings = [];

            foreach ($this->resolveStrings($expr->left, $scope) as $left) {
                foreach ($this->resolveStrings($expr->right, $scope) as $right) {
                    $strings[] = $left . $right;
                }
            }

            return $strings;
        }

        return \array_map(
            static fn(ConstantStringType $type): string => $type->getValue(),
            $scope->getType($expr)->getConstantStrings(),
        );
    }
}
