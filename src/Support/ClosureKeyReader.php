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
use function substr;

/**
 * Finds the closures in the source of an array, like the one passed to `with()`.
 */
final class ClosureKeyReader
{
    public function __construct(
        private readonly Parser $parser,
    ) {}

    /** @return array<string, mixed> The source of a closure, and an array like this one for an array with closures. */
    public function read(string $source): array
    {
        if (preg_match('/^(?:\[|array\b).*\b(?:fn|function)\b/is', $source) !== 1) {
            return [];
        }

        $code = '<?php ' . $source . ';';
        $statement = $this->parser->parse($code, new Collecting())[0] ?? null;

        return (
            $statement instanceof Expression && $statement->expr instanceof Array_
                ? $this->readArray($statement->expr, $code)
                : []
        );
    }

    /** @return array<string, mixed> */
    private function readArray(Array_ $array, string $code): array
    {
        $closures = [];
        foreach ($array->items as $item) {
            if (!$item->key instanceof String_) {
                continue;
            }

            $value = match (true) {
                $item->value instanceof Closure, $item->value instanceof ArrowFunction => substr(
                    $code,
                    $item->value->getStartFilePos(),
                    $item->value->getEndFilePos() - $item->value->getStartFilePos() + 1,
                ),
                $item->value instanceof Array_ => $this->readArray($item->value, $code),
                default => [],
            };
            if ($value !== []) {
                $closures[$item->key->value] = $value;
            }
        }

        return $closures;
    }
}
