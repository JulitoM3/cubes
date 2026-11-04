---
name: cubes-development
description: >
  Build pivot-table reports with the julitom3/cubes package: define datasets, generate them from the schema, and query rows, columns, and values.
license: MIT
metadata:
  author: JulitoM3
---

# Cubes

Use this skill when a Laravel application needs reports, pivot tables, or a report builder powered by `julitom3/cubes`.

## Workflow

### 1. Install and make models reportable

- After `composer require julitom3/cubes`, run `php artisan cubes:install` to publish the config and translations; add `--force` to overwrite published files.
- Add the `Julitom3\Cubes\Traits\Cubable` trait to every Eloquent model reports can use, and implement `cubeSchema(): CubeSchema`.
- Build the schema by passing typed objects from `Julitom3\Cubes\Datasets\DTOs` as separate arguments, not arrays or column-name strings; the methods are variadic, so PHP rejects any other type:

```php
CubeSchema::make()
    ->dimensions(
        new Dimension('payment_method'),
        new Dimension('year', 'Year', FieldFormat::Year, pivotable: true, expression: 'YEAR(sales.sold_at)'),
    )
    ->metrics(
        new Metric('amount'),
        new Metric('id', 'Sales count', [Aggregation::Count]),
    )
    ->relations(new Relation('store'), new Relation('product', JoinType::Inner));
```

- Only the column is required. The label defaults to the column headline, and a missing format comes from the model casts (dimensions fall back to text, metrics to integer). Metrics allow sum, avg, min, and max unless given other aggregations; dimensions can only be counted.
- `Relation` names a `BelongsTo`, `HasOne`, or `HasMany` method of the model and defaults to a left join; declare each relation once, it is walked in both directions.
- Use `->category()` to name the dataset something other than its table. For SQL views, create a model whose `$table` is the view.
- With `cubes.auto_discover` true, Cubable models in `cubes.discover_paths` are registered automatically; with it false, list them in `cubes.models`. Run `php artisan cubes:list` to check what was registered.
- Do not write dataset classes or generate them: the Cubable model is the only source.
- To save reports, install the store (`php artisan cubes:install --store`, or answer yes to its question). `$engine->storeAs($name, $description)` saves a global `Julitom3\Cubes\ReportEngine\Models\Report` (or the model of `cubes.database.model`); call `->withOwner($user)` before it to store the report for that user. The same owner cannot store the same definition twice, so catch the `CubesException` to tell the user. Find them through the engine too: `Cubes::engine()->reports()` returns a query of the global reports, `reports(owner: $user)` adds the reports of that user, and `Cubes::engine()->report($id, owner: $user)` loads one into the engine (a ModelNotFoundException, so a 404, when the user cannot reach it). Do not query the `Report` model directly, create reports by hand, or pass `user_id` from the request.

### 2. Build reports

```php
use Julitom3\Cubes\Facades\Cubes;

Cubes::engine()
    ->rows(['regions.name'])
    ->columns(['sales.year'])
    ->values(['Total sales' => 'sum(sales.amount)', 'sales.id'])
    ->cubeIt();
```

- Every selected field is just its dot-notation key, `dataset.field`, as `Cubes::catalog()` exposes it. A value key may name its aggregation as `sum(sales.amount)`; without one it uses the first aggregation of the metric. To show another header, use the label as the array key: `['Total sales' => 'sum(sales.amount)']`.
- `flatResult()` returns flat rows, `cubeIt()` returns a `MatrixRenderDto` that serializes to `headers` and `body.rows`, and `toSql()` returns the readable SQL with its bindings, without running it.
- `reportDefinition()->toArray()` returns the selection in the same shape the engine receives; save it to rebuild the report later. The query definition and the query builder are internal: do not call them or add SQL to the builder from application code.
- `ReportEngine` only orchestrates: the graph (`DatasetGraphDefinition`), root (`DatasetTraversalResolver`), paths (`DatasetPathDefinition`), clause factories, `SqlCompiler`, and the matrix tree factory and walkers each own their step.
- For drag-and-drop frontends, send `Cubes::catalog()` as the palette and pass only the keys of the dropped fields back to `rows()`, `columns()`, and `values()`; metrics list their value keys in `values`.

## Anti-patterns

- Do not build report SQL by hand; let Cubes resolve joins from the dataset relations.
- Do not add SQL to the query builder outside the clause compilers; extend the query definition DTOs instead.
- Do not put user input in a field `expression`; expressions are trusted SQL defined in the dataset.
- Do not reuse an engine for different reports; call `Cubes::engine()` for each one.
