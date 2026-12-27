<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Whoever reserved the slot for them, for an agency's group. Null on a waitlist.
        Schema::table('slot_requests', function (Blueprint $table) {
            $table->string('invited_by', 191)->nullable()->index();
            $table->string('inviter_name', 255)->nullable();
            $table->string('inviter_agency', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('slot_requests', function (Blueprint $table) {
            $table->dropIndex(['invited_by']);
            $table->dropColumn(['invited_by', 'inviter_name', 'inviter_agency']);
        });
    }
};
