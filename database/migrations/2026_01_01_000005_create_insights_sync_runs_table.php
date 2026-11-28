<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insights_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('provider_instance_id');
            $table->string('status', 32);
            $table->dateTime('requested_start')->nullable();
            $table->dateTime('requested_end')->nullable();
            $table->dateTime('collected_start')->nullable();
            $table->dateTime('collected_end')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->unsignedInteger('api_requests')->default(0);
            $table->unsignedInteger('records_processed')->default(0);
            $table->unsignedInteger('records_created')->default(0);
            $table->unsignedInteger('records_updated')->default(0);
            $table->unsignedInteger('retry_count')->default(0);
            $table->string('error_code', 100)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->foreign('provider_instance_id')
                ->references('id')
                ->on('insights_provider_instances')
                ->onDelete('cascade');

            $table->index(
                ['provider_instance_id', 'status', 'started_at'],
                'insights_sync_runs_provider_status_started_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insights_sync_runs');
    }
};
