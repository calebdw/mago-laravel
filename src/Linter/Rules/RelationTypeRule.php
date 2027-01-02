<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter\Rules;

use CalebDW\MagoLaravel\Linter\RuleDefinitions;
use CalebDW\MagoLaravel\Support\ClassSyntaxHelper;
use CalebDW\MagoLaravel\Support\DocBlockHelper;
use CalebDW\MagoLaravel\Support\ImportHelper;
use CalebDW\MagoLaravel\Support\SyntaxHelper;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function count;
use function implode;
use function in_array;
use function ltrim;
use function preg_match;
use function strtolower;

/**
 * Adds `@return HasMany<Post, $this>` to a relation that only says it is a `HasMany`.
 */
final class RelationTypeRule implements Rule
{
    private const string RELATIONS = 'Illuminate\\Database\\Eloquent\\Relations\\';

    /** The relation each method creates, and how many models it is about. */
    private const array METHODS = [
        'belongsto' => ['BelongsTo', 1],
        'belongstomany' => ['BelongsToMany', 1],
        'hasmany' => ['HasMany', 1],
        'hasmanythrough' => ['HasManyThrough', 2],
        'hasone' => ['HasOne', 1],
        'hasonethrough' => ['HasOneThrough', 2],
        'morphedbymany' => ['MorphToMany', 1],
        'morphmany' => ['MorphMany', 1],
        'morphone' => ['MorphOne', 1],
        'morphto' => ['MorphTo', 0],
        'morphtomany' => ['MorphToMany', 1],
    ];

    /** These go on with another relation or another pivot, or are about something else altogether. */
    private const string OTHER_RESULT = '/^(?:as$|one$|get|find|first|sole|make|create|new)/';

    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'relation-type',
            'Say which models a relation is about',
            'Add the models to the return type of a relation, like `HasMany<Post, $this>`.',
            NodeKind::Program,
        );
    }

    public function lint(LintContext $context): void
    {
        $source = $context->file;
        $pattern = '/\$this\s*->\s*(?:belongsTo|has(?:One|Many)|morph)/i';
        foreach (SyntaxHelper::search($source, $pattern, NodeKind::Method) as $method) {
            $hint = ClassSyntaxHelper::getReturnHint($method, $source);
            $name = ClassSyntaxHelper::getName($method, $source);
            $class = $hint === null ? null : $source->getResolvedName($hint)?->name;
            $arguments = $class === null
                ? null
                : $this->getArguments($method, ltrim($class, characters: '\\'), $source);
            if ($hint === null || $name === null || $arguments === null || DocBlockHelper::hasOther($method, $source)) {
                continue;
            }

            $text = DocBlockHelper::setReturn(
                DocBlockHelper::getText($method, $source),
                $source->getText($hint),
                $arguments,
                DocBlockHelper::getIndent($method, $source),
            );
            if ($text === null) {
                continue;
            }

            $context->report(Issue::new('This does not say which models the relation is about.', $name->span)->withHelp(
                "Add `@return {$source->getText($hint)}<{$arguments}>`.",
            )->withEdit(DocBlockHelper::createEdit($method, $text, $source)));
        }
    }

    private function getArguments(Node $method, string $class, SourceFile $source): ?string
    {
        $value = ClassSyntaxHelper::getOnlyReturn($method, $source);
        $call = $value === null ? null : CallExpression::fromExpression($source, $value);
        $pivot = [];
        while ($call?->receiver !== null && $source->getText($call->receiver) !== '$this') {
            $name = strtolower((string) $call->getName($source));
            if (preg_match(self::OTHER_RESULT, $name) === 1) {
                return null;
            }

            $pivot = $name === 'using' ? [$this->getClass($call, 0, $source)] : $pivot;
            $call = CallExpression::fromExpression($source, $call->receiver);
        }

        $arguments = $call?->receiver === null
            ? [null]
            : [...$this->getModels($call, $class, $source), '$this', ...$pivot];

        return in_array(null, $arguments, strict: true) ? null : implode(', ', $arguments);
    }

    /** @return list<string|null> With null for what cannot be told. */
    private function getModels(CallExpression $call, string $class, SourceFile $source): array
    {
        [$relation, $count] = self::METHODS[strtolower((string) $call->getName($source))] ?? ['', 0];
        if ($class !== self::RELATIONS . $relation) {
            return [null];
        }

        $models = $count === 0 ? [ImportHelper::getReference(Model::class, $source)] : [];
        for ($index = 0; $index < $count; $index++) {
            $models[] = $this->getClass($call, $index, $source);
        }

        return $models;
    }

    /** A class name means the same in a docblock as it does in the code. */
    private function getClass(CallExpression $call, int $index, SourceFile $source): ?string
    {
        $argument = $call->arguments[$index] ?? null;
        $matches = [];
        if (
            $argument === null
            || $argument->name !== null
            || $argument->unpacked
            || preg_match('/^([\w\\\\]+)::class$/Di', $source->getText($argument->value), $matches) !== 1
        ) {
            return null;
        }

        $class = $matches[1] ?? '';
        $isTrait = count($source->getNodes(NodeKind::Trait)) > 0;

        return match (strtolower($class)) {
            'static', 'parent' => null,
            'self' => $isTrait ? null : $class,
            default => $class,
        };
    }
}
