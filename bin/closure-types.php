<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Contracts\Container\Container as ContainerContract;
use Illuminate\Database\Eloquent\Concerns\HasEvents;
use Illuminate\Database\Query\Builder;
use Illuminate\Mail\Mailer;
use Illuminate\Validation\Rules\DatabaseRule;

$query = '\Illuminate\Database\Query\Builder';
$join = '\Illuminate\Database\Query\JoinClause';
$app = '\Illuminate\Foundation\Application, array<array-key, mixed>';
$message = '\Illuminate\Mail\Message';
$bindings = [
    'bind' => ['abstract' => $app, 'concrete' => $app],
    'bindIf' => ['abstract' => $app, 'concrete' => $app],
    'singleton' => ['abstract' => $app, 'concrete' => $app],
    'singletonIf' => ['abstract' => $app, 'concrete' => $app],
    'scoped' => ['abstract' => $app, 'concrete' => $app],
    'scopedIf' => ['abstract' => $app, 'concrete' => $app],
];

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
    Container::class => $bindings,
    ContainerContract::class => $bindings,
    DatabaseRule::class => ['where' => ['column' => $query], 'using' => ['callback' => $query]],
    Mailer::class => ['send' => ['callback' => $message]],
];
