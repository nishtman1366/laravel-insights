<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insights_provider_instances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('website_id');
            $table->string('provider', 64);
            $table->string('identifier', 100);
            $table->string('external_identifier', 1024)->nullable();
            $table->string('host', 1024)->nullable();
            $table->boolean('enabled')->default(true);
            $table->dateTime('last_successful_sync_at')->nullable();
            $table->timestamps();

            $table->foreign('website_id')
                ->references('id')
                ->on('insights_websites')
                ->onDelete('cascade');

            $table->unique(
                ['website_id', 'provider', 'identifier'],
                'insights_provider_instances_website_provider_identifier_unique',
            );
            $table->index(
                ['provider', 'enabled'],
                'insights_provider_instances_provider_enabled_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insights_provider_instances');
    }
};
