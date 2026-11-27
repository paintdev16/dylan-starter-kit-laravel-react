<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $legacyColumns = array_values(array_intersect(['plan', 'notes'], Schema::getColumnListing('pensioners')));

        if ($legacyColumns !== []) {
            Schema::table('pensioners', function (Blueprint $table) use ($legacyColumns): void {
                $table->dropColumn($legacyColumns);
            });
        }
    }

    public function down(): void
    {
        // The base schema already excludes these legacy columns.
    }
};
