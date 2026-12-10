<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's own library of profile pictures. Each picture is given to one
 * automated profile at random and never to two, so no two profiles share a
 * face. When that profile is deleted the picture goes back into the library.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avatar_photos', function (Blueprint $table) {
            $table->id();
            // f: a woman's face, m: a man's face, other: anything that is not a face
            $table->string('kind', 5);
            $table->string('path');
            // The profile using it, if any.
            $table->unsignedBigInteger('user_id')->nullable()->unique();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['kind', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avatar_photos');
    }
};
