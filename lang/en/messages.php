<?php

declare(strict_types=1);

return [
    'empty' => '(empty)',

    'exceptions' => [
        'not_cubable' => '[:class] is not an Eloquent model that uses the Cubable trait.',
        'unsupported_relation' => 'The relation [:relation] of [:model] must be a BelongsTo, HasOne, or HasMany relation method.',
        'dataset_not_found' => 'The dataset [:dataset] is not registered.',
        'field_not_found' => 'The field [:field] does not exist in the dataset [:dataset].',
        'invalid_field_reference' => 'The field reference [:reference] must use the "dataset.field" format.',
        'invalid_identifier' => 'The identifier [:identifier] may only contain letters, numbers, and underscores.',
        'invalid_selection' => 'Every selected field must be a key from the catalog, such as "regions.name" or "sum(sales.amount)".',
        'not_a_dimension' => 'The field [:field] is a metric and cannot be used as a row or column.',
        'invalid_aggregation' => 'The aggregation [:aggregation] is not allowed for the field [:field].',
        'no_path' => 'There are no relations that connect the dataset [:from] with [:to].',
        'empty_report' => 'The report needs at least one row, column, or value.',
        'duplicate_report' => 'A report with the same definition is already stored as [:name].',
        'invalid_report_model' => 'The report model [:model] must extend Julitom3\Cubes\ReportEngine\Models\Report; set it in cubes.database.model.',
        'invalid_user_model' => 'The user model [:model] of the reports store must be an Eloquent model; set it in cubes.database.user_model.',
    ],

    'commands' => [
        'published' => 'published',
        'list' => 'Models that can be used as Cubes datasets:',
        'list_headers' => ['Model', 'Dataset', 'Table', 'Dimensions', 'Metrics', 'Relations'],
        'auto_discover_enabled' => 'Model auto-discovery is enabled in: :paths',
        'auto_discover_disabled' => 'Model auto-discovery is disabled; the models come from config/cubes.models.',
        'no_models' => 'No Cubable models were found.',
        'installed' => 'Cubes installed successfully.',
        'store_question' => 'Do you want to install the reports store? It publishes and runs the migration of the saved reports table.',
        'store_installed' => 'The reports store is ready; save reports with storeAs() on the engine.',
        'next_steps' => 'Add the Cubable trait to your models and define their dimensions, metrics, and relations in cubeSchema().',
    ],
];
