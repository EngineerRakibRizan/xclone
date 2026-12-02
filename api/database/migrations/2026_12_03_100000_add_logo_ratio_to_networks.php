<?php

use App\Networks\LogoInspector;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Remember each logo's shape (width divided by height), so a wide wordmark
 * is shown whole instead of being cropped into a square tile, and whether it
 * needs a plate behind it to stay readable (a white logo on a white page).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('networks', function (Blueprint $table) {
            $table->decimal('logo_ratio', 6, 3)->nullable();
            $table->string('logo_plate', 8)->default('none');
        });

        // Logos uploaded before this column existed.
        foreach (DB::table('networks')->whereNotNull('logo_path')->get(['id', 'logo_path']) as $network) {
            try {
                $path = Storage::disk('public')->path($network->logo_path);

                DB::table('networks')->where('id', $network->id)->update([
                    'logo_ratio' => LogoInspector::ratio($path),
                    'logo_plate' => LogoInspector::suggestedPlate($path),
                ]);
            } catch (Throwable) {
                // A missing file leaves the defaults in place.
            }
        }
    }

    public function down(): void
    {
        Schema::table('networks', function (Blueprint $table) {
            $table->dropColumn(['logo_ratio', 'logo_plate']);
        });
    }
};
