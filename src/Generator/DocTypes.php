<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Generator;

use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;

use function array_diff_key;
use function array_values;

/**
 * The types of a method, each taken from the first doc block that has it.
 */
final class DocTypes
{
    /** @var array<string, string> */
    public readonly array $parameters;

    /** @var array<string, string> */
    public readonly array $templates;

    public readonly ?string $return;

    /** @param list<PhpDocNode> $docs */
    public function __construct(array $docs)
    {
        $parameters = [];
        $templates = [];
        $return = null;
        foreach ($docs as $doc) {
            $own = $this->getParameters($doc);
            $ownReturn = $this->getReturn($doc);

            // A template is of no use when none of the types that need it are.
            $isUsed = array_diff_key($own, $parameters) !== [] || $return === null && $ownReturn !== null;
            foreach ($isUsed ? $doc->getTemplateTagValues() : [] as $template) {
                $templates[$template->name] ??= '@template ' . $template->__toString();
            }

            $parameters += $own;
            $return ??= $ownReturn;
        }

        $this->parameters = $parameters;
        $this->templates = $templates;
        $this->return = $return;
    }

    /** @return array<string, string> */
    private function getParameters(PhpDocNode $doc): array
    {
        $parameters = [];
        foreach (['@phpstan-param', '@param'] as $tag) {
            foreach ($doc->getParamTagValues($tag) as $parameter) {
                $parameters[$parameter->parameterName] ??= (string) $parameter->type;
            }
        }

        return $parameters;
    }

    private function getReturn(PhpDocNode $doc): ?string
    {
        foreach (['@phpstan-return', '@return'] as $tag) {
            $values = array_values($doc->getReturnTagValues($tag));
            if ($values !== []) {
                return (string) $values[0]->type;
            }
        }

        return null;
    }
}
