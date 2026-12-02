<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'game_id']);
        });

        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_score_check CHECK (score >= 1 AND score <= 10)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reviews DROP CHECK reviews_score_check');
        Schema::dropIfExists('reviews');
    }
};
