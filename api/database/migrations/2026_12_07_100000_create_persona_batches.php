<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A record of each bulk creation of automated profiles started from the
 * dashboard, so a run of thousands can happen in the background while the
 * owner watches its progress and sees past runs.
 *
 * A batch with no network builds the shared pool every network sees; a
 * batch with a network builds that network's own profiles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persona_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('requested');
            $table->unsignedInteger('created')->default(0);
            // queued, running, done, failed
            $table->string('status', 12)->default('queued');
            $table->string('name_style', 8)->default('person');
            $table->jsonb('topics')->nullable();
            $table->jsonb('languages')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['network_id', 'id']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Only the platform owner reads these, through the dashboard API, which
        // runs with no network scope; a member must never see them.
        $rule = '(app_network_scope() IS NULL)';
        DB::statement('ALTER TABLE persona_batches ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE persona_batches FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY platform_only ON persona_batches USING {$rule} WITH CHECK {$rule}");
    }

    public function down(): void
    {
        Schema::dropIfExists('persona_batches');
    }
};
