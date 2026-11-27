<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_versions', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('pensioners')->default(0);
            $table->unsignedBigInteger('attendances')->default(0);
            $table->unsignedBigInteger('cash')->default(0);
        });

        DB::table('dining_versions')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('dining_versions');
    }
};
