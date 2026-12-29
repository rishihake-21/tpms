<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE users DROP CONSTRAINT users_role_check;
ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('student','tp_coordinator','tpo','system_admin','hod','recruiter','trainer'));

CREATE TABLE job_proposals (
    id bigserial PRIMARY KEY, company_id bigint NOT NULL REFERENCES companies,
    submitted_by bigint NOT NULL REFERENCES users, details jsonb NOT NULL,
    status text NOT NULL DEFAULT 'Pending' CHECK(status IN ('Pending','Approved','Returned')),
    feedback text, reviewed_by bigint REFERENCES users, drive_id bigint UNIQUE REFERENCES placement_drives,
    created_at timestamptz NOT NULL, updated_at timestamptz NOT NULL
);
CREATE INDEX proposals_company ON job_proposals(company_id,id);
CREATE TABLE hiring_rounds (
    id bigserial PRIMARY KEY, drive_id bigint NOT NULL REFERENCES placement_drives,
    title varchar(100) NOT NULL, position integer NOT NULL CHECK(position>0),
    UNIQUE(drive_id,position), UNIQUE(drive_id,title)
);
CREATE TABLE round_results (
    round_id bigint NOT NULL REFERENCES hiring_rounds, application_id bigint NOT NULL REFERENCES applications,
    evaluator_id bigint NOT NULL REFERENCES users, score smallint NOT NULL CHECK(score BETWEEN 0 AND 100),
    verdict text NOT NULL CHECK(verdict IN ('Pass','Hold','Fail')), notes text,
    updated_at timestamptz NOT NULL, PRIMARY KEY(round_id,application_id)
);
ALTER TABLE applications ADD COLUMN recommended_by bigint REFERENCES users;
ALTER TABLE placements ADD COLUMN accepted_at timestamptz;

CREATE TABLE training_batches (
    id bigserial PRIMARY KEY, title varchar(140) NOT NULL, skill varchar(90) NOT NULL,
    trainer_id bigint NOT NULL REFERENCES users, department_id bigint NOT NULL REFERENCES departments,
    graduation_year smallint NOT NULL, target smallint NOT NULL CHECK(target BETWEEN 1 AND 100),
    created_at timestamptz NOT NULL, updated_at timestamptz NOT NULL
);
CREATE INDEX training_trainer ON training_batches(trainer_id);
CREATE TABLE training_members (
    batch_id bigint NOT NULL REFERENCES training_batches, student_id bigint NOT NULL REFERENCES students,
    PRIMARY KEY(batch_id,student_id)
);
CREATE INDEX training_student ON training_members(student_id);
CREATE TABLE training_sessions (
    id bigserial PRIMARY KEY, batch_id bigint NOT NULL REFERENCES training_batches,
    title varchar(120) NOT NULL, starts_at timestamptz NOT NULL, venue varchar(150) NOT NULL,
    kind text NOT NULL CHECK(kind IN ('Workshop','Assessment','Mock interview')),
    UNIQUE(batch_id, starts_at)
);
CREATE TABLE training_results (
    session_id bigint NOT NULL REFERENCES training_sessions, student_id bigint NOT NULL REFERENCES students,
    present boolean NOT NULL, score smallint CHECK(score BETWEEN 0 AND 100),
    feedback text, updated_at timestamptz NOT NULL, recorded_by bigint NOT NULL REFERENCES users,
    PRIMARY KEY(session_id,student_id), CHECK(present OR score IS NULL)
);
SQL);
    }

    public function down(): void
    {
        // Never silently demote existing staff or leave accounts with an invalid role.
        if (DB::table('users')->where('role', 'trainer')->exists()) {
            throw new RuntimeException('Reassign trainer accounts before rolling back training.');
        }
        DB::unprepared(<<<'SQL'
DROP TABLE training_results, training_sessions, training_members, training_batches, round_results, hiring_rounds, job_proposals;
ALTER TABLE applications DROP COLUMN recommended_by;
ALTER TABLE placements DROP COLUMN accepted_at;
ALTER TABLE users DROP CONSTRAINT users_role_check;
ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('student','tp_coordinator','tpo','system_admin','hod','recruiter'));
SQL);
    }
};
