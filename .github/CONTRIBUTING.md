# Contribution Guide

Thank you for considering contributing to Cubes! Please review the following guidelines before submitting a pull request.

For significant changes, please open an issue first so we can discuss the approach.

## Process

1. Fork the project
2. Create a new branch
3. Code, test, commit, and push
4. Open a pull request detailing your changes

## Guidelines

- Ensure the coding style passes by running `composer lint`.
- Send a coherent commit history, making sure each commit in your pull request is meaningful.
- You may need to [rebase](https://git-scm.com/book/en/v2/Git-Branching-Rebasing) to avoid merge conflicts.
- Please remember that we follow [SemVer](http://semver.org/).

## Setup

Clone your fork, then install the dev dependencies:

```bash
composer install
```

## Lint

Lint your code:

```bash
composer lint
```

## Tests

Run all tests:

```bash
composer test
```

## How a Report Is Built

`ReportEngine` only orchestrates; every step has its own class and produces a DTO, so each step can be inspected or tested before any SQL runs. This is internal: the README only documents the public API, so keep this section up to date when a step changes. There are two paths that share the `ReportDefinitionDto`:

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
