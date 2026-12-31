<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('must_change_password')->default(false));
        foreach (DB::table('users')->select(['id', 'username', 'staff_number', 'password'])->cursor() as $user) {
            $password = $user->staff_number ? config('warehouse.staff_initial_password') : config('warehouse.passwords.'.$user->username);
            if (is_string($password) && strlen($password) >= 8 && Hash::check($password, $user->password)) {
                DB::table('users')->where('id', $user->id)->update(['must_change_password' => true]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('must_change_password'));
    }
};
