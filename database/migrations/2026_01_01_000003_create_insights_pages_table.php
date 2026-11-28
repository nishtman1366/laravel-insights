<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insights_pages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('website_id');
            $table->text('canonical_url');
            $table->char('url_hash', 64);
            $table->string('title', 191)->nullable();
            $table->dateTime('normalized_at')->nullable();
            $table->timestamps();

            $table->foreign('website_id')
                ->references('id')
                ->on('insights_websites')
                ->onDelete('cascade');

            $table->unique(
                ['website_id', 'url_hash'],
                'insights_pages_website_url_hash_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insights_pages');
    }
};
