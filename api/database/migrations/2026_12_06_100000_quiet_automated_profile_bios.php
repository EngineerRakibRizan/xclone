<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Automated profiles are now identified by the mark beside the name and the
 * line on the profile, not by wording inside the bio. Bios written before
 * this ended with "AI account."; that sentence is taken out of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("update users set bio = trim(replace(bio, ' AI account.', '')) where is_ai and bio like '% AI account.%'");
    }

    public function down(): void
    {
        // The sentence is not put back.
    }
};
