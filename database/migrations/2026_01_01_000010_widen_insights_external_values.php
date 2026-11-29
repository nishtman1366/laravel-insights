<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insights_provider_instances', function (Blueprint $table): void {
            $table->string('external_identifier', 1024)->nullable()->change();
            $table->string('host', 1024)->nullable()->change();
        });

        Schema::table('insights_metric_records', function (Blueprint $table): void {
            $table->string('dimension_key', 1024)->default('overall')->change();
            $table->string('dimension_label', 1024)->nullable()->change();
        });

        Schema::table('insights_clarity_metrics', function (Blueprint $table): void {
            $table->string('dimension_key', 1024)->default('overall')->change();
        });

        Schema::table('insights_posthog_metrics', function (Blueprint $table): void {
            $table->string('dimension_key', 1024)->default('overall')->change();
        });
    }

    public function down(): void
    {
        Schema::table('insights_posthog_metrics', function (Blueprint $table): void {
            $table->string('dimension_key', 191)->default('overall')->change();
        });

        Schema::table('insights_clarity_metrics', function (Blueprint $table): void {
            $table->string('dimension_key', 191)->default('overall')->change();
        });

        Schema::table('insights_metric_records', function (Blueprint $table): void {
            $table->string('dimension_key', 191)->default('overall')->change();
            $table->string('dimension_label', 191)->nullable()->change();
        });

        Schema::table('insights_provider_instances', function (Blueprint $table): void {
            $table->string('external_identifier', 191)->nullable()->change();
            $table->string('host', 191)->nullable()->change();
        });
    }
};
