<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What HRD adds to a special event's public page. The rest comes from `trainings`,
        // which the old OTRS shares, so nothing is added there.
        Schema::create('event_pages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('training_id')->unique();
            $table->string('poster', 255)->nullable();
            $table->string('poster_alt', 300)->nullable();
            // [{day, time, title}], in the order shown.
            $table->json('programme');
            $table->boolean('show_experts');
            $table->string('updated_by', 128);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_pages');
    }
};
