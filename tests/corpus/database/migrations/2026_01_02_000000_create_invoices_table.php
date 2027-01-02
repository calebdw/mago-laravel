<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('invoices', static function (Blueprint $table): void {
            $table->signedOff('approved', withNote: true);
            $table->id();
            $table->foreignId('owner_id');
            $table->integer('total');
            $table->boolean('paid');
            $table->softDeletes();
        });
    }
};
