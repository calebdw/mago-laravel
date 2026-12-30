<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Schema\ModelSchema;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function array_key_exists;
use function array_keys;
use function implode;
use function is_a;
use function preg_match;
use function preg_quote;
use function strtolower;
use function strtr;

/**
 * Checks the columns in calls like `whereEmail()` and `whereNameOrEmail()`.
 */
final class DynamicWhereHelper
{
    /** @var array<string, string|null> */
    private array $patterns = [];

    public function __construct(
        private readonly ModelHelper $models,
        private readonly ModelSchema $schema,
    ) {}

    /** @param string $method In lowercase, as Mago reports every method name. */
    public function isDynamicWhere(
        NamedObjectType $receiver,
        NamedObjectType $model,
        string $method,
        Codebase $codebase,
    ): bool {
        if (preg_match('/^where./', $method) !== 1) {
            return false;
        }

        // These join another table, and its columns work just as well.
        foreach ([BelongsToMany::class, HasOneOrManyThrough::class] as $relation) {
            if (is_a($receiver->name, $relation, allow_string: true)) {
                return true;
            }
        }

        $pattern = $this->getPattern($model->name, $codebase);

        return $pattern === null || preg_match($pattern, $method) === 1;
    }

    /**
     * Without capitals there is no telling where a column ends, as in
     * `whereorderid`, so this looks for the columns the table has.
     *
     * @return string|null Null when the columns are not known.
     */
    private function getPattern(string $class, Codebase $codebase): ?string
    {
        return array_key_exists($class, $this->patterns)
            ? $this->patterns[$class]
            : ($this->patterns[$class] = $this->createPattern($class, $codebase));
    }

    private function createPattern(string $class, Codebase $codebase): ?string
    {
        $model = $this->models->getModelInstance($class);
        if ($model === null || !$this->schema->hasModelTable($model)) {
            return null;
        }

        $names = [
            $model->getKeyName(),
            ...array_keys($this->schema->getModelTable($model)->columns),
            ...array_keys($codebase->getClass($class)->magicProperties ?? []),
        ];
        $columns = [];
        foreach ($names as $name) {
            $columns[] = preg_quote(strtolower(strtr((string) $name, ['_' => '', '$' => ''])), delimiter: '/');
        }

        $columns = implode('|', $columns);

        return "/^where(?:{$columns})(?:(?:and|or)(?:{$columns}))*$/";
    }
}
