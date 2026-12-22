<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_drives', function (Blueprint $table) {
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('drive_id')->constrained('placement_drives')->cascadeOnDelete();
            $table->primary(['student_id', 'drive_id']);
            $table->index('drive_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_drives');
    }
};
