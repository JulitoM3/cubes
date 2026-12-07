---
name: report-engine-architecture
description: Understand, extend, debug, and refactor the Laravel ReportEngine that builds dataset-driven SQL queries and pivot-style matrices. Use when changing Cubable models and their definitions, model discovery, field resolution, graph traversal, FROM/JOIN generation, query compilation, matrix trees/rendering, DTOs, factories, or resolvers.
---

# ReportEngine Architecture Skill

## Mission

Act as a senior engineer working inside the existing Laravel ReportEngine. Your job is to extend the implementation without breaking its architectural boundaries or replacing working decisions with a new design.

This skill describes the architecture and decisions established so far from the project's development conversation. It is not a substitute for the repository. **The checked-out source code is the final authority for current class names, signatures, namespaces, and behavior.** Some snippets discussed during development were intermediate versions and may no longer match the repository.

Before changing code:
1. Inspect the relevant classes and their callers.
2. Trace the data from the frontend field selections to the SQL compiler or matrix renderer.
3. Confirm the actual DTO properties and method signatures in the repository.
4. Identify the smallest layer that owns the requested behavior.
5. Explain any mismatch between this skill and the current code before making a broad change.

Do not invent classes, methods, properties, relationships, columns, or business rules.

## Non-negotiable engineering rules

- Preserve the existing architecture unless the user explicitly requests a refactor.
- Do not move graph traversal, join mapping, SQL compilation, matrix traversal, or rendering logic into `ReportEngine` or `QueryDefinition` merely because it is convenient.
- Treat `ReportEngine` as the public fluent facade/orchestrator, not as the place for domain algorithms.
- Treat `QueryDefinition` as an orchestrator of query-definition factories/resolvers. Keep SQL syntax generation in the SQL compiler.
- Keep DTOs focused on carrying data. Add behavior to a DTO only when it is intrinsic to that value object (for example, path inspection helpers).
- Prefer constructor injection and Laravel's container. Do not instantiate dependencies manually when they are already injectable, except where the existing design explicitly does so.
- Follow the project's existing naming, namespace, formatting, and return-type conventions.
- Do not add a dependency or abstraction without demonstrating why the current design needs it.
- Do not perform unrelated cleanup or broad refactors as part of a focused feature.
- Do not silently change public method signatures; search all call sites first.
- Never guess database foreign keys from table names. Read them from the Eloquent relation methods the Cubable model declares, and check the migrations/schema when in doubt.
- Never assume a relationship's `localKey`/`foreignKey` orientation. Confirm the meaning from the edge DTO, dataset relation definition, and generated SQL.
- Do not claim a feature is complete merely because code was written. Run the relevant tests or explain what could not be tested.

## High-level architecture

The engine has two main output paths:

1. **SQL/query path:** frontend field selections -> field resolution -> report definition -> dataset graph/traversal -> FROM/JOIN/SELECT/GROUP BY/ORDER BY definitions -> SQL compiler -> Laravel query builder.
2. **Matrix/render path:** report definition + query definition + query records -> matrix definition -> row/column trees and layout -> header/body walkers -> render DTO -> plain arrays for any frontend.

The package does not depend on Livewire or any UI. The engine receives plain arrays and returns a `MatrixRenderDto` that serializes to plain arrays (`toArray()` or JSON), so Blade, Livewire, Vue, React, or Angular can render it.

Keep these paths conceptually separate. They share the report definition and field metadata, but SQL construction and matrix rendering have different responsibilities.

### How a report is built

`ReportEngine` only orchestrates; every step has its own class and produces a DTO, so each step can be inspected or tested before any SQL runs. This is internal: the README only documents the public API. There are two paths that share the `ReportDefinitionDto`:

