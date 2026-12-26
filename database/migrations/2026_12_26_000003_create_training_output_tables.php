<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New tables only. No foreign keys: `trainings` and `participants` belong to the legacy app. */
return new class extends Migration
{
    public function up(): void
    {
        // A row means the training collects outputs.
        Schema::create('output_trainings', function (Blueprint $table) {
            $table->unsignedBigInteger('training_id')->primary();
            $table->string('created_by', 128);
            $table->timestamp('created_at');
        });

        // One row per file handed in. participants.dayN_file says which one is current.
        Schema::create('training_outputs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id')->index();
            $table->unsignedBigInteger('training_id')->index();
            $table->unsignedTinyInteger('day');
            $table->string('file_path', 1024);
            $table->string('original_name', 254);
            $table->string('status', 16);
            $table->text('remark')->nullable();
            $table->string('reviewed_by', 128)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_outputs');
        Schema::dropIfExists('output_trainings');
    }
};
