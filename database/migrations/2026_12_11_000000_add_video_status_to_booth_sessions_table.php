<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booth_sessions', function (Blueprint $table): void {
            $table->string('video_status', 10)->default('none')->after('video_path')->index();
        });
    }

    public function down(): void
    {
        Schema::table('booth_sessions', function (Blueprint $table): void {
            $table->dropIndex(['video_status']);
            $table->dropColumn('video_status');
        });
    }
};
