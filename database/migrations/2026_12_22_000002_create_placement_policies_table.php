<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('placement_policies', function (Blueprint $table) {
            $table->smallInteger('id')->primary();
            $table->string('mode', 24);
            $table->smallInteger('min_increase_percent')->nullable();
            $table->jsonb('dream_company_ids');
            $table->integer('version');
            $table->timestampsTz();
        });

        // A single atomic campus-wide configuration, including its exception list.
        DB::statement(<<<'SQL'
            ALTER TABLE placement_policies
              ADD CONSTRAINT placement_policy_singleton CHECK (id = 1 AND version > 0),
              ADD CONSTRAINT placement_policy_companies CHECK (jsonb_typeof(dream_company_ids) = 'array'),
              ADD CONSTRAINT placement_policy_increase CHECK (min_increase_percent BETWEEN 1 AND 1000),
              ADD CONSTRAINT placement_policy_rules CHECK (
                (mode IN ('DRIVE_ONLY', 'ONE_OFFER') AND min_increase_percent IS NULL AND dream_company_ids = '[]'::jsonb)
                OR (mode = 'SECOND_OFFER' AND (min_increase_percent IS NOT NULL OR jsonb_array_length(dream_company_ids) > 0))
              )
            SQL);

        DB::table('placement_policies')->insert([
            'id' => 1, 'mode' => 'DRIVE_ONLY', 'dream_company_ids' => '[]', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('placement_policies');
    }
};
