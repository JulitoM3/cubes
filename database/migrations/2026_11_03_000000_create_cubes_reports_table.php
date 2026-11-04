<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Julitom3\Cubes\ReportEngine\Models\Report;

return new class extends Migration
{
    public function up(): void
    {
        $userModel = Report::userModel();

        Schema::create((new Report)->getTable(), function (Blueprint $table) use ($userModel): void {
            $table->id();
            $table->foreignIdFor($userModel, 'user_id')->nullable()->constrained((new $userModel)->getTable())->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('definition');
            $table->char('definition_hash', 64);
            $table->timestamps();

            // Global reports have no user_id, and a unique index allows repeated nulls, so the engine checks those.
            $table->unique(['user_id', 'definition_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists((new Report)->getTable());
    }
};
