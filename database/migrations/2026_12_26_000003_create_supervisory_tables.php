<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New tables only: `trainings` and `participants` belong to the legacy app. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supervisory_courses', function (Blueprint $table) {
            $table->id();
            // The training's name, so every run of the course counts.
            $table->string('name', 254)->unique();
            $table->timestamps();
        });

        Schema::create('supervisory_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id')->unique();
            $table->string('file_path', 1000);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supervisory_documents');
        Schema::dropIfExists('supervisory_courses');
    }
};
