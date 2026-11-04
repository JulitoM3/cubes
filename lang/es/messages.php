<?php

declare(strict_types=1);

return [
    'empty' => '(vacío)',

    'exceptions' => [
        'not_cubable' => '[:class] no es un modelo Eloquent que use el trait Cubable.',
        'unsupported_relation' => 'La relación [:relation] de [:model] debe ser un método de relación BelongsTo, HasOne o HasMany.',
        'dataset_not_found' => 'El dataset [:dataset] no está registrado.',
        'field_not_found' => 'El campo [:field] no existe en el dataset [:dataset].',
        'invalid_field_reference' => 'La referencia [:reference] debe tener el formato "dataset.campo".',
        'invalid_identifier' => 'El identificador [:identifier] solo puede contener letras, números y guiones bajos.',
        'invalid_selection' => 'Cada campo seleccionado debe ser una key del catálogo, como "regions.name" o "sum(sales.amount)".',
        'not_a_dimension' => 'El campo [:field] es una métrica y no se puede usar como fila o columna.',
        'invalid_aggregation' => 'La agregación [:aggregation] no está permitida para el campo [:field].',
        'no_path' => 'No hay relaciones que conecten el dataset [:from] con [:to].',
        'empty_report' => 'El reporte necesita al menos una fila, columna o valor.',
        'duplicate_report' => 'Ya hay un reporte guardado con la misma definición: [:name].',
        'invalid_report_model' => 'El modelo de reportes [:model] debe extender Julitom3\Cubes\ReportEngine\Models\Report; defínelo en cubes.database.model.',
        'invalid_user_model' => 'El modelo de usuario [:model] del almacén de reportes debe ser un modelo Eloquent; defínelo en cubes.database.user_model.',
    ],

    'commands' => [
        'published' => 'publicado',
        'list' => 'Modelos que pueden ser usados como datasets de Cubes:',
        'list_headers' => ['Modelo', 'Dataset', 'Tabla', 'Dimensiones', 'Métricas', 'Relaciones'],
        'auto_discover_enabled' => 'El autodescubrimiento de modelos está habilitado en: :paths',
        'auto_discover_disabled' => 'El autodescubrimiento de modelos está deshabilitado; los modelos vienen de config/cubes.models.',
        'no_models' => 'No se encontró ningún modelo Cubable.',
        'installed' => 'Cubes se instaló correctamente.',
        'store_question' => '¿Deseas instalar el almacén de reportes? Publica y ejecuta la migración de la tabla de reportes guardados.',
        'store_installed' => 'El almacén de reportes está listo; guarda reportes con el modelo Report.',
        'next_steps' => 'Agrega el trait Cubable a tus modelos y define sus dimensiones, métricas y relaciones en cubeSchema().',
    ],
];
