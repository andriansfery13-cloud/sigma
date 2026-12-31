<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->timestamps();
        });
        Schema::create('memberships', function (Blueprint $t) {
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->primary(['organization_id', 'user_id']);
        });
        Schema::create('records', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->foreignId('organization_id')->constrained();
            $t->string('kind', 32);
            $t->string('status', 32);
            $t->string('account')->nullable();
            $t->json('data');
            $t->timestamp('due')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'kind', 'created_at']);
            $t->index(['kind', 'status', 'due']);
        });
    }

    public function down(): void
    {
        foreach (['records', 'memberships', 'organizations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
