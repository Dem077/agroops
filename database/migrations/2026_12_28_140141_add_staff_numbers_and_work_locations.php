<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('staff_number', 20)->nullable()->unique());
        Schema::table('staff_members', function (Blueprint $table) {
            $table->string('staff_number', 20)->nullable()->unique();
            $table->string('work_location', 150)->nullable();
            $table->boolean('on_daily_board')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('staff_members', fn (Blueprint $table) => $table->dropColumn(['staff_number', 'work_location', 'on_daily_board']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('staff_number'));
    }
};
