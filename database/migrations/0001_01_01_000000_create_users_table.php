<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('password');
            $table->rememberToken();
            // Precision 3 gives datetime2 on SQL Server, which parses dates independently of the login language.
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
