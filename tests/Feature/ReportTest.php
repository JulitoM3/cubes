<?php

declare(strict_types=1);

use Julitom3\Cubes\Exceptions\CubesException;
use Julitom3\Cubes\Facades\Cubes;

it('aggregates a value grouped by a related dataset, joining through intermediate tables', function () {
    $rows = Cubes::engine()
        ->rows(['regions.name'])
        ->values(['sum(sales.amount)'])
        ->get();

    expect($rows->all())->toEqual([
        ['regions.name' => null, 'sum(sales.amount)' => 10],
        ['regions.name' => 'North', 'sum(sales.amount)' => 180],
        ['regions.name' => 'South', 'sum(sales.amount)' => 200],
    ]);
});

it('uses the dataset of the first value as the base table', function () {
    $sql = Cubes::engine()
        ->rows(['regions.name'])
        ->values(['sales.amount'])
        ->build()
        ->toSql();

    expect($sql)->toContain('from "sales"')
        ->and($sql)->toContain('left join "stores" on "sales"."store_id" = "stores"."id"')
        ->and($sql)->toContain('left join "regions" on "stores"."region_id" = "regions"."id"');
});

it('joins each table only once when several fields share the path', function () {
    $sql = Cubes::engine()
        ->rows(['regions.name', 'stores.name'])
        ->values(['sales.amount'])
        ->build()
        ->toSql();

    expect(substr_count($sql, 'join "stores"'))->toBe(1)
        ->and(substr_count($sql, 'join "regions"'))->toBe(1);
});

it('walks relations in reverse when the base table is set explicitly', function () {
    $rows = Cubes::engine()
        ->from('regions')
        ->rows(['regions.name'])
        ->values(['count(sales.id)'])
        ->get();

    expect($rows->mapWithKeys(fn (array $row): array => [$row['regions.name'] => $row['count(sales.id)']])->all())
        ->toEqual(['North' => 3, 'South' => 1, 'West' => 0]);
});

it('selects field expressions', function () {
    $rows = Cubes::engine()
        ->rows(['sales.short_year'])
        ->values(['sales.amount'])
        ->get();

    expect($rows->mapWithKeys(fn (array $row): array => [$row['sales.short_year'] => $row['sum(sales.amount)']])->all())
        ->toEqual([24 => 140, 25 => 250]);
});

it('uses the first allowed aggregation by default and accepts names in any case', function () {
    $definition = Cubes::engine()
        ->values(['sales.amount', 'AVG(sales.amount)', 'sales.id'])
        ->reportDefinition();

    expect($definition->toArray()['values'])->toBe(['sum(sales.amount)', 'avg(sales.amount)', 'count(sales.id)']);
});

it('accepts the keys the catalog exposes', function () {
    [$regions, , $sales] = Cubes::catalog();

    $definition = Cubes::engine()
        ->rows([$regions['fields'][0]['key']])
        ->values([$sales['fields'][0]['key'], $sales['fields'][0]['values'][1]])
        ->reportDefinition();

    expect($definition->toArray())->toMatchArray([
        'rows' => ['regions.name'],
        'values' => ['sum(sales.amount)', 'avg(sales.amount)'],
    ]);
});

it('keeps every report independent', function () {
    Cubes::engine()->rows(['regions.name'])->values(['sales.amount']);

    expect(Cubes::engine()->reportDefinition()->toArray())
        ->toBe(['from' => null, 'rows' => [], 'columns' => [], 'values' => []]);
});

it('describes the report in the same shape it receives', function () {
    $definition = Cubes::engine()
        ->from('sales')
        ->rows(['regions.name'])
        ->columns(['sales.year'])
        ->values(['Average' => 'avg(sales.amount)'])
        ->reportDefinition()
        ->toArray();

    expect($definition)->toBe([
        'from' => 'sales',
        'rows' => ['regions.name'],
        'columns' => ['sales.year'],
        'values' => ['Average' => 'avg(sales.amount)'],
    ]);
});

it('rejects invalid selections', function (Closure $build, string $message) {
    expect($build)->toThrow(CubesException::class, $message);
})->with([
    'metric as row' => [fn () => Cubes::engine()->rows(['sales.amount']), 'The field [sales.amount] is a metric'],
    'aggregation not allowed' => [fn () => Cubes::engine()->values(['count(sales.amount)']), 'The aggregation [count] is not allowed'],
    'unknown aggregation' => [fn () => Cubes::engine()->values(['median(sales.amount)']), 'The aggregation [median] is not allowed'],
    'unknown dataset' => [fn () => Cubes::engine()->rows(['nope.name']), 'The dataset [nope] is not registered.'],
    'unknown field' => [fn () => Cubes::engine()->rows(['sales.nope']), 'The field [nope] does not exist in the dataset [sales].'],
    'injected field' => [fn () => Cubes::engine()->rows(['sales.year; drop table sales']), 'does not exist in the dataset [sales].'],
    'malformed key' => [fn () => Cubes::engine()->rows(['sales']), 'The field reference [sales] must use'],
    'aggregation of an unknown field' => [fn () => Cubes::engine()->values(['sum(sales.nope)']), 'The field [nope] does not exist in the dataset [sales].'],
    'a palette item instead of its key' => [fn () => Cubes::engine()->rows([['key' => 'regions.name']]), 'must be a key from the catalog'],
    'a value that is not a string' => [fn () => Cubes::engine()->values(['Total' => 10]), 'must be a key from the catalog'],
    'unknown base table' => [fn () => Cubes::engine()->from('nope'), 'The dataset [nope] is not registered.'],
]);

it('fails when the datasets are not connected', function () {
    Cubes::engine()
        ->rows(['products.name'])
        ->values(['sales.amount'])
        ->build();
})->throws(CubesException::class, 'There are no relations that connect the dataset [sales] with [products].');

it('fails when the report is empty', function () {
    Cubes::engine()->build();
})->throws(CubesException::class, 'The report needs at least one row, column, or value.');

it('translates the exception messages', function () {
    app()->setLocale('es');

    Cubes::engine()->rows(['sales.amount']);
})->throws(CubesException::class, 'El campo [sales.amount] es una métrica');
