# Dataset graph, BFS paths, and SQL JOINs

## Core distinction

A dataset graph answers: **which datasets are connected, and through which relationships can I travel?**

A SQL join definition answers: **which table should be added next, and which exact columns should be compared in the ON clause?**

These are connected but different problems. A graph path can be correct while the generated SQL is wrong because the join keys were oriented incorrectly.

## Edge model

The observed edge DTO contains:

```php
from: string;
to: string;
localKey: string;
foreignKey: string;
joinType: JoinType;
```

The `store()` BelongsTo relation of `Sale` produces this edge:

```text
from: sales
to: stores
localKey: store_id
foreignKey: id
```

`localKey` belongs to the `from` table and `foreignKey` to the `to` table; the reverse edge swaps both. Still inspect the relation declaration and schema for any new relation type.

## BFS implementation checklist

- Queue: `SplQueue`.
- Visited map: keyed by table name.
- Parent map: keyed by table name.
- Queue contents: consistently either node objects or table names.
- Neighbor: resolve the edge endpoint table to the corresponding node if the graph stores endpoint names as strings.
- Mark visited when enqueuing, not when dequeuing, to avoid duplicate queue entries.
- Stop when destination is found.
- Reconstruct the path from destination to origin through the parent map.
- Reverse the reconstructed list to return origin -> destination.
- Handle same-origin/destination as a one-node path.
- Throw a clear exception if no path exists.

Do not compare `$neighbor === $destination` if `$neighbor` is a string and `$destination` is a node object. Compare normalized table names.

## Path pair semantics

For a path:

```text
sales -> stores -> regions
```

`pairs()` should yield:

```text
(sales, stores)
(stores, regions)
```

For each pair, the join factory must identify the relationship edge connecting those exact tables. The edge may be stored on the destination node or found through a graph-level lookup; inspect the actual design.

## Correct ON-clause reasoning

Suppose the schema says:

```text
regions.id         (referenced primary key)
stores.region_id   (referencing foreign key)
```

Then the relationship condition is:

```sql
regions.id = stores.region_id
```

The incorrect condition previously generated was:

```sql
regions.region_id = stores.id
```

The latter asks for a column that does not exist on `regions` and reverses the key ownership.

Before mapping a join DTO, write down:

| Table | Column | Role |
|---|---|---|
| `regions` | `id` | referenced key |
| `stores` | `region_id` | referencing FK |

Then map the DTO and compiler so that the ON clause preserves this exact table/column association.

## Join sequence and deduplication

If the root is `sales`, and selected destinations are `stores` and `regions`, the joins are:

```sql
FROM sales
LEFT JOIN stores
  ON sales.store_id = stores.id
LEFT JOIN regions
  ON stores.region_id = regions.id
```

`stores` is on both paths but is joined once. Verify the real migrations and `JoinType` for other schemas.

Do not generate:

```sql
LEFT JOIN sales ...
LEFT JOIN sales ...
```

That duplicates the FROM table and causes a non-unique alias/table error unless a deliberate self-join alias is being built.

When paths share a prefix, for example:

```text
root -> A -> B
root -> A -> C
```

the query generally needs `A` once, then `B` and `C`. A join factory that independently concatenates every path can duplicate `A`. Deduplicate by joined table while preserving path order and ensure each join's ON clause references a table already present in the query.

For each destination path:
1. Ignore the root node as a JOIN target.
2. Walk consecutive pairs in path order.
3. Add only the not-yet-joined next table.
4. Find the edge for the pair.
5. Orient the ON clause using actual key ownership.
6. Preserve join type.
7. Keep the order deterministic.

Do not simply use `array_unique()` on DTO objects; it may not deduplicate semantically identical joins. Use an explicit key based on the joined table and relationship identity, after verifying what makes a join unique in this domain.

## Tests that should exist

1. Root equals destination: zero joins.
2. One direct destination: exactly one join.
3. Multi-hop destination: each intermediate table appears once and in path order.
4. Two destinations with a shared intermediate node: shared node joined once.
5. Relationship traversed in reverse: correct ON clause orientation.
6. Missing path: clear exception.
7. FROM table never joined again.
8. All ON-clause columns exist in their respective tables.
9. Join type is preserved.
10. Generated SQL executes against a test database with the real schema.
