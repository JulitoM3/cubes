<?php

declare(strict_types=1);

namespace Julitom3\Cubes\ReportEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Julitom3\Cubes\Exceptions\CubesException;
use Julitom3\Cubes\Facades\Cubes;
use Julitom3\Cubes\ReportEngine\ReportEngine;

/**
 * A report a user saved, holding the definition the engine receives.
 *
 * Save one with the shape of ReportEngine::reportDefinition()->toArray(), and
 * query through ownedBy() so every user only reaches their own reports.
 *
 * @property int $id
 * @property int|string $user_id
 * @property string $name
 * @property string|null $description
 * @property array{from?: string|null, rows?: list<string>, columns?: list<string>, values?: array<array-key, string>} $definition
 */
class Report extends Model
{
    protected $fillable = ['user_id', 'name', 'description', 'definition'];

    public function getTable(): string
    {
        $table = config('cubes.database.table');

        return is_string($table) ? $table : 'cubes_reports';
    }

    /**
     * The user model the reports belong to, from cubes.database.user_model or the default auth provider.
     *
     * @return class-string<Model>
     */
    public static function userModel(): string
    {
        $model = config('cubes.database.user_model') ?? config('auth.providers.users.model');

        if (! is_string($model) || ! is_subclass_of($model, Model::class)) {
            throw CubesException::invalidUserModel(is_string($model) ? $model : get_debug_type($model));
        }

        return $model;
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(static::userModel(), 'user_id');
    }

    /**
     * Only the reports the given user saved.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOwnedBy(Builder $query, Model $user): void
    {
        $query->where($this->qualifyColumn('user_id'), $user->getKey());
    }

    /**
     * A new engine with the saved definition, ready to run.
     */
    public function engine(): ReportEngine
    {
        $definition = $this->definition;

        return Cubes::engine()
            ->from($definition['from'] ?? null)
            ->rows($definition['rows'] ?? [])
            ->columns($definition['columns'] ?? [])
            ->values($definition['values'] ?? []);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'definition' => 'array',
        ];
    }
}
