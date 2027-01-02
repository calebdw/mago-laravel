<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Rule;
use CalebDW\MagoLaravel\Support\ClassSyntaxHelper;
use CalebDW\MagoLaravel\Support\DocBlockHelper;
use CalebDW\MagoLaravel\Support\FactoryHelper;
use CalebDW\MagoLaravel\Support\ImportHelper;
use CalebDW\MagoLaravel\Support\SyntaxHelper;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Mago\Sdk\Analyzer\ClassLikeAnalysisHook;
use Mago\Sdk\Analyzer\ClassLikeTarget;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function ltrim;
use function preg_match;
use function sprintf;
use function str_contains;

/**
 * Reports a `use HasFactory;` without its `@use HasFactory<UserFactory>`.
 */
final class ReportMissingFactoryTypes implements ClassLikeAnalysisHook
{
    public function __construct(
        private readonly FactoryHelper $factories,
    ) {}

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
        if (!str_contains($context->source->contents, 'HasFactory')) {
            return;
        }

        $source = $context->analysis->getSourceFile();
        $class = SyntaxHelper::findAt($context->node, $source);
        $name = $class === null ? null : ClassSyntaxHelper::getName($class, $source);
        $model = $name === null ? null : $source->getResolvedName($name)?->name;
        if ($class === null || $model === null) {
            return;
        }

        foreach (ClassSyntaxHelper::getMembers($class, NodeKind::TraitUse, $source) as $use) {
            $trait = $this->findTrait($use, $source);
            $text = DocBlockHelper::getText($use, $source);
            if ($trait === null || preg_match('/@(?:phpstan-|psalm-)?use\s+[\w\\\\]*HasFactory\b/', $text) === 1) {
                continue;
            }

            $factory = $this->factories->getFactory($model);
            if ($factory === null) {
                continue;
            }

            $type = sprintf('%s<%s>', $source->getText($trait), ImportHelper::getReference($factory, $source));
            $context->report(
                Level::Error,
                Rule::MissingFactoryType->value,
                Issue::new('This does not say which factory the model has.', $trait->span)->withHelp(sprintf(
                    'Add `@use %s`.',
                    $type,
                ))->withEdit(DocBlockHelper::createEdit(
                    $use,
                    DocBlockHelper::add($text, '@use ' . $type, DocBlockHelper::getIndent($use, $source)),
                    $source,
                )),
            );
        }
    }

    private function findTrait(Node $use, SourceFile $source): ?Node
    {
        foreach ($source->getChildren($use) as $name) {
            if (
                $name->kind === NodeKind::Identifier
                && ltrim($source->getResolvedName($name)->name ?? '', characters: '\\') === HasFactory::class
            ) {
                return $name;
            }
        }

        return null;
    }
}
