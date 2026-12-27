<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New table only. No foreign keys: `trainings` and `participants` belong to the legacy app. */
return new class extends Migration
{
    public function up(): void
    {
        // A row means the camera was on that day.
        Schema::create('camera_checks', function (Blueprint $table) {
            $table->unsignedBigInteger('training_id');
            $table->unsignedBigInteger('participant_id');
            $table->unsignedTinyInteger('day');
            $table->string('checked_by', 128);
            $table->timestamp('created_at');
            $table->primary(['training_id', 'participant_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_checks');
    }
};
