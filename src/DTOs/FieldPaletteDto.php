<?php

declare(strict_types=1);

namespace Julitom3\Cubes\DTOs;

use Illuminate\Contracts\Support\Arrayable;
use Julitom3\Cubes\Datasets\Contracts\DatasetContract;
use Julitom3\Cubes\Datasets\DTOs\Dimension;
use Julitom3\Cubes\Datasets\DTOs\FieldDefinitionDto;
use Julitom3\Cubes\Datasets\Enums\Aggregation;
use Julitom3\Cubes\ReportEngine\Definitions\DTOs\ValueDefinitionDto;

/**
 * A field as the frontend palette shows it. Dropping it on rows or columns sends its key back,
 * and dropping it on values sends its key or one of its value keys, e.g. "sum(sales.amount)".
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class FieldPaletteDto implements Arrayable
{
    /**
     * @param  list<string>  $values  One key per allowed aggregation, the default one first.
     */
    public function __construct(
        public string $key,
        public string $dataset,
        public string $label,
        public string $type,
        public string $format,
        public bool $pivotable,
        public array $values,
    ) {}

    public static function createFromField(DatasetContract $dataset, FieldDefinitionDto $field): self
    {
        return new self(
            key: $dataset->reference($field),
            dataset: $dataset->category(),
            label: $field->label,
            type: $field->type()->value,
            format: $field->format()->value,
            pivotable: $field instanceof Dimension && $field->pivotable,
            values: $field->isDimension()
                ? []
                : array_map(
                    fn (Aggregation $aggregation): string => (new ValueDefinitionDto($dataset, $field, $aggregation))->key(),
                    $field->allowedAggregations(),
                ),
        );
    }

    /**
     * @return array{key: string, dataset: string, label: string, type: string, format: string, pivotable: bool, values: list<string>}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'dataset' => $this->dataset,
            'label' => $this->label,
            'type' => $this->type,
            'format' => $this->format,
            'pivotable' => $this->pivotable,
            'values' => $this->values,
        ];
    }
}
