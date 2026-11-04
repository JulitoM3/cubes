<?php

declare(strict_types=1);

use Julitom3\Cubes\ReportEngine\Definitions\DTOs\QueryDefinitionDto;
use Julitom3\Cubes\ReportEngine\Definitions\QueryDefinition;
use Julitom3\Cubes\ReportEngine\ReportEngine;
use Julitom3\Cubes\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * The query definition of a report, which the engine keeps internal.
 */
function queryOf(ReportEngine $engine): QueryDefinitionDto
{
    return app(QueryDefinition::class)->create($engine->reportDefinition());
}
