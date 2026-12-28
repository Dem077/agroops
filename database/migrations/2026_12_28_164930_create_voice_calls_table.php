<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_calls', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('caller_id')->constrained('users');
            $table->foreignId('callee_id')->constrained('users');
            $table->string('status')->default('ringing');
            $table->jsonb('offer')->nullable();
            $table->jsonb('answer')->nullable();
            $table->timestamp('caller_seen_at');
            $table->timestamp('callee_seen_at')->nullable();
            $table->timestamps();
            $table->index(['caller_id', 'status']);
            $table->index(['callee_id', 'status']);
        });
        Schema::create('call_signals', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('voice_call_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->jsonb('payload');
            $table->index(['voice_call_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_signals');
        Schema::dropIfExists('voice_calls');
    }
};
