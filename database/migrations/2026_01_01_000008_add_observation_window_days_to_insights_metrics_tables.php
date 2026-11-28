<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insights_metric_records', function (Blueprint $table): void {
            $table->unsignedTinyInteger('observation_window_days')->nullable();
        });

        Schema::table('insights_clarity_metrics', function (Blueprint $table): void {
            $table->unsignedTinyInteger('observation_window_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('insights_clarity_metrics', function (Blueprint $table): void {
            $table->dropColumn('observation_window_days');
        });

        Schema::table('insights_metric_records', function (Blueprint $table): void {
            $table->dropColumn('observation_window_days');
        });
    }
};
