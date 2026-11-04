<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Schema;
use Julitom3\Cubes\Exceptions\CubesException;
use Julitom3\Cubes\Facades\Cubes;
use Julitom3\Cubes\ReportEngine\Models\Report;
use Julitom3\Cubes\ReportEngine\ReportEngine;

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

function salesByRegion(): ReportEngine
{
    return Cubes::engine()->rows(['regions.name'])->values(['Total' => 'sum(sales.amount)']);
}

it('stores the report definition as a global report and runs it again', function () {
    $report = salesByRegion()->storeAs('Sales by region', 'Every region')->fresh();

    expect($report?->only(['name', 'description', 'user_id']))
        ->toBe(['name' => 'Sales by region', 'description' => 'Every region', 'user_id' => null])
        ->and($report?->isGlobal())->toBeTrue()
        ->and($report?->definition)->toBe([
            'from' => null,
            'rows' => ['regions.name'],
            'columns' => [],
            'values' => ['Total' => 'sum(sales.amount)'],
        ])
        ->and(Cubes::engine()->report($report->id)->flatResult()->all())->toEqual(salesByRegion()->flatResult()->all());
});

it('gives a stored report to its owner', function () {
    $report = salesByRegion()->withOwner($this->owner)->storeAs('Mine');

    expect($report->isGlobal())->toBeFalse()
        ->and($report->fresh()?->user?->is($this->owner))->toBeTrue();
});

it('lists the global reports, plus the reports of the owner when one is given', function () {
    salesByRegion()->withOwner($this->owner)->storeAs('Mine');
    salesByRegion()->withOwner($this->other)->storeAs('Theirs');
    salesByRegion()->storeAs('Everyone');

    expect(Cubes::engine()->reports()->pluck('name')->all())->toBe(['Everyone'])
        ->and(Cubes::engine()->reports(owner: $this->owner)->orderBy('id')->pluck('name')->all())->toBe(['Mine', 'Everyone'])
        ->and(Cubes::engine()->reports(owner: $this->other)->orderBy('id')->pluck('name')->all())->toBe(['Theirs', 'Everyone'])
        ->and(Report::ownedBy($this->owner)->pluck('name')->all())->toBe(['Mine']);
});

it('loads a stored report the owner can reach', function () {
    $mine = salesByRegion()->withOwner($this->owner)->storeAs('Mine');
    $global = salesByRegion()->storeAs('Everyone');

    expect(Cubes::engine()->report($mine->id, owner: $this->owner)->reportDefinition()->toArray())->toBe($mine->definition)
        ->and(Cubes::engine()->report($global->id, owner: $this->other)->cubeIt()->toArray())->toEqual(salesByRegion()->cubeIt()->toArray());
});

it('does not load the reports of another user', function (bool $withOwner) {
    $mine = salesByRegion()->withOwner($this->owner)->storeAs('Mine');

    Cubes::engine()->report($mine->id, owner: $withOwner ? $this->other : null);
})->with(['another owner' => [true], 'no owner' => [false]])->throws(ModelNotFoundException::class);

it('rejects storing the same definition twice for the same owner', function (Closure $store) {
    $store();
    $store();
})->with([
    'global' => [fn () => salesByRegion()->storeAs('Sales')],
    'owned' => [fn () => salesByRegion()->withOwner(test()->owner)->storeAs('Sales')],
])->throws(CubesException::class, 'A report with the same definition is already stored as [Sales].');

it('stores the same definition for different owners and with other labels', function () {
    salesByRegion()->storeAs('Everyone');
    salesByRegion()->withOwner($this->owner)->storeAs('Mine');
    salesByRegion()->withOwner($this->other)->storeAs('Theirs');
    Cubes::engine()->rows(['regions.name'])->values(['Sum' => 'sum(sales.amount)'])->storeAs('Other label');

    expect(Report::count())->toBe(4);
});

it('keeps the unique index as a last guard for owned reports', function () {
    $report = salesByRegion()->withOwner($this->owner)->storeAs('Mine');

    Report::query()->insert([
        'user_id' => $this->owner->getKey(),
        'name' => 'Copy',
        'definition' => json_encode($report->definition),
        'definition_hash' => $report->definition_hash,
    ]);
})->throws(UniqueConstraintViolationException::class);

it('deletes the reports of a deleted user and keeps the global ones', function () {
    Schema::enableForeignKeyConstraints();
    salesByRegion()->withOwner($this->owner)->storeAs('Mine');
    salesByRegion()->storeAs('Everyone');

    $this->owner->delete();

    expect(Report::pluck('name')->all())->toBe(['Everyone']);
});

it('stores the reports with the configured model', function () {
    config()->set('cubes.database.model', StoredReport::class);

    expect(salesByRegion()->storeAs('Custom'))->toBeInstanceOf(StoredReport::class);
});

it('uses the configured table and user model', function () {
    config()->set('cubes.database.table', 'saved_reports');
    config()->set('cubes.database.user_model', User::class);

    expect((new Report)->getTable())->toBe('saved_reports')
        ->and(Report::userModel())->toBe(User::class);
});

it('rejects a report model that does not extend Report', function () {
    config()->set('cubes.database.model', User::class);

    salesByRegion()->storeAs('Custom');
})->throws(CubesException::class, 'The report model [Illuminate\Foundation\Auth\User] must extend');

it('rejects a user model that is not an Eloquent model', function () {
    config()->set('cubes.database.user_model', stdClass::class);

    Report::userModel();
})->throws(CubesException::class, 'The user model [stdClass] of the reports store must be an Eloquent model');

class StoredReport extends Report {}
