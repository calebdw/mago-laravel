<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Parser;

use function preg_match;

/**
 * Finds the closures in the source of an array, like the one passed to `with()`.
 */
final class ClosureKeyReader
{
    public function __construct(
        private readonly Parser $parser,
    ) {}

    /** @return array<string, mixed> True for a closure, and an array like this one for an array with closures. */
    public function read(string $source): array
    {
        if (preg_match('/^(?:\[|array\b).*\b(?:fn|function)\b/is', $source) !== 1) {
            return [];
        }

        $statement = $this->parser->parse('<?php ' . $source . ';', new Collecting())[0] ?? null;

        return (
            $statement instanceof Expression && $statement->expr instanceof Array_
                ? $this->readArray($statement->expr)
                : []
        );
    }

    /** @return array<string, mixed> */
    private function readArray(Array_ $array): array
    {
        $closures = [];
        foreach ($array->items as $item) {
            if (!$item->key instanceof String_) {
                continue;
            }

            $value = match (true) {
                $item->value instanceof Closure, $item->value instanceof ArrowFunction => true,
                $item->value instanceof Array_ => $this->readArray($item->value),
                default => [],
            };
            if ($value !== []) {
                $closures[$item->key->value] = $value;
            }
        }

        return $closures;
    }
}
