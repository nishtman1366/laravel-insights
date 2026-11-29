<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insights_clarity_metrics', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('provider_instance_id');
            $table->string('metric_key', 100);
            $table->string('dimension_type', 50)->default('overall');
            $table->string('dimension_key', 1024)->default('overall');
            $table->decimal('metric_value', 20, 6);
            $table->string('unit', 32)->nullable();
            $table->dateTime('period_start');
            $table->dateTime('period_end');
            $table->string('granularity', 20);
            $table->dateTime('collected_at');
            $table->char('record_hash', 64);
            $table->text('details')->nullable();
            $table->timestamps();

            $table->foreign('provider_instance_id')
                ->references('id')
                ->on('insights_provider_instances')
                ->onDelete('cascade');

            $table->unique(
                ['provider_instance_id', 'record_hash'],
                'insights_clarity_metrics_provider_record_unique',
            );
            $table->index(
                ['provider_instance_id', 'metric_key', 'period_start'],
                'insights_clarity_metrics_provider_metric_period_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insights_clarity_metrics');
    }
};
