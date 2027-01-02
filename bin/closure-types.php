<?php

declare(strict_types=1);

use Carbon\CarbonPeriod;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\Container as ContainerContract;
use Illuminate\Database\Eloquent\Concerns\HasEvents;
use Illuminate\Database\Eloquent\Concerns\HasRelationships;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Concerns\InteractsWithFlashData;
use Illuminate\Http\Concerns\InteractsWithInput;
use Illuminate\Mail\Mailer;
use Illuminate\Pagination\AbstractCursorPaginator;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\DatabaseRule;

$templates = "\n     * @template ";
$keyed = 'TKey of array-key' . $templates . 'TValue';
$mapped = $templates . 'TMapped';
$query = '\Illuminate\Database\Query\Builder';
$join = '\Illuminate\Database\Query\JoinClause';
$app = '\Illuminate\Foundation\Application, array<array-key, mixed>';
$message = '\Illuminate\Mail\Message';
$container = '\Illuminate\Foundation\Application';
$bindings = [
    'bind' => ['abstract' => $app, 'concrete' => $app],
    'bindIf' => ['abstract' => $app, 'concrete' => $app],
    'singleton' => ['abstract' => $app, 'concrete' => $app],
    'singletonIf' => ['abstract' => $app, 'concrete' => $app],
    'scoped' => ['abstract' => $app, 'concrete' => $app],
    'scopedIf' => ['abstract' => $app, 'concrete' => $app],
]
    + [
        'extend' => ['@template' => 'TAbstract', 'abstract' => '=class-string<TAbstract>|string', 'closure' => '=(\Closure(TAbstract, ' . $container . '): mixed)'],
    ]
    + array_fill_keys(['resolving', 'afterResolving'], [
        '@template' => 'TAbstract',
        'abstract' => '=\Closure|class-string<TAbstract>|string',
        'callback' => '=(\Closure(TAbstract, ' . $container . '): mixed)|null',
    ]);

/**
 * What Laravel passes to closures that it only documents as `\Closure` or `callable`.
 */
return [
    Builder::class => [
        ...array_fill_keys(['where', 'orWhere', 'whereNot', 'orWhereNot', 'having', 'orHaving'], ['column' => $query]),
        ...array_fill_keys(
            ['whereExists', 'orWhereExists', 'whereNotExists', 'orWhereNotExists'],
            ['callback' => $query],
        ),
        ...array_fill_keys(
            ['join', 'joinWhere', 'leftJoin', 'leftJoinWhere', 'rightJoin', 'rightJoinWhere', 'crossJoin'],
            ['first' => $join],
        ),
        ...array_fill_keys(['joinSub', 'leftJoinSub', 'rightJoinSub'], ['query' => $query, 'first' => $join]),
        ...array_fill_keys(['selectSub', 'fromSub', 'union', 'unionAll'], ['query' => $query]),
    ],
    BelongsToMany::class => array_fill_keys(['saveMany', 'saveManyQuietly'], ['@template' => 'TContainer of iterable<mixed, TRelatedModel>', 'models' => '=TContainer']),
    CarbonPeriod::class => ['getIterator' => ['@return' => '\Iterator<int, \Carbon\CarbonInterface>']],
    InteractsWithInput::class => [
        'cookie' => ['@return' => '($key is null ? array<string, string|null> : string|null)'],
        'server' => [
            '@return' => '($key is null ? array<string, float|int|list<string>|string> : ($key is \'argv\' ? list<string>|TDefault : float|int|string|TDefault))',
        ],
        'header' => ['@return' => '($key is null ? array<string, list<string|null>> : string|null)'],
    ],
    InteractsWithFlashData::class => [
        'old' => ['@return' => '($key is null ? array<array-key, mixed> : array|string|null)'],
    ],
    ModelNotFoundException::class => [
        'setModel' => ['model' => '=class-string<\Illuminate\Database\Eloquent\Model>'],
    ],
    HasRelationships::class => ['resolveRelationUsing' => ['callback' => 'static']],
    HasEvents::class => array_fill_keys(
        [
            'registerModelEvent',
            'retrieved',
            'saving',
            'saved',
            'updating',
            'updated',
            'creating',
            'created',
            'replicating',
            'deleting',
            'deleted',
        ],
        ['callback' => 'static'],
    ),
    Arr::class => [
        'map' => ['@template' => $keyed . $mapped, 'array' => '=array<TKey, TValue>', 'callback' => '=(callable(TValue, TKey): TMapped)', '@return' => '($array is list<mixed> ? list<TMapped> : array<TKey, TMapped>)'],
        'mapWithKeys' => ['@template' => $keyed . $templates . 'TMapWithKeysKey of array-key' . $templates . 'TMapWithKeysValue', 'array' => '=array<TKey, TValue>', 'callback' => '=(callable(TValue, TKey): array<TMapWithKeysKey, TMapWithKeysValue>)', '@return' => 'array<TMapWithKeysKey, TMapWithKeysValue>'],
        'mapSpread' => ['@template' => 'TKey of array-key' . $mapped, 'array' => '=array<TKey, array<array-key, mixed>>', 'callback' => '=(callable(mixed...): TMapped)', '@return' => 'array<TKey, TMapped>'],
        'keyBy' => ['@template' => 'TValue', 'array' => '=iterable<mixed, TValue>', 'keyBy' => '=(callable(TValue, array-key): mixed)|array<array-key, mixed>|string'],
        'pluck' => ['@template' => 'TValue', 'array' => '=iterable<mixed, TValue>', 'value' => '=(\Closure(TValue): mixed)|array<array-key, mixed>|string|int|null', 'key' => '=(\Closure(TValue): mixed)|array<array-key, mixed>|string|null'],
        ...array_fill_keys(['where', 'reject'], ['@template' => $keyed, 'array' => '=array<TKey, TValue>', 'callback' => '=(callable(TValue, TKey): bool)', '@return' => 'array<TKey, TValue>']),
        'sort' => ['@template' => $keyed, 'array' => '=array<TKey, TValue>', '@return' => 'array<TKey, TValue>'],
        'sortDesc' => ['@template' => $keyed, 'array' => '=array<TKey, TValue>', '@return' => 'array<TKey, TValue>'],
        'shuffle' => ['@template' => 'TValue', 'array' => '=array<array-key, TValue>', '@return' => 'list<TValue>'],
        'take' => ['@template' => $keyed, 'array' => '=array<TKey, TValue>', '@return' => 'array<TKey, TValue>'],
    ],
    // Mago does not read `@phpstan-this-out` from a patch, and the items are only known to change by it.
    AbstractPaginator::class => ['through' => ['@return' => 'static<TKey, TMapValue>']],
    AbstractCursorPaginator::class => ['through' => ['@return' => 'static<TKey, TMapValue>']],
    Container::class => $bindings,
    ContainerContract::class => $bindings,
    ServiceProvider::class => [
        'callAfterResolving' => [
            '@template' => 'TAbstract',
            'name' => '=class-string<TAbstract>|string',
            'callback' => '=(callable(TAbstract, ' . $container . '): mixed)',
        ],
    ],
    DatabaseRule::class => ['where' => ['column' => $query], 'using' => ['callback' => $query]],
    Mailer::class => ['send' => ['callback' => $message]],
];
