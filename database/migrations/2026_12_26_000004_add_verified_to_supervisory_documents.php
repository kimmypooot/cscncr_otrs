<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supervisory_documents', function (Blueprint $table) {
            $table->string('verified_by', 128)->nullable();
            $table->dateTime('verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('supervisory_documents', fn (Blueprint $table) => $table->dropColumn(['verified_by', 'verified_at']));
    }
};