```text
rows() / columns() / values()
  └─ FieldsResolver ─► ReportDefinition ─► ReportDefinitionDto
                                              │
       ┌──────────────────────────────────────┴───────────────────────────┐
       ▼ query                                                            ▼ matrix
QueryDefinition                                                    MatrixDefinition ─► MatrixDefinitionDto
  ├─ DatasetGraphDefinition   ─► DatasetGraphDefinitionDto           MatrixTreeFactory ─► MatrixLayoutDto
  ├─ DatasetTraversalResolver ─► DatasetRootDto                        (MatrixWalker: row and column trees)
  ├─ DatasetPathDefinition    ─► DatasetPathDto (BFS)                MatrixRenderFactory
  ├─ From/Join/Select/Value/GroupBy/OrderBy DefinitionFactory          ├─ HeaderWalker ─► RowHeaderWalker + ColumnHeaderWalker
  └─► QueryDefinitionDto ─► SqlCompiler ─► Builder                     └─ BodyWalker
                                                                     ─► MatrixRenderDto
```

1. **Fields.** `FieldsResolver` turns the keys into `DimensionDefinitionDto` and `ValueDefinitionDto`, rejecting keys and aggregations that no dataset exposes. `ReportDefinition` collects them in the `ReportDefinitionDto` that `$engine->reportDefinition()` returns.
2. **Graph.** `DatasetGraphDefinition` builds one node (`DatasetNodeDto`) per table and one edge (`DatasetEdgeDto`) per relation in each direction. On an edge, `localKey` always belongs to the `from` table and `foreignKey` to the `to` table.
3. **Root.** `DatasetTraversalResolver` chooses the base table: the one given to `from()`, else the one of the first value, and without values the selected dataset with the most relations. The other selected tables are the destinations (`DatasetRootDto`).
4. **Paths.** `DatasetPathDefinition` finds the shortest path to each destination with a BFS (`DatasetPathDto`), and `JoinDefinitionFactory` turns each pair of the path into a `JoinDefinitionDto`, joining each table once and never the base table again.
5. **Query.** `QueryDefinition` produces the `QueryDefinitionDto`, the internal contract of the query, with one DTO per clause: `FromDefinitionDto`, `SelectDefinitionDto`, `JoinDefinitionDto`, `GroupByDefinitionDto`, and `OrderByDefinitionDto`. `SqlCompiler` compiles it with one compiler per clause: `FromCompiler`, `JoinCompiler`, `SelectCompiler`, `GroupByCompiler`, and `OrderByCompiler`.
6. **Matrix.** `MatrixTreeFactory` builds a row tree and a column tree (`MatrixNodeDto`) from the records. `HeaderWalker` combines the headers of `RowHeaderWalker` and `ColumnHeaderWalker`, and `BodyWalker` produces one row per row leaf, with one cell per column leaf and value, in header order.

To change the generated SQL, change the DTO of the clause, its factory, and its compiler; do not add SQL to the query builder outside the compilers.

Read [references/architecture-map.md](references/architecture-map.md) for the known class map and data flow.

## Input contract: field selections

Any frontend calls the engine fluently in this general form, usually from a controller or component that receives the fields the user dragged onto rows, columns, and values:

```php
Cubes::engine()
    ->rows($rows)
    ->columns($columns)
    ->values($values)
    ->cubeIt()
    ->toArray();
```

Every selected field is just the dot-notation `key` of a field from the catalog (`Cubes::catalog()`, built by `CatalogFactory` from `FieldPaletteDto`). The user asked for this so the frontend never sends palette objects back. A value key may name its aggregation as `sum(sales.amount)`, the same format as `ValueDefinitionDto::key()`, the `flatResult()` result keys, and the `values` list each metric has in the catalog; without one it uses the default aggregation of the field. A display label is the array key, `label => key`, as the user chose:

```php
->rows(['regions.name'])
->values(['Total sales' => 'sum(sales.amount)', 'sales.id'])
```

`FieldsResolver` rejects anything that is not a string key. `ReportDefinitionDto::toArray()` returns the same shape. Labels must be unique and non-numeric (PHP turns `"2024"` into an int key), and JavaScript orders numeric object keys first, so a frontend should label every value or none. The key is resolved against `DatasetRegistry` (a whitelist): a key no dataset exposes is rejected, and the SQL is built only from the dataset definitions. The label is displayed, never compiled. Do not make the frontend pass SQL table names, join definitions, or aggregation expressions.

This replaced an earlier payload of palette objects with a random `uuid`, whose keys were inconsistent with `getField()` (`category`/`column`) and whose uuid could not identify a field across requests.

