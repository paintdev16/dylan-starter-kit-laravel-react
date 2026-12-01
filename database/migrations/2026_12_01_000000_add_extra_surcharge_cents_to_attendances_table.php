<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->unsignedBigInteger('extra_surcharge_cents')->default(0)->after('consumption_cents');
        });

        Schema::table('attendance_items', function (Blueprint $table): void {
            $table->string('dish_name', 120)->nullable()->after('menu_type');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_items', function (Blueprint $table): void {
            $table->dropColumn('dish_name');
        });

        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropColumn('extra_surcharge_cents');
        });
    }
};
