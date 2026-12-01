<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pensioners', function (Blueprint $table): void {
            $table->index(['active', 'search_name', 'id'], 'pensioners_active_search_name_id_index');
            $table->index(['fingerprint_enrolled', 'search_name', 'id'], 'pensioners_fingerprint_search_name_id_index');
        });

        Schema::table('attendance_items', function (Blueprint $table): void {
            $table->index(['attendance_id', 'meal', 'menu_type'], 'attendance_items_attendance_meal_menu_index');
        });
    }

    public function down(): void
    {
        Schema::table('pensioners', function (Blueprint $table): void {
            $table->dropIndex('pensioners_active_search_name_id_index');
            $table->dropIndex('pensioners_fingerprint_search_name_id_index');
        });

        Schema::table('attendance_items', function (Blueprint $table): void {
            $table->dropIndex('attendance_items_attendance_meal_menu_index');
        });
    }
};
