# Release Notes

## [Unreleased](https://github.com/julitom3/cubes/compare/v0.1.0-beta.1...main)

### Fixed

- `cubes:install --store` no longer publishes the reports migration again when it is run in a later second.

## [v0.1.0-beta.1](https://github.com/julitom3/cubes/releases/tag/v0.1.0-beta.1) - 2026-12-07

First beta.

### Added

- Define datasets from Eloquent models with the `Cubable` trait and a typed `cubeSchema()` built from `Dimension`, `Metric`, and `Relation` objects.
- Discover `Cubable` models from `cubes.discover_paths`, or register them through `cubes.models` and `Cubes::register()`.
- Resolve joins from the model relations (`BelongsTo`, `HasOne`, `HasMany`), walking each relation in both directions and following the shortest path from the base dataset, with `Inner`, `Left`, or `Right` join types.
- Select report fields by the dot-notation keys that `Cubes::catalog()` exposes, with optional aggregations and labels.
- Build pivot matrices with nested row and column headers through `cubeIt()`, plus `flatResult()` and `toSql()`.
- Add the `cubes:install` command, with `--force` and `--store`, and the `cubes:list` command.
- Store reports as global or owned by a user with `storeAs()` and `withOwner()`, find them with `reports()` and `report()`, and reject duplicate definitions for the same owner.
- Ship English and Mexican Spanish translations.
