<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Filters;

use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;

use function array_unique;
use function class_exists;
use function explode;
use function implode;
use function is_a;
use function preg_match;
use function preg_replace;
use function preg_replace_callback;
use function sort;

/**
 * Accepts a collection whose items are only known in more detail than asked for.
 *
 * That is `$user->roles` as a collection of roles, as a pivot is something they
 * have on top, and `collect(['draft', 'sent'])` as a collection of strings.
 */
final class CollectionItemFilter implements IssueFilterHook
{
    private const array PATTERNS = [
        '/expected `(?<wanted>[\w\\\\]+)<(?<general>[^`]+)>`, but (?:found|got|received) `(?<given>[\w\\\\]+)<(?<exact>[^`]+)>`/',
        '/`(?<given>[\w\\\\]+)<(?<exact>[^`]+)>` is less specific than the declared return type `(?<wanted>[\w\\\\]+)<(?<general>[^`]+)>`/',
    ];

    private const array DETAILS = [
        '/&object\{[^{}]*\}/' => '',
        "/string\('[^']*'\)/" => 'string',
        '/(?<![\w\\\\-])(?:(?:truthy|non-empty|lowercase|uppercase|numeric|non-decimal-int|literal)-)+string(?![\w\\\\-])/' => 'string',
        '/(?<![\w\\\\-])(?:int\(-?\d+\)|(?:positive|negative|non-negative|non-positive)-int)(?![\w\\\\-])/' => 'int',
        '/(?<![\w\\\\-])float\(-?[\d.]+\)/' => 'float',
        '/(?<![\w\\\\-])(?:true|false)(?![\w\\\\-])/' => 'bool',
    ];

    public function getCodes(): array
    {
        return [
            'invalid-argument',
            'invalid-property-assignment-value',
            'invalid-return-statement',
            'less-specific-return-statement',
        ];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        foreach (self::PATTERNS as $pattern) {
            $matches = [];
            if (preg_match($pattern, $context->issue->message, $matches) !== 1) {
                continue;
            }

            if (
                class_exists($matches['wanted'])
                && is_a($matches['given'], $matches['wanted'], allow_string: true)
                && $this->generalize($matches['exact']) === $this->generalize($matches['general'])
            ) {
                return IssueFilterDecision::Remove;
            }
        }

        return IssueFilterDecision::Keep;
    }

    private function generalize(string $type): string
    {
        foreach (self::DETAILS as $pattern => $replacement) {
            $type = (string) preg_replace($pattern, $replacement, $type);
        }

        // `'draft'|'sent'` is now `string|string`.
        return (string) preg_replace_callback(
            '/(?<![\w\\\\|>}-])[\w\\\\-]+(?:\|[\w\\\\-]+)+(?![\w\\\\|(<{-])/',
            static function (array $union): string {
                $types = array_unique(explode('|', $union[0]));
                sort($types);

                return implode('|', $types);
            },
            $type,
        );
    }
}
