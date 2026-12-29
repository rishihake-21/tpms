<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE graduate_outcomes (
    student_id bigint PRIMARY KEY REFERENCES students, destination varchar(64) NOT NULL,
    organization varchar(150), updated_at timestamptz NOT NULL
);
CREATE TABLE internship_updates (
    id bigserial PRIMARY KEY, experience_id bigint NOT NULL REFERENCES experiences,
    progress text NOT NULL, created_at timestamptz NOT NULL,
    feedback text, reviewed_by bigint REFERENCES users, reviewed_at timestamptz
);
CREATE INDEX internship_experience ON internship_updates(experience_id,id);
CREATE TABLE company_interactions (
    id bigserial PRIMARY KEY, company_id bigint NOT NULL REFERENCES companies, owner_id bigint NOT NULL REFERENCES users,
    summary text NOT NULL, follow_up date, completed_at timestamptz, created_at timestamptz NOT NULL
);
CREATE INDEX interactions_due ON company_interactions(follow_up) WHERE completed_at IS NULL;
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE company_interactions, internship_updates, graduate_outcomes');
    }
};
