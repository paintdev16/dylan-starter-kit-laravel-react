<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('cash_sessions', 'notes')) {
            Schema::table('cash_sessions', function (Blueprint $table): void {
                $table->dropColumn('notes');
            });
        }
    }

    public function down(): void
    {
        // The base schema already excludes this legacy column.
    }
};
