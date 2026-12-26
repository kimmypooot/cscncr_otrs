<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New tables only. No foreign keys: `trainings` and `participants` belong to the legacy app. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('speakers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160)->unique();
            $table->string('position', 160)->nullable();
            $table->string('organization', 160)->nullable();
            $table->boolean('active')->default(true);
            $table->string('created_by', 128);
            $table->timestamps();
        });

        Schema::create('training_speakers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('training_id');
            $table->unsignedBigInteger('speaker_id')->index();
            $table->string('topic', 255)->nullable();
            // Training days as numbers, [1, 2]. The dates may move.
            $table->json('days');
            $table->timestamps();
            $table->unique(['training_id', 'speaker_id']);
        });

        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('training_id')->index();
            $table->unsignedTinyInteger('day');
            $table->text('learned')->nullable();
            $table->text('liked_most')->nullable();
            $table->text('needs_improvement')->nullable();
            $table->text('suggestions')->nullable();
            $table->timestamps();
            $table->unique(['participant_id', 'training_id', 'day']);
        });

        Schema::create('speaker_ratings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('evaluation_id');
            $table->unsignedBigInteger('speaker_id')->index();
            $table->unsignedTinyInteger('knowledge');
            $table->unsignedTinyInteger('interaction');
            $table->unsignedTinyInteger('engagement');
            $table->unsignedTinyInteger('pace');
            $table->text('comments')->nullable();
            $table->unique(['evaluation_id', 'speaker_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('speaker_ratings');
        Schema::dropIfExists('evaluations');
        Schema::dropIfExists('training_speakers');
        Schema::dropIfExists('speakers');
    }
};
