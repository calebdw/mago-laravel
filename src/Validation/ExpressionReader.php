<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use PhpParser\ConstExprEvaluationException;
use PhpParser\ConstExprEvaluator;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use ReflectionClass;
use Throwable;

use function class_exists;
use function enum_exists;
use function interface_exists;
use function is_int;
use function is_string;
use function property_exists;

/**
 * Works out expressions that are the same in every request.
 */
final class ExpressionReader
{
    /** Stands for the part of a string that is only known at runtime. */
    public const UNKNOWN = "\x00";

    /**
     * @param class-string $class The class the expression is in.
     *
     * @throws ConstExprEvaluationException When the value is only known at runtime.
     */
    public function read(Expr $expression, string $class): mixed
    {
        $evaluator = new ConstExprEvaluator(fn(Expr $part): mixed => $this->readPart($part, $class));

        try {
            return $evaluator->evaluateSilently($expression);
        } catch (ConstExprEvaluationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new ConstExprEvaluationException($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * Reads what it can of a string that is put together from parts.
     *
     * @param class-string $class
     */
    public function readText(Expr $expression, string $class): ?string
    {
        $parts = match (true) {
            $expression instanceof Concat => [$expression->left, $expression->right],
            $expression instanceof InterpolatedString => $expression->parts,
            default => null,
        };
        if ($parts === null) {
            return null;
        }

        $text = '';
        foreach ($parts as $part) {
            $text .= $part instanceof InterpolatedStringPart ? $part->value : $this->readPartOfText($part, $class);
        }

        return $text;
    }

    /** @param class-string $class */
    private function readPartOfText(Expr $part, string $class): string
    {
        try {
            $value = $this->read($part, $class);
        } catch (ConstExprEvaluationException) {
            return $this->readText($part, $class) ?? self::UNKNOWN;
        }

        return is_string($value) || is_int($value) ? (string) $value : self::UNKNOWN;
    }

    /**
     * @param class-string $class
     *
     * @return class-string|null
     */
    public function getClass(Name $name, string $class): ?string
    {
        $resolved = match ($name->toLowerString()) {
            'self' => $class,
            'static', 'parent' => '',
            default => $name->toString(),
        };

        return class_exists($resolved) || interface_exists($resolved) || enum_exists($resolved) ? $resolved : null;
    }

    /** @param class-string $class */
    private function readPart(Expr $part, string $class): mixed
    {
        if ($part instanceof ClassConstFetch && $part->class instanceof Name && $part->name instanceof Identifier) {
            $owner = $this->getClass($part->class, $class);
            $name = $part->name->toString();
            if ($owner !== null && $name === 'class') {
                return $owner;
            }

            if ($owner !== null && (new ReflectionClass($owner))->hasConstant($name)) {
                return (new ReflectionClass($owner))->getConstant($name);
            }
        }

        if ($part instanceof PropertyFetch && $part->name instanceof Identifier) {
            $case = $this->read($part->var, $class);
            $property = $part->name->toString();
            if ($case instanceof \UnitEnum && property_exists($case, $property)) {
                return $case->{$property};
            }
        }

        throw new ConstExprEvaluationException('Only known at runtime.');
    }
}
