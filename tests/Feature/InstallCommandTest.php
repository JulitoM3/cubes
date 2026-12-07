<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->published = [
        'config' => config_path('cubes.php'),
        'lang' => lang_path('vendor/cubes'),
    ];

    cleanPublishedFiles($this->published);

    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });
});

afterEach(function () {
    cleanPublishedFiles($this->published);
});

/**
 * @param  array<string, string>  $paths
 */
function cleanPublishedFiles(array $paths): void
{
    File::delete($paths['config']);
    File::deleteDirectory($paths['lang']);
    File::delete(publishedStoreMigrations());
}

/**
 * @return list<string>
 */
function publishedStoreMigrations(): array
{
    return File::glob(database_path('migrations/*_create_cubes_reports_table.php'));
}

const STORE_QUESTION = 'Do you want to install the reports store? It publishes and runs the migration of the saved reports table.';

it('publishes the configuration and the translations', function () {
    $this->artisan('cubes:install')
        ->expectsConfirmation(STORE_QUESTION, 'no')
        ->expectsOutputToContain('cubes-config')
        ->expectsOutputToContain('cubes-lang')
        ->expectsOutputToContain('Cubes installed successfully.')
        ->expectsOutputToContain('Add the Cubable trait to your models')
        ->assertSuccessful();

    expect(File::exists($this->published['config']))->toBeTrue()
        ->and(File::exists("{$this->published['lang']}/en/messages.php"))->toBeTrue()
        ->and(File::exists("{$this->published['lang']}/es/messages.php"))->toBeTrue()
        ->and(publishedStoreMigrations())->toBe([])
        ->and(Schema::hasTable('cubes_reports'))->toBeFalse();
});

it('installs the reports store when asked to', function () {
    $this->artisan('cubes:install')
        ->expectsConfirmation(STORE_QUESTION, 'yes')
        ->expectsOutputToContain('cubes-migrations')
        ->expectsOutputToContain('The reports store is ready')
        ->assertSuccessful();

    expect(publishedStoreMigrations())->toHaveCount(1)
        ->and(Schema::hasTable('cubes_reports'))->toBeTrue()
        ->and(Schema::getColumnListing('cubes_reports'))
        ->toEqualCanonicalizing(['id', 'user_id', 'name', 'description', 'definition', 'definition_hash', 'created_at', 'updated_at']);
});

it('installs the reports store without asking and never duplicates its migration', function () {
    $this->artisan('cubes:install', ['--store' => true])->assertSuccessful();

    // Laravel renames a published migration to the current time, so a later install
    // would publish it again under another name.
    $this->travel(5)->seconds();

    $this->artisan('cubes:install', ['--store' => true, '--force' => true])->assertSuccessful();

    expect(publishedStoreMigrations())->toHaveCount(1)
        ->and(Schema::hasTable('cubes_reports'))->toBeTrue();
});

it('no longer offers the dataset stub', function () {
    $this->artisan('cubes:install', ['--with-stubs' => true]);
})->throws(InvalidArgumentException::class, 'The "--with-stubs" option does not exist.');

it('keeps published files unless forced', function () {
    File::put($this->published['config'], '<?php return [];');

    $this->artisan('cubes:install')->expectsConfirmation(STORE_QUESTION, 'no')->assertSuccessful();

    expect(File::get($this->published['config']))->toBe('<?php return [];');

    $this->artisan('cubes:install', ['--force' => true])->expectsConfirmation(STORE_QUESTION, 'no')->assertSuccessful();

    expect(File::get($this->published['config']))->toBe(File::get(__DIR__.'/../../config/cubes.php'));
});

it('translates its output', function () {
    app()->setLocale('es');

    $this->artisan('cubes:install')
        ->expectsConfirmation('¿Deseas habilitar el guardado de reportes? Se publicará y ejecutará la migración de la tabla de reportes.', 'no')
        ->expectsOutputToContain('Cubes se instaló correctamente.')
        ->assertSuccessful();
});
