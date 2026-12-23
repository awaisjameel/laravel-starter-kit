<?php

declare(strict_types=1);

namespace Tests\Support\PHPStan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Property;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ParametersAcceptor;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPUnit\Framework\TestCase;

/**
 * Names must say which Eloquent model a value holds: `$user` or `$adminUser`, never `$admin` or `$model`.
 *
 * @implements Rule<Node>
 */
final readonly class ModelNamingRule implements Rule
{
    public function __construct(private ReflectionProvider $reflectionProvider) {}

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        return match (true) {
            $node instanceof Assign => $this->assignmentErrors($node->var, $scope->getType($node->expr), $scope),
            $node instanceof Foreach_ => $this->assignmentErrors($node->valueVar, $scope->getType($node->expr)->getIterableValueType(), $scope),
            $node instanceof Property => $this->propertyErrors($node, $scope),
            $node instanceof Closure, $node instanceof ArrowFunction => $this->closureErrors($node, $scope),
            $node instanceof Function_ => $this->functionErrors($node, $scope),
            $node instanceof ClassMethod => $this->methodErrors($node, $scope),
            default => [],
        };
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function assignmentErrors(Expr $expr, Type $type, Scope $scope): array
    {
        if ($expr instanceof Variable && is_string($expr->name)) {
            return $this->valueErrors('variable', $expr->name, $type, $expr);
        }

        if ($expr instanceof PropertyFetch && $expr->name instanceof Identifier) {
            return $this->isTestFixture($expr->name->toString(), $scope->getType($expr->var))
                ? $this->valueErrors('fixture', $expr->name->toString(), $type, $expr)
                : [];
        }

        $errors = [];

        if ($expr instanceof List_) {
            foreach (array_values($expr->items) as $index => $item) {
                if ($item !== null) {
                    $offsetType = $item->key instanceof Expr ? $scope->getType($item->key) : new ConstantIntegerType($index);
                    $errors = [...$errors, ...$this->assignmentErrors($item->value, $type->getOffsetValueType($offsetType), $scope)];
                }
            }
        }

        return $errors;
    }

    /**
     * Pest fixtures are undeclared properties of the test case. A declared property is checked where it is declared.
     */
    private function isTestFixture(string $name, Type $type): bool
    {
        if (! new ObjectType(TestCase::class)->isSuperTypeOf($type)->yes()) {
            return false;
        }

        return array_all($type->getObjectClassReflections(), fn (ClassReflection $classReflection): bool => ! $classReflection->hasNativeProperty($name));
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function propertyErrors(Property $property, Scope $scope): array
    {
        $errors = [];

        foreach ($property->props as $propertyItem) {
            $name = $propertyItem->name->toString();
            $type = $scope->getClassReflection()?->getNativeProperty($name)->getReadableType();

            if ($type instanceof Type) {
                $errors = [...$errors, ...$this->valueErrors('property', $name, $type, $propertyItem)];
            }
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function closureErrors(Closure|ArrowFunction $closure, Scope $scope): array
    {
        $errors = [];

        foreach ($scope->getType($closure)->getCallableParametersAcceptors($scope) as $parametersAcceptor) {
            $errors = [...$errors, ...$this->parameterErrors($closure, $parametersAcceptor)];
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function functionErrors(Function_ $function, Scope $scope): array
    {
        $parametersAcceptor = $this->reflectionProvider
            ->getFunction($function->namespacedName ?? new Name($function->name->toString()), $scope)
            ->getOnlyVariant();

        return [
            ...$this->parameterErrors($function, $parametersAcceptor),
            ...$this->helperErrors($function->name, $parametersAcceptor),
        ];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function methodErrors(ClassMethod $classMethod, Scope $scope): array
    {
        $classReflection = $scope->getClassReflection();

        if (! $classReflection instanceof ClassReflection) {
            return [];
        }

        $name = $classMethod->name->toString();
        $inheritedParameterNames = [];
        $isInherited = false;

        // An override keeps its parent's parameter names, because named arguments rely on them.
        foreach ([...$classReflection->getParents(), ...$classReflection->getInterfaces()] as $ancestorReflection) {
            if ($ancestorReflection->hasNativeMethod($name)) {
                $isInherited = true;

                foreach ($ancestorReflection->getNativeMethod($name)->getVariants() as $variant) {
                    foreach ($variant->getParameters() as $parameter) {
                        $inheritedParameterNames[] = $parameter->getName();
                    }
                }
            }
        }

        $parametersAcceptor = $classReflection->getNativeMethod($name)->getOnlyVariant();
        $errors = $this->parameterErrors($classMethod, $parametersAcceptor, $inheritedParameterNames);

        // Public methods are named after what they do, such as `create()` or `fromModel()`.
        return $isInherited || $classMethod->isPublic()
            ? $errors
            : [...$errors, ...$this->helperErrors($classMethod->name, $parametersAcceptor)];
    }

    /**
     * @param  list<string>  $inheritedNames
     * @return list<IdentifierRuleError>
     */
    private function parameterErrors(FunctionLike $functionLike, ParametersAcceptor $parametersAcceptor, array $inheritedNames = []): array
    {
        $errors = [];

        foreach ($parametersAcceptor->getParameters() as $index => $parameterReflection) {
            if (! in_array($parameterReflection->getName(), $inheritedNames, true)) {
                $errors = [...$errors, ...$this->valueErrors(
                    'parameter',
                    $parameterReflection->getName(),
                    $this->parameterType($parameterReflection),
                    $functionLike->getParams()[$index] ?? $functionLike,
                )];
            }
        }

        return $errors;
    }

    private function parameterType(ParameterReflection $parameterReflection): Type
    {
        return $parameterReflection->isVariadic()
            ? new ArrayType(new IntegerType(), $parameterReflection->getType())
            : $parameterReflection->getType();
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function helperErrors(Identifier $identifier, ParametersAcceptor $parametersAcceptor): array
    {
        $name = $identifier->toString();
        $modelNames = [$this->heldModelName($parametersAcceptor->getReturnType())];

        if (preg_match('/Model(?![a-z])/', ucfirst($name)) === 1) {
            foreach ($parametersAcceptor->getParameters() as $parameterReflection) {
                $modelNames[] = $this->heldModelName($this->parameterType($parameterReflection));
            }
        }

        foreach ($modelNames as $modelName) {
            if ($modelName !== null && ! Str::contains(ucfirst($name), [$modelName, Str::singular($modelName)])) {
                return [$this->error(sprintf('Name helper %s() after the model it handles: include "%s" in its name.', $name, $modelName), 'helper', $identifier)];
            }
        }

        return [];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function valueErrors(string $kind, string $name, Type $type, Node $node): array
    {
        $modelName = $this->heldModelName($type);

        if ($modelName === null) {
            return [];
        }

        // Keyed groups may name their key, such as `$usersByRole`.
        $suffix = $this->isModelList($type) ? '(?:By[A-Z]\w*)?' : '';

        if (preg_match(sprintf('/^(?:\w*%1$s|(?i:%1$s))%2$s$/', $modelName, $suffix), $name) === 1) {
            return [];
        }

        return [$this->error(sprintf('Name %s $%s after the model it holds: $%s, or a qualified name ending in "%s".', $kind, $name, Str::camel($modelName), $modelName), $kind, $node)];
    }

    /**
     * The model name that a value of this type must carry, plural for a list or collection of models.
     */
    private function heldModelName(Type $type): ?string
    {
        if (! $this->isModelList($type)) {
            return $this->modelName($type);
        }

        $modelName = $this->modelName(TypeCombinator::removeFalsey($type)->getIterableValueType());

        return $modelName === null ? null : Str::pluralStudly($modelName);
    }

    private function isModelList(Type $type): bool
    {
        $type = TypeCombinator::removeFalsey($type);

        return $type->isArray()->yes() || new ObjectType(Enumerable::class)->isSuperTypeOf($type)->yes();
    }

    private function modelName(Type $type): ?string
    {
        $type = TypeCombinator::removeFalsey($type);
        $classNames = $type->getObjectClassNames();

        // A union of models has no single type to be named after.
        return count($classNames) === 1 && new ObjectType(Model::class)->isSuperTypeOf($type)->yes()
            ? class_basename($classNames[0])
            : null;
    }

    private function error(string $message, string $kind, Node $node): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)
            ->identifier('modelNaming.'.$kind)
            ->line($node->getStartLine())
            ->build();
    }
}
