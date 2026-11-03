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
 * A saved report, holding the definition the engine receives.
 *
 * A report without a user is global. Save one with ReportEngine::storeAs(), give it to a
 * user with withOwner(), and query through visibleTo() or ownedBy() so every user only
 * reaches their own reports and the global ones.
 *
 * @property int $id
 * @property int|string|null $user_id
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
     * The report model from cubes.database.model, this one or a model that extends it.
     *
     * @return class-string<self>
     */
    public static function modelClass(): string
    {
        $model = config('cubes.database.model') ?? self::class;

        if (! is_string($model) || ! is_a($model, self::class, true)) {
            throw CubesException::invalidReportModel(is_string($model) ? $model : get_debug_type($model));
        }

        return $model;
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
     * Give the report to the given user, so it stops being global.
     */
    public function withOwner(Model $user): static
    {
        $this->user()->associate($user)->save();

        return $this;
    }

    public function isGlobal(): bool
    {
        return $this->user_id === null;
    }

    /**
     * Only the reports of the given user.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOwnedBy(Builder $query, Model $user): void
    {
        $query->where($this->qualifyColumn('user_id'), $user->getKey());
    }

    /**
     * Only the reports without a user, which every user can reach.
     *
     * @param  Builder<static>  $query
     */
    public function scopeGlobal(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('user_id'));
    }

    /**
     * The reports the given user can reach: their own and the global ones.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, Model $user): void
    {
        $query->where(fn (Builder $query) => $query
            ->where($this->qualifyColumn('user_id'), $user->getKey())
            ->orWhereNull($this->qualifyColumn('user_id')));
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
