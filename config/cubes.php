<?php

declare(strict_types=1);

use Julitom3\Cubes\ReportEngine\Models\Report;

return [

    /*
    |--------------------------------------------------------------------------
    | Model Discovery
    |--------------------------------------------------------------------------
    |
    | Every Eloquent model that uses the Cubable trait is a dataset. When
    | auto_discover is true, Cubes finds them in the discover_paths. When it
    | is false, only the models listed below are registered.
    |
    */

    'auto_discover' => true,

    'discover_paths' => [
        app_path('Models'),
    ],

    'models' => [
        // App\Models\Sale::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Connection
    |--------------------------------------------------------------------------
    |
    | The connection that reports run on. Leave it null to use the default
    | connection.
    |
    */

    'connection' => null,

    /*
    |--------------------------------------------------------------------------
    | Report Storing
    |--------------------------------------------------------------------------
    |
    | When a report is stored, it is saved in the database. The table name is
    | defined here. You can also define a custom model to use instead of the
    | default one. Every report belongs to the user that saved it; leave the
    | user model null to use the model of the default auth provider.
    |
    */

    'database' => [
        'table' => 'cubes_reports',
        'model' => Report::class,
        'user_model' => null,
    ],
];
