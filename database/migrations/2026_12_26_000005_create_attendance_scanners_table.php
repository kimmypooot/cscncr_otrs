<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New table only. No foreign keys: `trainings` and `users_cscncr` belong to the legacy app. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_scanners', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('training_id')->index();
            $table->string('token', 40)->unique();
            $table->string('code_hash');
            $table->string('label', 60)->nullable();
            $table->boolean('practice')->default(false);
            $table->unsignedBigInteger('created_by');
            $table->dateTime('expires_at');
            $table->dateTime('turned_off_at')->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_scanners');
    }
};
