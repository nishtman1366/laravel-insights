<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insights_sync_runs', function (Blueprint $table): void {
            $table->char('request_signature', 64)->nullable();
            $table->unsignedTinyInteger('request_num_of_days')->nullable();
            $table->text('request_dimensions')->nullable();

            $table->index(
                ['provider_instance_id', 'request_signature', 'status'],
                'insights_sync_runs_provider_request_status_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('insights_sync_runs', function (Blueprint $table): void {
            $table->dropIndex('insights_sync_runs_provider_request_status_index');
            $table->dropColumn([
                'request_signature',
                'request_num_of_days',
                'request_dimensions',
            ]);
        });
    }
};
