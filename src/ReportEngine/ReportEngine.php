<?php

declare(strict_types=1);

namespace Julitom3\Cubes\ReportEngine;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Julitom3\Cubes\Exceptions\CubesException;
use Julitom3\Cubes\ReportEngine\Definitions\DTOs\Matrix\MatrixRenderDto;
use Julitom3\Cubes\ReportEngine\Definitions\DTOs\QueryDefinitionDto;
use Julitom3\Cubes\ReportEngine\Definitions\DTOs\ReportDefinitionDto;
use Julitom3\Cubes\ReportEngine\Definitions\MatrixDefinition;
use Julitom3\Cubes\ReportEngine\Definitions\QueryDefinition;
use Julitom3\Cubes\ReportEngine\Definitions\ReportDefinition;
use Julitom3\Cubes\ReportEngine\Matrix\MatrixRenderFactory;
use Julitom3\Cubes\ReportEngine\Matrix\MatrixTreeFactory;
use Julitom3\Cubes\ReportEngine\Models\Report;
use Julitom3\Cubes\ReportEngine\Resolvers\FieldsResolver;
use Julitom3\Cubes\ReportEngine\SqlCompiler\SqlCompiler;

/**
 * The fluent entry point of a report: it only delegates to the collaborators of each step.
 *
 * Every engine holds the state of a single report; resolve a new one for each report.
 */
final class ReportEngine
{
    private ?Model $owner = null;

    public function __construct(
        private readonly DatasetRegistry $registry,
        private readonly FieldsResolver $fieldsResolver,
        private readonly ReportDefinition $reportDefinition,
        private readonly QueryDefinition $queryDefinition,
        private readonly SqlCompiler $sqlCompiler,
        private readonly MatrixDefinition $matrixDefinition,
        private readonly MatrixTreeFactory $matrixTreeFactory,
        private readonly MatrixRenderFactory $matrixRenderFactory,
    ) {}

    /**
     * Use the given dataset as the base table instead of resolving it automatically.
     */
    public function from(?string $dataset): self
    {
        $this->reportDefinition->setFrom($dataset === null ? null : $this->registry->get($dataset));

        return $this;
    }

    /**
     * Group the rows by the given field keys of Cubes::catalog(), e.g. ["regions.name"].
     *
     * @param  array<array-key, mixed>  $rows
     */
    public function rows(array $rows): self
    {
        $this->reportDefinition->addRows(...$this->fieldsResolver->dimensions($rows));

        return $this;
    }

    /**
     * Pivot the columns by the given field keys of Cubes::catalog(), e.g. ["sales.year"].
     *
     * @param  array<array-key, mixed>  $columns
     */
    public function columns(array $columns): self
    {
        $this->reportDefinition->addColumns(...$this->fieldsResolver->dimensions($columns));

        return $this;
    }

    /**
     * Aggregate the given value keys, e.g. ["Total" => "sum(sales.amount)", "sales.id"]; a key without an
     * aggregation uses the default one of the field, and a string array key is the label to show.
     *
     * @param  array<array-key, mixed>  $values
     */
    public function values(array $values): self
    {
        $this->reportDefinition->addValues(...$this->fieldsResolver->values($values));

        return $this;
    }

    public function reportDefinition(): ReportDefinitionDto
    {
        return $this->reportDefinition->create();
    }

    private function queryDefinition(): QueryDefinitionDto
    {
        return $this->queryDefinition->create($this->reportDefinition());
    }

    private function build(): Builder
    {
        return $this->sqlCompiler->compile($this->queryDefinition());
    }

    /**
     * The SQL of the report with its bindings in place, to read while developing; it is not executed.
     */
    public function toSql(): string
    {
        return $this->build()->toRawSql();
    }

    /**
     * The flat result, keyed by field and value keys, e.g. ["regions.name" => "North", "sum(sales.amount)" => 10].
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function flatResult(): Collection
    {
        $queryDefinition = $this->queryDefinition();

        return $this->records($queryDefinition)->map(function (array $record) use ($queryDefinition): array {
            $row = [];

            foreach ($queryDefinition->selects as $select) {
                $row[$select->origin->key()] = $record[$select->alias] ?? null;
            }

            return $row;
        });
    }

    /**
     * The pivot table, ready to render with any frontend.
     */
    public function cubeIt(): MatrixRenderDto
    {
        $reportDefinition = $this->reportDefinition();
        $queryDefinition = $this->queryDefinition->create($reportDefinition);

        $layout = $this->matrixTreeFactory->create(
            $this->matrixDefinition->create($reportDefinition, $queryDefinition),
            $this->records($queryDefinition),
        );

        return $this->matrixRenderFactory->create($layout);
    }

    /**
     * Store the next report for the given user instead of as a global report.
     */
    public function withOwner(Model $owner): self
    {
        $this->owner = $owner;

        return $this;
    }

    /**
     * Save the report with the model of cubes.database.model: for the owner set with withOwner(),
     * or as a global report. The same owner cannot store the same definition twice.
     */
    public function storeAs(string $name, ?string $description = null): Report
    {
        $model = Report::modelClass();
        $report = new $model([
            'name' => $name,
            'description' => $description,
            'definition' => $this->reportDefinition()->toArray(),
        ]);

        if ($this->owner !== null) {
            $report->user()->associate($this->owner);
        }

        $this->ensureIsNotStored($report);

        try {
            $report->save();
        } catch (UniqueConstraintViolationException) {
            // Another request stored the same report between the check and the insert.
            $this->ensureIsNotStored($report);

            throw CubesException::duplicateReport($name);
        }

        return $report;
    }

    /**
     * The stored reports: the global ones, plus the reports of the owner when one is given.
     *
     * @return EloquentBuilder<Report>
     */
    public function reports(?Model $owner = null): EloquentBuilder
    {
        $query = Report::modelClass()::query();

        return $owner === null ? $query->global() : $query->visibleTo($owner);
    }

    /**
     * Load a stored report into this engine, ready to run. It must be global or belong to the
     * owner, or a ModelNotFoundException is thrown.
     */
    public function report(int|string $id, ?Model $owner = null): self
    {
        $definition = $this->reports($owner)->findOrFail($id)->definition;

        return $this
            ->from($definition['from'] ?? null)
            ->rows($definition['rows'] ?? [])
            ->columns($definition['columns'] ?? [])
            ->values($definition['values'] ?? []);
    }

    /**
     * Reject a report whose owner already stored the same definition.
     */
    private function ensureIsNotStored(Report $report): void
    {
        $query = $report->newQuery()->where('definition_hash', Report::hashOf($report->definition));
        $stored = $report->user_id === null
            ? $query->global()->first()
            : $query->where($report->qualifyColumn('user_id'), $report->user_id)->first();

        if ($stored !== null) {
            throw CubesException::duplicateReport($stored->name);
        }
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function records(QueryDefinitionDto $queryDefinition): Collection
    {
        return $this->sqlCompiler->compile($queryDefinition)
            ->get()
            ->map($this->recordToArray(...))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function recordToArray(object $record): array
    {
        return get_object_vars($record);
    }
}