The fluent `rows()`, `columns()`, and `values()` methods add resolved definitions to `ReportDefinition`. The container resolves a new `ReportDefinition` for every engine, so state does not leak between reports, but a reused engine instance keeps accumulating; resolve a new engine with `Cubes::engine()` for each report.

## Dataset architecture: Cubable models

Datasets come only from Eloquent models that use the `Julitom3\Cubes\Traits\Cubable` trait. There are no dataset classes to write or generate: the model is the only source. The former `cubes:make-dataset` and `cubes:sync` generators, the dataset stub, and the `cubes.datasets` config key were removed on purpose; do not reintroduce them.

A Cubable model implements `cubeSchema(): CubeSchema`, built fluently from typed DTOs. The user chose `Dimension`, `Metric`, and `Relation` objects over column-name strings and `name => label` maps. The methods are variadic (`Dimension ...$dimensions`) on purpose: the user briefly tried arrays and went back because a typed variadic is checked by PHP at runtime, while an array is only typed by PHPDoc. Do not reintroduce arrays or string shortcuts:

```php
public function cubeSchema(): CubeSchema
{
    return CubeSchema::make()
        ->dimensions(new Dimension('payment_method'), new Dimension('year', 'Year', FieldFormat::Year, pivotable: true))
        ->metrics(new Metric('amount'), new Metric('id', 'Sales count', [Aggregation::Count]))
        ->relations(new Relation('store'), new Relation('product', JoinType::Inner));
}
```

- `Datasets\DTOs\FieldDefinitionDto` is an abstract readonly base (`column`, `label`, nullable `format`, `expression`, `type()`, `format()`, `withFormat()`, `allowedAggregations()`). The engine only depends on this base.
- `Dimension` adds `pivotable` and can only be counted as a value. `Metric` adds `aggregations`, defaulting to sum, avg, min, and max. The user asked for these names without the `Dto` suffix to keep the model-facing API friendly; engine-internal DTOs keep the suffix.
- A null `format` means "from the cast": `ModelDataset::fields()` replaces it with `FieldFormat::fromCast()` or the field's `defaultFormat()` (text for dimensions, integer for metrics) through `withFormat()`.
- Do not add a "value" field type to the schema: a value is a report-time choice (`ReportEngine\...\ValueDefinitionDto`, with aggregation and custom label), not something a model declares.
- `Relation` (`name`, `joinType`, left by default) names a relation method of the model; `RelationDefinitionDto` remains the resolved form with table and keys. Only `BelongsTo`, `HasOne`, and `HasMany` are supported; `BelongsToMany`, morph, and through relations need a pivot table and are not supported yet.
- `category()` names the dataset (the "sales" in "sales.amount"); it defaults to the table. `label()` defaults to the headline of the category. SQL views are supported through a model whose `$table` is the view.

`Datasets\ModelDataset` adapts a Cubable model to `Datasets\Contracts\DatasetContract`, which stays as the internal contract the engine works with (`table()`, `category()`, `label()`, `fields(): FieldCollection`, `relations(): RelationCollection`, `getField()`, `reference()`, `fieldMap()`). Because the adapter implements the contract, the graph, factories, SQL compiler, and matrix never know there is a model behind a dataset. Keep model-specific logic inside `ModelDataset`; do not leak Eloquent into the engine.

`ModelDataset` reads the relation keys from the relation itself:

| Relation | `RelationDefinitionDto` |
|---|---|
| `BelongsTo` | `table` = related table, `localKey` = `getForeignKeyName()`, `foreignKey` = `getOwnerKeyName()` |
| `HasOne` / `HasMany` | `table` = related table, `localKey` = `getLocalKeyName()`, `foreignKey` = `getForeignKeyName()` |

In both cases the local key belongs to the model's table and the foreign key to the related table, which is the orientation `DatasetGraphDefinition` expects.

Registration is driven by `config/cubes.php`:
- `auto_discover` true: `Datasets\ModelDiscovery` reads the namespace and class of every PHP file in `discover_paths` (recursively, independent of PSR-4), keeps non-abstract Eloquent models that use `Cubable`, and sorts them.
- `auto_discover` false: only the classes in `models` are registered.
- `Cubes::register(Model::class)` registers a model at runtime and invalidates the cached graph through `DatasetRegistry::version()`.

