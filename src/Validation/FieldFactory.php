<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Validation;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use CalebDW\MagoLaravel\Support\Application;
use Illuminate\Contracts\Validation\Factory;
use Throwable;

/**
 * Makes a field from every list of rules it can have.
 */
final class FieldFactory
{
    private ?bool $stripsArrays = null;

    public function __construct(
        private readonly Application $application,
        private readonly ValueTypes $values,
    ) {}

    public function create(RuleTokens ...$branches): Field
    {
        $isRequired = true;
        $isNullable = false;
        $isStrippable = false;
        $isExcludable = false;
        $types = [];
        foreach ($branches as $tokens) {
            $isRequired = $isRequired && $tokens->isRequired();
            $isNullable = $isNullable || $tokens->has('nullable');
            $isStrippable = $isStrippable || $tokens->strippable;
            $isExcludable = $isExcludable || $tokens->isExcludable();
            if (!$tokens->has('exclude', 'missing')) {
                $types[] = $this->values->getType($tokens);
            }
        }

        return new Field(
            type: TypeParser::union(...$types),
            required: $isRequired,
            nullable: $isNullable,
            strippable: $isStrippable && $this->stripsArrays(),
            excludable: $isExcludable,
        );
    }

    /** Whether `validated()` leaves out the keys of an array that have no rules. An app can turn that off. */
    private function stripsArrays(): bool
    {
        if ($this->stripsArrays === null) {
            try {
                $validator = $this->application->boot()->make(Factory::class)->make([], []);
                $this->stripsArrays = (bool) ($validator->excludeUnvalidatedArrayKeys ?? true);
            } catch (Throwable) {
                $this->stripsArrays = true;
            }
        }

        return $this->stripsArrays;
    }
}
