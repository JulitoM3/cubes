<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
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
        ->and($report?->engine()->flatResult()->all())->toEqual(salesByRegion()->flatResult()->all());
});

it('gives a stored report to its owner', function () {
    $report = salesByRegion()->storeAs('Mine')->withOwner($this->owner);

    expect($report->isGlobal())->toBeFalse()
        ->and($report->fresh()?->user?->is($this->owner))->toBeTrue();
});

it('only reaches the reports of their user and the global ones', function () {
    salesByRegion()->storeAs('Mine')->withOwner($this->owner);
    salesByRegion()->storeAs('Theirs')->withOwner($this->other);
    salesByRegion()->storeAs('Everyone');

    expect(Report::visibleTo($this->owner)->orderBy('id')->pluck('name')->all())->toBe(['Mine', 'Everyone'])
        ->and(Report::visibleTo($this->other)->orderBy('id')->pluck('name')->all())->toBe(['Theirs', 'Everyone'])
        ->and(Report::ownedBy($this->owner)->pluck('name')->all())->toBe(['Mine'])
        ->and(Report::global()->pluck('name')->all())->toBe(['Everyone']);
});

it('deletes the reports of a deleted user and keeps the global ones', function () {
    Schema::enableForeignKeyConstraints();
    salesByRegion()->storeAs('Mine')->withOwner($this->owner);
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
