<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->enum('role', ['admin', 'member']);
            $table->string('status');
            $table->json('settings');
            $table->string('secret');
            $table->integer('documented');
            $table->boolean('dropped');
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', static function (Blueprint $table): void {
            $table->dropColumn('dropped');
        });

        Schema::create('posts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('title');
            $table->timestamps();
        });
    }
};
