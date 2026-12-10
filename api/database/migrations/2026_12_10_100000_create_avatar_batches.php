<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One run of making profile pictures for automated profiles, started from
 * the dashboard, with its progress and what it cost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avatar_batches', function (Blueprint $table) {
            $table->id();
            // How many pictures were asked for, and how it went.
            $table->unsignedInteger('requested');
            $table->unsignedInteger('made')->default(0);
            $table->unsignedInteger('failed')->default(0);
            // queued, running, done, failed, stopped
            $table->string('status', 12)->default('queued');
            $table->decimal('cost_usd', 10, 4)->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avatar_batches');
    }
};
