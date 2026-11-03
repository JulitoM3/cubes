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
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists((new Report)->getTable());
    }
};
