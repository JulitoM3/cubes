<?php

declare(strict_types=1);

namespace Julitom3\Cubes\ReportEngine\Definitions\DTOs;

use Julitom3\Cubes\Datasets\Contracts\DatasetContract;

/**
 * What the user asked for: the base dataset and the fields placed on rows, columns, and values.
 */
final readonly class ReportDefinitionDto
{
    /**
     * @param  list<DimensionDefinitionDto>  $rows
     * @param  list<DimensionDefinitionDto>  $columns
     * @param  list<ValueDefinitionDto>  $values
     */
    public function __construct(
        public ?DatasetContract $from,
        public array $rows,
        public array $columns,
        public array $values,
    ) {}

    /**
     * The row dimensions followed by the column dimensions, in select order.
     *
     * @return list<DimensionDefinitionDto>
     */
    public function dimensions(): array
    {
        return [...$this->rows, ...$this->columns];
    }

    public function isEmpty(): bool
    {
        return $this->rows === [] && $this->columns === [] && $this->values === [];
    }

    /**
     * The definition in the same shape the engine receives it.
     *
     * @return array{from: string|null, rows: list<string>, columns: list<string>, values: array<array-key, string>}
     */
    public function toArray(): array
    {
        $key = fn (DimensionDefinitionDto $dimension): string => $dimension->key();
        $values = [];

        foreach ($this->values as $value) {
            if ($value->customLabel === null) {
                $values[] = $value->key();
            } else {
                $values[$value->customLabel] = $value->key();
            }
        }

        return [
            'from' => $this->from?->category(),
            'rows' => array_map($key, $this->rows),
            'columns' => array_map($key, $this->columns),
            'values' => $values,
        ];
    }
}
