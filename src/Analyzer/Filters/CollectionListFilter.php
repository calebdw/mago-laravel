<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;
use Mago\Sdk\Reporting\AnnotationKind;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Parser;

use function count;
use function in_array;
use function preg_match;
use function preg_replace;
use function strtolower;
use function substr;

/**
 * Knows that `$posts->values()->all()` is a list, as the type of a collection cannot tell.
 */
final class CollectionListFilter implements IssueFilterHook
{
    private const string PATTERN = '/expected `(?:non-empty-)?list<(.+)>`, but (?:found|got|received) `array<(?:non-negative-)?int, (.+)>`/';

    private const array MAKES_LIST = ['collapse', 'flatmap', 'flatten', 'get', 'keys', 'pluck', 'shuffle', 'values'];

    private const array KEEPS_LIST = ['concat', 'each', 'map', 'mapinto', 'prepend', 'push', 'tap', 'transform'];

    public function __construct(
        private readonly Parser $parser,
    ) {}

    public function getCodes(): array
    {
        return ['invalid-argument', 'invalid-property-assignment-value', 'invalid-return-statement'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        $matches = [];
        if (
            preg_match(self::PATTERN, $context->issue->message, $matches) !== 1
            || $matches[1] !== $matches[2] && $matches[1] !== 'object'
        ) {
            return IssueFilterDecision::Keep;
        }

        foreach ($context->issue->annotations as $annotation) {
            if ($annotation->kind !== AnnotationKind::Primary) {
                continue;
            }

            $span = $annotation->span;
            $code = substr($context->contents, $span->start, length: $span->end - $span->start);
            $expression = $this->parse($code);
            if ($expression !== null && $this->isList($expression)) {
                return IssueFilterDecision::Remove;
            }
        }

        return IssueFilterDecision::Keep;
    }

    private function parse(string $code): ?Expr
    {
        $code = (string) preg_replace('/^return\b/', replacement: '', subject: $code);
        $statement = $this->parser->parse('<?php ' . $code . ';', new Collecting())[0] ?? null;

        return $statement instanceof Expression ? $statement->expr : null;
    }

    private function isList(Expr $expression): bool
    {
        if (!in_array($this->getMethod($expression), ['all', 'toarray'], strict: true)) {
            return false;
        }

        while ($expression instanceof MethodCall) {
            $expression = $expression->var;
            $method = $this->getMethod($expression);
            if (in_array($method, self::MAKES_LIST, strict: true)) {
                // The second argument of `pluck()` is what the keys are read from.
                return $method !== 'pluck' || $expression instanceof CallLike && count($expression->getRawArgs()) === 1;
            }

            if (!in_array($method, self::KEEPS_LIST, strict: true)) {
                return false;
            }
        }

        return false;
    }

    private function getMethod(Expr $expression): ?string
    {
        return ($expression instanceof MethodCall || $expression instanceof StaticCall)
        && $expression->name instanceof Identifier
            ? strtolower($expression->name->name)
            : null;
    }
}
