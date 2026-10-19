<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_notices', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(false);
            $table->text('text')->nullable();
            $table->timestamps();
        });

        DB::table('home_notices')->insert([
            'is_active' => false,
            'text' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('home_notices');
    }
};
