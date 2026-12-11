<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booth_sessions', function (Blueprint $table): void {
            $table->id();
            $table->char('code', 12)->unique();
            $table->string('photo_path');
            $table->string('video_path')->nullable();
            $table->unsignedTinyInteger('photo_mode');
            $table->foreignId('frame_id')->nullable()->constrained('frames')->nullOnDelete();
            $table->string('device_id', 50)->nullable();
            $table->dateTime('expires_at')->index();
            $table->unsignedInteger('photo_downloads')->default(0);
            $table->unsignedInteger('video_downloads')->default(0);
            $table->unsignedInteger('print_count')->default(0);
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booth_sessions');
    }
};
