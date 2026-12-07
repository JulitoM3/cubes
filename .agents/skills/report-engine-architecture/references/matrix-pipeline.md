# Matrix generation and rendering pipeline

## Purpose

The matrix path turns query records into a nested row/column structure and then into a render DTO that serializes to plain arrays for any frontend. It is separate from SQL query definition and compilation.

## Known pipeline

```text
ReportDefinitionDto
      |
      v
MatrixDefinition
      |
      v
MatrixDefinitionDto
      |
query records from compiled query
      |
      v
MatrixTreeFactory
      |
      v
MatrixLayoutDto
  ├─ definition
  ├─ rowTree
  └─ columnTree
      |
      v
MatrixRenderFactory
  ├─ HeaderWalker
  │    ├─ RowHeaderWalker
  │    └─ ColumnHeaderWalker
  └─ BodyWalker
      |
      v
MatrixRenderDto
      |
      v
toArray()
      |
      v
any frontend (Blade, Livewire, Vue, React, Angular)
```

## MatrixNodeDto

The discussed node constructor was:

```php
public function __construct(
    public ?MatrixLevelDefinitionDto $matrixLevelDefinitionDto,
    public mixed $value,
    public ?self $parent = null,
    public array $children = [],
    public array $metrics = [],
) {}
```

The root factory creates a sentinel root node with value `__ROOT__` and no parent.

Methods discussed:
- `root()`
- `child(mixed $value)`
- `addChild(self $node)`
- `isLeaf()`
- `hasChildren()`
- `isRoot()`
- `depth()`
- `key()`
- `path()`

Check the actual implementation. In particular:
- `depth()` must not be called on the root if its level definition is null.
- PHP array keys coerce some scalar values; verify that using `$value` as a child key is safe for actual dimension values.
- Parent references can create object cycles; recursive serialization must avoid serializing parent links indefinitely.

## Layout

The discussed layout DTO contains:
- `MatrixDefinitionDto $definition`
- `MatrixNodeDto $rowTree`
- `MatrixNodeDto $columnTree`

Pass the complete layout to walkers when they need both the tree and its definition metadata. Do not strip context prematurely.

## Header walkers

`HeaderWalker` is an orchestrator delegating to:
- `RowHeaderWalker`
- `ColumnHeaderWalker`

This separation was intentional. Keep row-axis and column-axis logic independently understandable.

The row headers were initially missing from the rendered matrix. The design was changed so the header walker receives the complete layout. When debugging a missing axis:
1. Inspect the row tree produced by `MatrixTreeFactory`.
2. Inspect row-level metadata in `MatrixDefinitionDto`.
3. Inspect `RowHeaderWalker` output before merging.
4. Inspect how `HeaderWalker` combines row and column header arrays.
5. Inspect the final render DTO and its `toArray()` output.
6. Confirm the frontend renders every header row returned.

Do not assume `array_merge()` is always correct for multidimensional header arrays. Verify numeric keys, depth alignment, and whether row and column header rows are intended to occupy the same or separate positions.

## Spans

- `colspan` usually represents the number of descendant leaf columns represented by a node.
- `rowspan` depends on the maximum relevant depth and whether the node is a leaf.
- A leaf may need to span the remaining header rows.
- Uneven branches require explicit tests.
- Root sentinel nodes should not render as user-facing header cells.

Do not hardcode every rowspan to 1 if the header layout has multiple levels. Derive spans from the actual definition/tree depth and test the resulting HTML table structure.

## Body alignment

The body walker must produce cells aligned with the same leaf ordering represented by the headers. A correct header with a differently ordered body is still an incorrect matrix.

Test:
- no row dimensions
- one row dimension
- nested row dimensions
- no column dimensions
- one column dimension
- nested column dimensions
- sparse combinations
- null dimension values
- multiple metrics
- empty result set

## Serialization

`MatrixRenderDto` implements `Arrayable` and `JsonSerializable`; `toArray()` returns `headers` and `body.rows` as plain arrays, so it can be returned from a controller as JSON or assigned to frontend state. Ensure nested DTOs are converted intentionally. Avoid returning arbitrary DTO instances to a frontend that expects arrays.