The registry is a singleton resolved on first use, so discovery runs the first time a report needs it, not on every request. Dataset discovery/registration is not the same thing as graph traversal.

`FieldDefinitionDto`, `Dimension`, `Metric`, `Relation`, and `RelationDefinitionDto` live in `Datasets\DTOs`; identifier validation lives in `Datasets\Support\Identifier`. `FieldCollection` and `RelationCollection` are typed only by PHPDoc, and the user chose to rely on static analysis instead of runtime checks for their items.

### Dataset relationships and graph

The project builds a `DatasetGraphDefinitionDto` from the datasets in `DatasetRegistry`. It contains `DatasetNodeDto` instances. A node has been defined with:
- `table`
- `dataset`
- `edges`

A `DatasetEdgeDto` has been observed with:
- `from`
- `to`
- `localKey`
- `foreignKey`
- `joinType`

`JoinType` has been observed as an enum with `Inner`, `Left`, and `Right` cases. Use enum values, not arbitrary strings, where the DTO expects the enum.

The project intentionally uses graph traversal to find paths between datasets. Do not replace this with a manually authored tree or assume every selected dataset is a direct child of the FROM dataset.

Important: relation metadata can be declared from either side of a relationship, while traversal may need to move in either direction. The graph's traversal connectivity and the SQL join's key orientation are related but **not identical concerns**. When traversing an edge backwards, do not blindly reuse `localKey` as the left-side key and `foreignKey` as the right-side key. Determine which table owns each column.

Read [references/graph-and-joins.md](references/graph-and-joins.md) before modifying graph traversal, path generation, or joins.

## Query-definition architecture

`QueryDefinition` is intended to orchestrate definition-building collaborators. The implementation discussed includes collaborators such as:
- `DatasetGraphDefinition`
- `DatasetTraversalResolver`
- `SelectDefinitionFactory`
- `ValueDefinitionFactory`
- `FromDefinitionFactory`
- `JoinDefinitionFactory`
- `GroupByDefinitionFactory`

The exact constructor and method signatures may evolve; inspect the current code.

The general responsibility split is:

| Concern | Owner |
|---|---|
| Build graph from registered datasets | `DatasetGraphDefinition` |
| Identify root and required destination datasets | `DatasetTraversalResolver` / root-selection collaborators |
| Find shortest/valid dataset path | `DatasetPathDefinition` |
| Convert root selection into FROM definition | `FromDefinitionFactory` |
| Convert paths/edges into join DTOs | `JoinDefinitionFactory` |
| Build SELECT field definitions | `SelectDefinitionFactory` |
| Build aggregate/value definitions | `ValueDefinitionFactory` |
| Build GROUP BY definitions | `GroupByDefinitionFactory` |
| Convert query DTO into Laravel query builder operations | `SqlCompiler` |

Do not collapse these collaborators into `QueryDefinition`.

The `QueryDefinitionDto` has been observed carrying:
- `from`
- `selects`
- `groupBy`
- `joins`
- `orders`

Verify the current constructor and property order before editing it.

### Root selection

The root resolver receives the dataset graph and report definition. The selected table names are derived from resolved row, column, and value definitions, not directly from the raw frontend arrays.

A heuristic discussed for choosing a root is to rank selected dataset tables by graph degree (number of edges), then use the highest-degree candidate. This was an intermediate design choice, not a universally correct graph-theory guarantee. Preserve it if it is the current agreed behavior, but do not present degree as proof of an optimal SQL root. If changing it, explain tradeoffs and ask before replacing the existing strategy.

When only one distinct table is selected, it can be used directly as the root. For multiple tables, the resolver must return a valid root and the destinations needed to connect all selected datasets.

### Paths and BFS

The project uses breadth-first search (BFS) with `SplQueue` to find a path between dataset nodes. A path DTO has been discussed with:
- ordered `nodes`
- `origin()`
- `destination()`
- `hops()`
- `isEmpty()`
- `intermediateNodes()`
- `contains(string $table)`
- `pairs()`

A `pairs()` method returns consecutive node pairs along the path. Check whether the current implementation includes the root node and whether callers expect `DatasetNodeDto` or table strings.

