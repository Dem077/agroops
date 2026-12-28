<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->unique();
            $table->string('role')->index();
        });
        Schema::create('department_boards', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('department');
            $table->json('data');
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['date', 'department']);
        });
        Schema::create('board_metadata', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('site')->default('');
            $table->string('duty_lead')->default('');
            $table->json('legacy_handovers')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->string('department')->index();
            $table->string('name');
            $table->string('normalized_name');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['department', 'normalized_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_members');
        Schema::dropIfExists('board_metadata');
        Schema::dropIfExists('department_boards');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['username', 'role']));
    }
};
