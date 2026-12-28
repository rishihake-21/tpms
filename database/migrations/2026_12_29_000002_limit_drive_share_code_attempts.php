<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drive_shares', function (Blueprint $table) {
            $table->smallInteger('failed_total')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('drive_shares', function (Blueprint $table) {
            $table->dropColumn('failed_total');
        });
    }
};
