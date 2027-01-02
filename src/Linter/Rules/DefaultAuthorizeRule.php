<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter\Rules;

use CalebDW\MagoLaravel\Linter\RuleDefinitions;
use CalebDW\MagoLaravel\Support\ClassSyntaxHelper;
use Illuminate\Foundation\Http\FormRequest;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use Mago\Sdk\Syntax\Trivia;

use function preg_match;
use function preg_replace;

/**
 * Removes an `authorize()` that only returns true, as a form request without one is open to anyone too.
 */
final class DefaultAuthorizeRule implements Rule
{
    public function getDefinition(): RuleDefinition
    {
        return RuleDefinitions::create(
            'default-authorize',
            'Remove authorize() that returns true',
            'Leave out the `authorize()` of a form request when all it does is return true.',
            NodeKind::Class_,
        );
    }

    public function lint(LintContext $context): void
    {
        $source = $context->file;
        $class = $context->node;
        // A trait or an interface may have an `authorize()` too, and a subclass is free to call this one.
        if (
            ClassSyntaxHelper::getParent($class, $source) !== FormRequest::class
            || ClassSyntaxHelper::getChild($class, NodeKind::Implements, $source) !== null
            || ClassSyntaxHelper::getMembers($class, NodeKind::TraitUse, $source) !== []
        ) {
            return;
        }

        $method = ClassSyntaxHelper::getMethod($class, 'authorize', $source);
        if (
            $method === null
            || preg_match(
                '/^public\s+function\s+authorize\s*\(\s*\)\s*(?::\s*\w+\s*)?\{\s*return\s+true\s*;\s*\}$/Di',
                $source->getText($method),
            ) !== 1
            || preg_match('/(?:->|::)\s*authorize\s*\(/i', $source->getText($class)) === 1
        ) {
            return;
        }

        $comment = ClassSyntaxHelper::getDocBlock($method, $source);
        if ($comment !== null && !$this->isDefaultComment($comment, $source)) {
            return;
        }

        $context->report(Issue::new(
            'This is what happens without an `authorize()` as well.',
            $this->getName($method, $source)->span,
        )->withHelp('You can leave it out.')->withEdit(TextEdit::delete(ClassSyntaxHelper::getBlock(
            new Span($comment->span->start ?? $method->span->start, $method->span->end),
            $source,
        ))->withSafety(Safety::PotentiallyUnsafe)));
    }

    private function getName(Node $method, SourceFile $source): Node
    {
        return ClassSyntaxHelper::getChild($method, NodeKind::LocalIdentifier, $source) ?? $method;
    }

    /** Whether it is what `make:request` puts there. */
    private function isDefaultComment(Trivia $comment, SourceFile $source): bool
    {
        $text = (string) preg_replace('/[\s*\/.]+/', replacement: ' ', subject: $source->getText($comment->span));

        return (
            preg_match(
                '/^ (?:Determine (?:if|whether) the user is authorized to make this request )?(?:@return bool )?$/Di',
                $text,
            ) === 1
        );
    }
}
