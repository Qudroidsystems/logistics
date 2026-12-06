<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * French was taken out again. If the earlier language migrations already ran here, this removes the French FAQ
 * answers and the two language columns; on a database where they never ran it does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('faq_entries', 'locale')) {
            DB::table('faq_entries')->where('locale', 'fr')->delete();
            Schema::table('faq_entries', fn (Blueprint $t) => $t->dropColumn('locale'));
        }
        if (Schema::hasColumn('users', 'locale')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('locale'));
        }
        DB::table('migrations')->whereIn('migration', ['2026_12_20_120000_add_locale_to_users', '2026_12_20_120100_add_locale_to_faq_entries'])->delete();
    }

    public function down(): void
    {
    }
};
