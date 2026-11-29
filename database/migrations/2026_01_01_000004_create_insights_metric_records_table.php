<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insights_metric_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('website_id');
            $table->unsignedBigInteger('provider_instance_id');
            $table->unsignedBigInteger('page_id')->nullable();
            $table->string('metric_key', 100);
            $table->string('dimension_type', 50)->default('overall');
            $table->string('dimension_key', 1024)->default('overall');
            $table->string('dimension_label', 1024)->nullable();
            $table->string('scope_key', 191)->default('global');
            $table->decimal('metric_value', 20, 6);
            $table->string('unit', 32)->nullable();
            $table->dateTime('period_start');
            $table->dateTime('period_end');
            $table->string('granularity', 20);
            $table->dateTime('collected_at');
            $table->char('record_hash', 64);
            $table->timestamps();

            $table->foreign('website_id')
                ->references('id')
                ->on('insights_websites')
                ->onDelete('cascade');
            $table->foreign('provider_instance_id')
                ->references('id')
                ->on('insights_provider_instances')
                ->onDelete('cascade');
            $table->foreign('page_id')
                ->references('id')
                ->on('insights_pages')
                ->nullOnDelete();

            $table->unique(
                ['provider_instance_id', 'record_hash'],
                'insights_metric_records_provider_record_unique',
            );
            $table->index(
                ['website_id', 'metric_key', 'period_start'],
                'insights_metric_records_website_metric_period_index',
            );
            $table->index(
                ['provider_instance_id', 'period_start', 'period_end'],
                'insights_metric_records_provider_period_index',
            );
            $table->index(
                ['page_id', 'metric_key', 'period_start'],
                'insights_metric_records_page_metric_period_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insights_metric_records');
    }
};
