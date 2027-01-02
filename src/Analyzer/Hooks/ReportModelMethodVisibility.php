<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\ClassLikeAnalysisHook;
use Mago\Sdk\Analyzer\ClassLikeTarget;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Metadata\AttributeMetadata;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\Visibility;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function array_filter;
use function in_array;
use function is_a;
use function ltrim;
use function preg_match;
use function sprintf;
use function strtolower;

/**
 * Reports `public function scopeActive()` and accessors that only Laravel has to call.
 */
final class ReportModelMethodVisibility implements ClassLikeAnalysisHook
{
    public function getTargets(): array
    {
        return [ClassLikeTarget::descendantsOf(Model::class)];
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::SourceText,
            FileAnalysisRequirement::TargetSubtree,
        ];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $source = $context->source;
        $name = $source->getFirstDescendant($context->node, NodeKind::LocalIdentifier);
        $class = $name === null ? null : $source->getResolvedName($name)?->name;
        if ($class === null) {
            return;
        }

        foreach ($source->getChildren($context->node) as $member) {
            $node = $source->getChildren($member)[0] ?? null;
            if ($member->kind !== NodeKind::ClassLikeMember || $node?->kind !== NodeKind::Method) {
                continue;
            }

            $this->check($context, $class, $node);
        }
    }

    private function check(NodeAnalysisContext $context, string $class, Node $node): void
    {
        $name = $this->getName($context->source, $node);
        $method = $name === null ? null : $context->codebase->getMethod($class, $context->source->getText($name));
        if (
            $name === null
            || $method === null
            || $method->static
            || $method->visibility === Visibility::Protected
            || !$this->isScope($method) && !$this->isAccessor($method)
            || $this->isDeclaredElsewhere($class, $method->name, $context->codebase)
        ) {
            return;
        }

        $isPrivate = $method->visibility === Visibility::Private;
        $issue = Issue::new(
            sprintf(
                $isPrivate
                    ? 'Laravel cannot call `%s()`, as it is private.'
                    : 'Only Laravel has to call `%s()`, so it should not be public.',
                $method->originalName,
            ),
            $name->span,
        )->withHelp('Make it `protected`.');
        $edit = $this->createEdit($context->source, $node);

        $context->report(
            Level::Error,
            Rule::ModelMethodVisibility->value,
            $edit === null
                ? $issue
                // Another class may call the method itself.
                : $issue->withEdit($edit->withSafety($isPrivate ? Safety::Safe : Safety::PotentiallyUnsafe)),
        );
    }

    private function getName(SourceFile $source, Node $method): ?Node
    {
        foreach ($source->getChildren($method) as $child) {
            if ($child->kind === NodeKind::LocalIdentifier) {
                return $child;
            }
        }

        return null;
    }

    private function isScope(FunctionLikeMetadata $method): bool
    {
        $scopes = array_filter(
            $method->attributes,
            static fn(AttributeMetadata $attribute): bool => (
                strtolower(ltrim($attribute->name, characters: '\\')) === strtolower(Scope::class)
            ),
        );
        if ($scopes !== []) {
            return true;
        }

        $query = $method->parameters[0] ?? null;

        return (
            $query !== null
            && preg_match('/^scope[A-Z]/', $method->originalName) === 1
            && (
                $query->type === null
                    ? in_array($query->name, ['$query', '$builder'], strict: true)
                    : $this->isInstanceOf($query->type->type, BuilderContract::class)
            )
        );
    }

    private function isAccessor(FunctionLikeMetadata $method): bool
    {
        $required = array_filter(
            $method->parameters,
            static fn(ParameterMetadata $parameter): bool => !$parameter->flags->contains(MetadataFlags::HAS_DEFAULT),
        );

        return $required === [] && $this->isInstanceOf($method->declaredReturnType?->type, Attribute::class);
    }

    /** A parent or interface may want it to be public. */
    private function isDeclaredElsewhere(string $class, string $method, Codebase $codebase): bool
    {
        $model = $codebase->getClassLike($class);
        if ($model === null || $model->hasIncompleteHierarchy()) {
            return true;
        }

        foreach ([...$model->parentClasses, ...$model->parentInterfaces, ...$model->usedTraits] as $ancestor) {
            if ($codebase->getMethod($ancestor, $method) !== null) {
                return true;
            }
        }

        return false;
    }

    /** @param class-string $class */
    private function isInstanceOf(?Type $type, string $class): bool
    {
        $others = array_filter(
            $type->atomicTypes ?? [],
            static fn(AtomicType $atomicType): bool => (
                !$atomicType instanceof NamedObjectType || !is_a($atomicType->name, $class, allow_string: true)
            ),
        );

        return $type !== null && $others === [];
    }

    private function createEdit(SourceFile $source, Node $method): ?TextEdit
    {
        $first = null;
        foreach ($source->getChildren($method) as $child) {
            if (!in_array($child->kind, [NodeKind::Modifier, NodeKind::Keyword], strict: true)) {
                continue;
            }

            if (in_array(strtolower($source->getText($child)), ['public', 'private'], strict: true)) {
                return TextEdit::replace($child->span, 'protected');
            }

            $first ??= $child;
        }

        return $first === null ? null : TextEdit::insert($first->span->start, 'protected ');
    }
}
