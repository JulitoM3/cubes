# ReportEngine — Architecture map

This reference captures the class names and responsibilities of the `julitom3/cubes` package. Treat it as a map to verify against the current repository, not as a guarantee that every class still exists with the exact signature shown.

## Main flow

```text
Cubable models (cubeSchema)
  └─ ModelDiscovery (auto_discover) or cubes.models
        |
        v
DatasetRegistry ── ModelDataset (adapts each model to DatasetContract)
        |
Any frontend (Blade, Livewire, Vue, React, Angular)
  ├─ rows(['regions.name'])
  ├─ columns(['sales.year'])
  └─ values(['...' => 'sum(sales.amount)'])
        |
        v
ReportEngine (fluent facade/orchestrator, one per report via Cubes::engine())
        |
        +--> FieldsResolver + DatasetRegistry
        |       └─ resolves field keys into DimensionDefinitionDto / ValueDefinitionDto
        |
        +--> ReportDefinition
        |       └─ ReportDefinitionDto
        |
        +--> QueryDefinition
        |       ├─ DatasetGraphDefinition (singleton, cached until a dataset is registered)
        |       ├─ DatasetTraversalResolver ─► DatasetRootDto
        |       ├─ FromDefinitionFactory
        |       ├─ JoinDefinitionFactory ── DatasetPathDefinition (BFS) ─► DatasetPathDto
        |       ├─ SelectDefinitionFactory (dimensions, aliased d{n})
        |       ├─ ValueDefinitionFactory (values, aliased v{n})
        |       ├─ GroupByDefinitionFactory
        |       └─ OrderByDefinitionFactory
        |               |
        |               v
        |         QueryDefinitionDto (only source of the select aliases: aliasOf())
        |               |
        |               v
        |           SqlCompiler ── From/Join/Select/GroupBy/OrderBy compilers
        |               |
        |               v
        |       Laravel Query Builder
        |
        └--> Matrix path
                ├─ MatrixDefinition (reads aliases from QueryDefinitionDto)
                ├─ query records
                ├─ MatrixTreeFactory ── MatrixWalker
                ├─ MatrixLayoutDto
                ├─ MatrixRenderFactory
                │    ├─ HeaderWalker
                │    │    ├─ RowHeaderWalker
                │    │    └─ ColumnHeaderWalker ── MatrixLabelFormatter
                │    └─ BodyWalker ── MatrixLabelFormatter
                └─ MatrixRenderDto -> toArray() / JSON -> any frontend

Cubes::catalog() ── CatalogFactory ─► FieldPaletteDto (the field palette for the frontend)
```

## Namespaces

All classes live under `Julitom3\Cubes`.

- `Traits\Cubable`
- `Datasets\CubeSchema`
- `Datasets\ModelDataset`
- `Datasets\ModelDiscovery`
- `Datasets\Contracts\DatasetContract`
- `Datasets\Collections\FieldCollection`
- `Datasets\Collections\RelationCollection`
- `Datasets\DTOs\FieldDefinitionDto` (abstract base), `Dimension`, `Metric`, `Relation`
- `Datasets\DTOs\RelationDefinitionDto`
- `Datasets\Support\Identifier`
- `Datasets\Enums\Aggregation`, `FieldFormat`, `FieldType`, `JoinType`
- `Catalog\CatalogFactory`
- `DTOs\FieldPaletteDto`
- `ReportEngine\ReportEngine`
- `ReportEngine\DatasetRegistry`
- `ReportEngine\Definitions\ReportDefinition`
- `ReportEngine\Definitions\QueryDefinition`
- `ReportEngine\Definitions\DatasetGraphDefinition`
- `ReportEngine\Definitions\DatasetPathDefinition`
- `ReportEngine\Definitions\MatrixDefinition`
- `ReportEngine\Definitions\DTOs\*` (report, dimension, value, and clause DTOs)
- `ReportEngine\Definitions\DTOs\DatasetGraph\*` (graph DTOs)
- `ReportEngine\Definitions\DTOs\Matrix\*` (matrix DTOs, `Nodes\MatrixNodeDto`, `Tree\MatrixMetricDto`)
- `ReportEngine\Definitions\Factories\*` and `Factories\Contracts\DefinitionFactoryContract`
- `ReportEngine\Resolvers\FieldsResolver`
- `ReportEngine\Resolvers\DatasetTraversalResolver`
- `ReportEngine\Compilers\*` and `Compilers\Contracts\CompilerContract`
- `ReportEngine\SqlCompiler\SqlCompiler`
- `ReportEngine\Matrix\MatrixTreeFactory`, `MatrixWalker`, `MatrixRenderFactory`, `MatrixLabelFormatter`
- `ReportEngine\Matrix\Walkers\HeaderWalker`, `RowHeaderWalker`, `ColumnHeaderWalker`, `BodyWalker`

## Dataset graph DTOs

- `DatasetGraphDefinitionDto` (nodes keyed by table)
- `DatasetNodeDto` (readonly)
- `DatasetEdgeDto`
- `DatasetPathDto`
- `DatasetRootDto`

`DatasetNodeDto` shape:
- `table: string`
- `dataset: DatasetContract`
- `edges: list<DatasetEdgeDto>`

`DatasetEdgeDto` shape:
- `from: string`
- `to: string`
- `localKey: string` (column of `from`)
- `foreignKey: string` (column of `to`)
- `joinType: JoinType`

`DatasetPathDto` behavior:
- ordered node list, origin included
- origin/destination accessors
- hop count
- intermediate nodes
- table containment check
- consecutive node pairs

## Query DTOs

- `FromDefinitionDto`
- `JoinDefinitionDto`
- `SelectDefinitionDto` (carries its `origin` dimension or value and its `alias`)
- `GroupByDefinitionDto`
- `OrderByDefinitionDto`
- `QueryDefinitionDto`

`JoinDefinitionDto` constructor fields:
- `table: string` (the table being joined; owns `foreignKey`)
- `from: string` (a table already in the query; owns `localKey`)
- `localKey: string`
- `foreignKey: string`
- `joinType: JoinType`

## Matrix DTOs and nodes

- `MatrixDefinitionDto`, `MatrixAxisDefinitionDto`, `MatrixLevelDefinitionDto`, `MatrixValueDefinitionDto`
- `MatrixLayoutDto`
- `MatrixRenderDto`, `MatrixHeaderCellDto`, `MatrixBodyDto`, `MatrixBodyRowDto`, `MatrixValueCellDto`
- `MatrixNodeDto`, `MatrixMetricDto`

`MatrixLayoutDto`:
- `definition: MatrixDefinitionDto`
- `rowTree: MatrixNodeDto`
- `columnTree: MatrixNodeDto`
- `columnLeaves()`: the leaves body cells and value headers follow

`MatrixNodeDto`:
- `matrixLevelDefinitionDto: ?MatrixLevelDefinitionDto`
- `value: mixed`
- `parent: ?MatrixNodeDto`
- `children: array<string, MatrixNodeDto>` (keyed by the JSON-encoded value)
- `metrics: array<string, list<MatrixMetricDto>>` (keyed by the column leaf key)

The root node uses the sentinel `__ROOT__`, has no parent, and has depth -1.

## Confirm before assuming

- Whether a Cubable model's relation type is supported by `ModelDataset`.
- Whether a dataset's category differs from its table (`->category()`).
- Whether `auto_discover` is on and the model is inside `discover_paths`.
- Whether JoinDefinitionFactory deduplicates tables and shared path prefixes (it does today).
- Whether row/column header walkers receive `MatrixLayoutDto` or individual trees (the layout today).
