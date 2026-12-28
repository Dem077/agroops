<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('department')->nullable()->index());
        foreach (['production', 'operations', 'sales'] as $department) {
            DB::table('users')->where('role', $department)->update(['role' => 'hod', 'department' => $department]);
        }
        Schema::create('department_comments', function (Blueprint $table) {
            $table->id();
            $table->string('department')->index();
            $table->date('board_date')->index();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('body');
            $table->uuid('client_token');
            $table->timestamps();
            $table->unique(['user_id', 'client_token']);
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('department_comments');
        foreach (['production', 'operations', 'sales'] as $department) {
            DB::table('users')->where('role', 'hod')->where('department', $department)->update(['role' => $department]);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('department'));
    }
};
