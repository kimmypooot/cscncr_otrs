<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** New table only: one row for each day, and no personal data. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('visits')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }
};
