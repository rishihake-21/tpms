<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Give each academic programme its own semester count (default 8) and widen
 * semester CHECK constraints to 1..12 so 4-, 6-, 8-, and 10-semester programmes
 * (MBA, BBA, B.Tech, M.Tech, Integrated B.Tech/M.Tech) are all supported.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->unsignedSmallInteger('total_semesters')->default(8)->after('code');
        });

        DB::statement('ALTER TABLE programs ADD CONSTRAINT programs_total_semesters_check
            CHECK (total_semesters BETWEEN 1 AND 12)');

        $defaults = [
            'BTECH' => 8,
            'BBA' => 6,
            'MBA' => 4,
            'MTECH' => 4,
            'IBTECH' => 10,
            'IMTECH' => 10,
        ];

        foreach ($defaults as $code => $semesters) {
            DB::table('programs')->where('code', $code)->update(['total_semesters' => $semesters]);
        }

        DB::statement('ALTER TABLE student_master_list DROP CONSTRAINT IF EXISTS master_semester_check');
        DB::statement('ALTER TABLE student_master_list ADD CONSTRAINT master_semester_check
            CHECK (current_semester BETWEEN 1 AND 12)');

        DB::statement('ALTER TABLE students DROP CONSTRAINT IF EXISTS students_semester_check');
        DB::statement('ALTER TABLE students ADD CONSTRAINT students_semester_check
            CHECK (current_semester BETWEEN 1 AND 12)');

        DB::statement('ALTER TABLE academic_records DROP CONSTRAINT IF EXISTS academic_semester_check');
        DB::statement("ALTER TABLE academic_records ADD CONSTRAINT academic_semester_check
            CHECK ((level = 'DEGREE_SEM' AND semester BETWEEN 1 AND 12) OR (level <> 'DEGREE_SEM' AND semester IS NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE academic_records DROP CONSTRAINT IF EXISTS academic_semester_check');
        DB::statement("ALTER TABLE academic_records ADD CONSTRAINT academic_semester_check
            CHECK ((level = 'DEGREE_SEM' AND semester BETWEEN 1 AND 8) OR (level <> 'DEGREE_SEM' AND semester IS NULL))");

        DB::statement('ALTER TABLE students DROP CONSTRAINT IF EXISTS students_semester_check');
        DB::statement('ALTER TABLE students ADD CONSTRAINT students_semester_check
            CHECK (current_semester BETWEEN 1 AND 8)');

        DB::statement('ALTER TABLE student_master_list DROP CONSTRAINT IF EXISTS master_semester_check');
        DB::statement('ALTER TABLE student_master_list ADD CONSTRAINT master_semester_check
            CHECK (current_semester BETWEEN 1 AND 8)');

        DB::statement('ALTER TABLE programs DROP CONSTRAINT IF EXISTS programs_total_semesters_check');
        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn('total_semesters');
        });
    }
};
