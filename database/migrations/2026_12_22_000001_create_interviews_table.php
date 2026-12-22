<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        Schema::table('applications', function (Blueprint $table) {
            // A booking must point to the actual applicant, even on direct database writes.
            $table->unique(['id', 'student_id'], 'applications_interview_owner');
        });

        Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('student_id');
            $table->foreign(['application_id', 'student_id'])->references(['id', 'student_id'])
                ->on('applications')->restrictOnDelete();
            $table->string('round', 20);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('venue', 150);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->integer('version')->default(1);
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestampsTz();

            $table->index(['application_id', 'starts_at']);
            $table->index(['student_id', 'ends_at']);
        });

        // Half-open ranges allow adjacent interviews. Exclusions also protect concurrent writes.
        DB::statement(<<<'SQL'
            ALTER TABLE interviews
              ADD COLUMN venue_key text GENERATED ALWAYS AS
                (lower(btrim(regexp_replace(venue, '[[:space:]]+', ' ', 'g')))) STORED,
              ADD CONSTRAINT interview_venue_present CHECK (venue_key <> ''),
              ADD CONSTRAINT interview_round_valid CHECK (round IN ('APTITUDE', 'TECHNICAL', 'HR')),
              ADD CONSTRAINT interview_time_valid CHECK (starts_at < ends_at),
              ADD CONSTRAINT interview_cancellation_complete CHECK
                (num_nonnulls(cancelled_at, cancelled_by, cancellation_reason) IN (0, 3)),
              ADD CONSTRAINT interview_student_overlap EXCLUDE USING gist
                (student_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (cancelled_at IS NULL),
              ADD CONSTRAINT interview_venue_overlap EXCLUDE USING gist
                (venue_key WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (cancelled_at IS NULL)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('interviews');
        Schema::table('applications', function (Blueprint $table) {
            $table->dropUnique('applications_interview_owner');
        });
        // Other tables may also use btree_gist.
    }
};
