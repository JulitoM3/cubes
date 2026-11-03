<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Schema;
use Julitom3\Cubes\Exceptions\CubesException;
use Julitom3\Cubes\Facades\Cubes;
use Julitom3\Cubes\ReportEngine\Models\Report;

beforeEach(function () {
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    (require __DIR__.'/../../database/migrations/2026_11_03_000000_create_cubes_reports_table.php')->up();

    $this->owner = User::forceCreate(['name' => 'Owner']);
    $this->other = User::forceCreate(['name' => 'Other']);
});

function saveReport(User $user, string $name): Report
{
    return Report::create([
        'user_id' => $user->getKey(),
        'name' => $name,
        'definition' => Cubes::engine()
            ->rows(['regions.name'])
            ->values(['Total' => 'sum(sales.amount)'])
            ->reportDefinition()
            ->toArray(),
    ]);
}

it('saves the report definition and runs it again', function () {
    $report = saveReport($this->owner, 'Sales by region')->fresh();

    expect($report?->definition)->toBe([
        'from' => null,
        'rows' => ['regions.name'],
        'columns' => [],
        'values' => ['Total' => 'sum(sales.amount)'],
    ])
        ->and($report?->engine()->flatResult()->all())->toEqual(
            Cubes::engine()->rows(['regions.name'])->values(['sum(sales.amount)'])->flatResult()->all(),
        );
});

it('only reaches the reports of their user', function () {
    saveReport($this->owner, 'Mine');
    saveReport($this->other, 'Theirs');

    expect(Report::ownedBy($this->owner)->pluck('name')->all())->toBe(['Mine'])
        ->and(Report::ownedBy($this->other)->pluck('name')->all())->toBe(['Theirs'])
        ->and(saveReport($this->owner, 'Again')->user?->is($this->owner))->toBeTrue();
});

it('deletes the reports of a deleted user', function () {
    Schema::enableForeignKeyConstraints();
    saveReport($this->owner, 'Mine');

    $this->owner->delete();

    expect(Report::count())->toBe(0);
});

it('uses the configured table and user model', function () {
    config()->set('cubes.database.table', 'saved_reports');
    config()->set('cubes.database.user_model', User::class);

    expect((new Report)->getTable())->toBe('saved_reports')
        ->and(Report::userModel())->toBe(User::class);
});

it('rejects a user model that is not an Eloquent model', function () {
    config()->set('cubes.database.user_model', stdClass::class);

    Report::userModel();
})->throws(CubesException::class, 'The user model [stdClass] of the reports store must be an Eloquent model');
