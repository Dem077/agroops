<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voice_calls', function (Blueprint $table): void {
            $table->string('call_type')->default('voice');
            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
        });
        Schema::table('call_signals', fn (Blueprint $table) => $table->string('type')->default('candidate'));
        DB::table('voice_calls')->where('status', 'active')->update(['status' => 'accepted']);
        DB::table('voice_calls')->where('status', 'declined')->update(['status' => 'rejected']);
    }

    public function down(): void
    {
        DB::table('voice_calls')->where('status', 'accepted')->update(['status' => 'active']);
        DB::table('voice_calls')->where('status', 'rejected')->update(['status' => 'declined']);
        Schema::table('voice_calls', fn (Blueprint $table) => $table->dropColumn(['call_type', 'initiated_at', 'answered_at', 'ended_at', 'duration_seconds']));
        Schema::table('call_signals', fn (Blueprint $table) => $table->dropColumn('type'));
    }
};