BFS bookkeeping should use stable table identifiers as keys:
- visited set keyed by table name
- parent map keyed by table name
- queue containing nodes or a consistently chosen identifier type

Do not mix `DatasetNodeDto` objects and table-name strings in the same comparison or array key. A common bug in the earlier implementation was treating `$edge->to` as a node even though the observed DTO stored a string table name.

If `DatasetPathDefinition` receives node objects, compare their `table` values or use the exact identity contract already established. During path reconstruction, use the parent table key to retrieve the previous node. Handle origin-equals-destination and unreachable destinations explicitly.

## JOIN generation: critical correctness rules

The join factory maps each consecutive pair in a dataset path to a `JoinDefinitionDto`. A previous intermediate implementation incorrectly reversed table/key orientation and produced SQL similar to:

```sql
LEFT JOIN regions
  ON regions.region_id = stores.id
```

That was wrong because `regions.id` is the referenced key and `stores.region_id` is the referencing key.

Another intermediate implementation joined the FROM table repeatedly, producing duplicate aliases such as:

```sql
LEFT JOIN sales ...
LEFT JOIN sales ...
```

This is also wrong.

Before changing join mapping, establish the semantics of every property:
- Which table is being joined?
- Which table is already in the query?
- Which table owns `localKey`?
- Which table owns `foreignKey`?
- Does the edge represent the relation in its declared direction or traversal direction?
- Does the `JoinDefinitionDto` encode the joined table and the ON-clause operands unambiguously?

Do not rely on property names alone if the current code's semantics differ. If the DTO is ambiguous, propose a clearer representation before changing SQL generation. A good ON clause must reference columns that actually exist on the corresponding tables.

For every generated join:
1. The joined table must be the next not-yet-joined table on the path.
2. The ON clause must connect the newly joined table to a table already present in the query.
3. The FROM table must not be joined again unless the query explicitly models a self-join with aliases.
4. A shared path prefix must not generate duplicate joins.
5. A table reached by multiple selected destinations should normally be joined once.
6. Preserve `JoinType` from relationship metadata unless the user asks for different semantics.
7. Validate the generated SQL against actual migrations/schema and, where possible, execute it in a test database.

Potential future concern: multiple paths may share intermediate nodes. Concatenating every path's joins can duplicate joins. Before changing the current implementation, inspect whether the join factory deduplicates by table and whether it preserves dependency order. Do not solve this by arbitrary sorting.

Read [references/graph-and-joins.md](references/graph-and-joins.md) for examples and validation.

## SQL compiler

The SQL compiler consumes `QueryDefinitionDto` and translates its declarative definitions into Laravel's query builder operations. It should not rediscover dataset relationships or run BFS.

Keep SQL compilation separate from:
- resolving UI field payloads
- deciding the root dataset
- traversing the graph
- selecting relationship paths
- constructing matrix trees

When adding support for a new query-definition property, trace it through:
1. definition DTO
2. factory/resolver
3. query DTO
4. SQL compiler
5. generated SQL and execution test

For joins, use Laravel query builder join methods appropriate to the `JoinType`. Confirm how the compiler interprets `JoinDefinitionDto` before altering the DTO.

## Matrix architecture

The matrix output is not just a flat SQL result. The engine creates a layout/tree representation for row and column dimensions, then walks that structure into render DTOs.

Classes discussed include:
- `MatrixDefinition`
- `MatrixTreeFactory`
- `MatrixLayoutDto`
- `MatrixDefinitionDto`
- `MatrixNodeDto`
- `MatrixRenderFactory`
- `HeaderWalker`
- `RowHeaderWalker`
- `ColumnHeaderWalker`
- `BodyWalker`
- `MatrixRenderDto`
- `MatrixHeaderCellDto`
- `MatrixBodyDto`

The layout DTO was defined with:
- `definition`
- `rowTree`
- `columnTree`

The node DTO was defined with:
- nullable `matrixLevelDefinitionDto`
- `value`
- nullable `parent`
- `children`
- `metrics`

The root node is created by `MatrixNodeDto::root()` with a sentinel value `__ROOT__`. A node's `children` are keyed by their value in the discussed implementation. `addChild()`, `child()`, `isLeaf()`, `hasChildren()`, `isRoot()`, `depth()`, `key()`, and `path()` have been discussed. Check the actual current implementation, especially whether child keys are safe for the value types used.

