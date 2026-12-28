<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drive_shares', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->foreignId('drive_id')->constrained('placement_drives')->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('recipient', 254);
            $table->char('token_hash', 64)->unique();
            $table->boolean('include_resumes')->default(false);
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->char('code_hash', 64)->nullable();
            $table->timestampTz('code_sent_at')->nullable();
            $table->smallInteger('attempts')->default(0);
            $table->timestampsTz();
            $table->index(['drive_id', 'expires_at']);
        });

        Schema::create('drive_resume_reviews', function (Blueprint $table) {
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at');
            $table->primary(['application_id','document_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_resume_reviews');
        Schema::dropIfExists('drive_shares');
    }
};
