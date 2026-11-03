<?php

declare(strict_types=1);

namespace Julitom3\Cubes\ReportEngine\Resolvers;

use Julitom3\Cubes\Datasets\Enums\Aggregation;
use Julitom3\Cubes\Exceptions\CubesException;
use Julitom3\Cubes\ReportEngine\DatasetRegistry;
use Julitom3\Cubes\ReportEngine\Definitions\DTOs\DimensionDefinitionDto;
use Julitom3\Cubes\ReportEngine\Definitions\DTOs\ValueDefinitionDto;

/**
 * Resolve the keys a frontend sends, the same ones Cubes::catalog() exposes, against the registered datasets.
 *
 * Dimensions are keys such as "regions.name". Values are keys such as "sales.amount", which use the
 * default aggregation of the field, or "sum(sales.amount)"; a string array key is the label to show.
 */
final readonly class FieldsResolver
{
    public function __construct(private DatasetRegistry $registry) {}

    /**
     * @param  array<array-key, mixed>  $keys
     * @return list<DimensionDefinitionDto>
     */
    public function dimensions(array $keys): array
    {
        $dimensions = [];

        foreach ($keys as $key) {
            $key = $this->key($key);
            [$dataset, $definition] = $this->registry->resolve($key);

            if (! $definition->isDimension()) {
                throw CubesException::notADimension($key);
            }

            $dimensions[] = new DimensionDefinitionDto($dataset, $definition);
        }

        return $dimensions;
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @return list<ValueDefinitionDto>
     */
    public function values(array $keys): array
    {
        $values = [];

        foreach ($keys as $label => $key) {
            $key = $this->key($key);
            $name = null;

            if (preg_match('/^(\w+)\((.+)\)$/', $key, $matches) === 1) {
                [, $name, $key] = $matches;
            }

            [$dataset, $definition] = $this->registry->resolve($key);

            $aggregation = $name === null
                ? $definition->defaultAggregation()
                : Aggregation::fromName($name) ?? throw CubesException::invalidAggregation($key, $name);

            if (! $definition->allows($aggregation)) {
                throw CubesException::invalidAggregation($key, $aggregation->value);
            }

            $values[] = new ValueDefinitionDto($dataset, $definition, $aggregation, is_string($label) ? $label : null);
        }

        return $values;
    }

    private function key(mixed $key): string
    {
        return is_string($key) ? $key : throw CubesException::invalidSelection();
    }
}