The `MatrixRenderFactory` orchestrates:
- header walking from the complete `MatrixLayoutDto`
- body walking from the row tree (verify current signature)

`HeaderWalker` was deliberately kept as an orchestrator delegating to `RowHeaderWalker` and `ColumnHeaderWalker`. Do not re-combine the row/column header traversal into one large walker unless explicitly requested.

The user chose to let the matrix walker design grow naturally rather than over-engineer it prematurely. Respect that decision. Prefer a focused extension over speculative abstractions.

### Matrix header concerns

The original bug was that row headers were not being represented in the rendered header. The design evolved so row and column header walkers receive the complete layout, allowing them to inspect the corresponding tree and definition metadata.

When modifying headers:
- understand row-axis versus column-axis semantics;
- preserve the intended nesting/depth order;
- calculate colspan from descendant leaf counts where appropriate;
- calculate rowspan based on the layout's maximum depth and leaf status, not by guessing;
- distinguish a root sentinel from a real dimension node;
- test uneven tree depths and nodes with/without children;
- do not assume row headers and column headers use identical span rules.

The render DTO is converted to plain arrays for any frontend. Keep DTO-to-array serialization explicit and stable: `MatrixRenderDto::toArray()` returns `headers` (rows of header cells) and `body.rows` (headers and cells per row). Do not hand arbitrary PHP objects to a frontend that expects serializable arrays.

Read [references/matrix-pipeline.md](references/matrix-pipeline.md) before changing matrix generation or rendering.

## Formatting and values

Field metadata may include a `FieldFormat`, decimals, labels, and aggregation options. Keep these concerns attached to the resolved field/value definitions and their factories. Do not hardcode presentation formatting in SQL generation unless the current architecture explicitly requires it.

A values configuration UI was discussed with controls for:
- selected value field
- aggregation
- format
- decimals
- custom label
- advanced ordering
- show total

The UI is out of the package scope for now: it must work with Blade, Livewire, Vue, React, or Angular. If a UI is built, bind the controls to the frontend state intentionally. Do not assume that a visible `<select>` is already persisted or bound. Per-value format and decimals are not supported by `ValueDefinitionDto` yet.

## Required workflow for every task

### Step 1 — Discover
Use repository search to locate:
- the class named in the request
- its DTOs and collaborators
- all callers
- relevant Dataset definitions
- migrations/schema for affected tables
- tests covering the behavior

Do not start editing based only on a pasted snippet if the repository version may differ.

### Step 2 — Explain the change boundary
Before substantial edits, state briefly:
- which class owns the behavior
- which classes should remain untouched
- what data enters and exits the layer
- what assumptions need verification

If a critical contract is ambiguous (especially join key orientation), ask one focused question rather than guessing.

### Step 3 — Implement minimally
- Make the smallest coherent change.
- Preserve current public APIs unless the task requires changing them.
- Update all affected call sites when a signature changes.
- Add return types and PHPDoc where consistent with the codebase.
- Avoid state leakage in injected factory/resolver instances. If a service stores arrays between calls, reset them at the beginning of every operation or prefer local variables.
- Ensure deterministic output ordering where SQL construction depends on order.

### Step 4 — Validate
Run focused tests first, then broader tests if appropriate. At minimum:
- PHP syntax/lint for modified files
- relevant PHPUnit/Pest tests
- generated SQL inspection for query changes
- actual query execution where a test DB is available
- matrix serialization/render tests for matrix changes

If tests cannot run, say exactly why. Do not fabricate test results.

### Step 5 — Report
Summarize:
- files changed
- behavior changed
- tests run and results
- remaining assumptions or limitations

Do not report unrelated improvements as completed work.

## Task-specific playbooks

### Make a model reportable (add a dataset)
1. Inspect the model, its `$table`, `$casts`, and relation methods, plus `Cubable`, `CubeSchema`, `ModelDataset`, `Dimension`, `Metric`, and `Relation`.
2. Inspect migrations/schema to verify the table and columns.
3. Add `use Cubable;` and implement `cubeSchema()` with `Dimension`, `Metric`, and `Relation` objects, following existing models. Leave `format` null when the model cast already describes the column.
4. Ensure it is registered: inside `cubes.discover_paths` when `auto_discover` is true, or listed in `cubes.models` when it is false. `php artisan cubes:list` shows what was registered.
5. Confirm the graph builder includes it and that reverse traversal works when required.
6. Add tests for field resolution and a path to at least one related dataset.
7. Do not write or generate a separate dataset class; the model is the only source.

