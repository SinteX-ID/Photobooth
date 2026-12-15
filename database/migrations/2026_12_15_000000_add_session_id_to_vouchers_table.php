<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table): void {
            // Set when a redeemed voucher token is turned into a session. The
            // upload claims it with "WHERE session_id IS NULL", which makes the
            // short-lived token single-use without an extra nonce table. Plain
            // indexed column (no FK) because SQLite cannot add a foreign key to
            // an existing table without a rebuild, and a dangling id after a
            // prune is harmless: tokens expire long before that.
            $table->unsignedBigInteger('session_id')->nullable()->after('used_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table): void {
            $table->dropIndex(['session_id']);
            $table->dropColumn('session_id');
        });
    }
};