### Add or modify a relationship
1. Inspect the relation method on the model and the migration/schema for both tables.
2. Identify the referencing FK column and referenced key column, and check that `ModelDataset` maps them to `localKey` (this model's table) and `foreignKey` (the related table) for that relation type.
3. For a relation type that is not supported yet (`BelongsToMany`, morph, through), design the pivot join explicitly before adding it; do not force it into a single edge.
4. Inspect how `RelationDefinitionDto` and `DatasetEdgeDto` encode direction.
5. Confirm graph traversal can move between both endpoints.
6. Confirm SQL join mapping places each key on the correct table.
7. Test both traversal directions and the resulting SQL, not just the path DTO.

### Add a new aggregation
1. Inspect aggregation metadata and current `ValueDefinitionFactory`.
2. Inspect the value DTO and SQL compiler's aggregation handling.
3. Determine whether the aggregation is valid for the field type.
4. Keep the UI option, resolved value definition, and compiler behavior aligned.
5. Test generated SQL and result semantics.
6. Do not put aggregation SQL in the frontend or in the model; it belongs to the `Aggregation` enum and the select compiler.

### Change FROM selection
1. Inspect the current root-selection strategy and report-definition table extraction.
2. Preserve the graph-derived approach.
3. Confirm all selected datasets are reachable from the chosen root.
4. Explain the impact of degree-based root selection before replacing it.
5. Ensure the root itself is not emitted as a JOIN.

### Change JOIN generation
1. Inspect graph edges and path DTOs.
2. Inspect `JoinDefinitionDto` semantics.
3. Build a table-to-table mapping for each path pair.
4. Deduplicate shared path prefixes and already-joined tables.
5. Keep join order topological/path-consistent.
6. Compile to SQL and verify ON-clause column ownership.
7. Test at least: direct relationship, multi-hop relationship, two destinations sharing an intermediate node, and reverse traversal.

### Change matrix rendering
1. Trace `ReportDefinitionDto` -> `MatrixDefinitionDto` -> records -> `MatrixLayoutDto`.
2. Inspect row and column tree construction independently.
3. Inspect the complete layout passed to each walker.
4. Verify header depth, colspan, rowspan, leaf behavior, and root exclusion.
5. Verify body cells align with the rendered header axes.
6. Verify final `toArray()` output contains only plain, JSON-serializable data.

## Anti-patterns to reject

- Putting BFS inside `QueryDefinition`.
- Building SQL JOIN strings inside Dataset classes.
- Passing raw table names from the frontend instead of resolving field keys.
- Reintroducing dataset classes, dataset generators, or stubs next to the Cubable models.
- Letting Eloquent types leak past `ModelDataset` into the graph, factories, or compilers.
- Treating an edge's `to` string as a `DatasetNodeDto`.
- Using object identity in one place and table-name strings in another without a deliberate contract.
- Joining the FROM table again as if it were a destination.
- Reversing the foreign-key and referenced-key columns.
- Appending all path joins without checking shared nodes and duplicate tables.
- Rebuilding a manually maintained tree when the graph is already derived from Dataset definitions.
- Making `HeaderWalker` responsible for all row and column traversal after the user deliberately separated those walkers.
- Returning PHP DTO objects directly to a frontend that expects arrays.
- Making the package depend on Livewire or any specific UI.
- Adding a new abstraction merely because two short methods look similar, without considering their domain semantics.
- Refactoring working code unrelated to the requested task.

## Communication

- Use the actual class names and namespaces from the repository.
- When reviewing code, point to the exact faulty expression and explain its runtime or architectural consequence.
- Distinguish confirmed facts from hypotheses.
- Do not invent missing code or silently fill in omitted DTO contracts.
- Prefer explaining the design boundary before writing a large code block.
- When a decision has been made to leave something as-is, respect it and do not reopen the refactor.
