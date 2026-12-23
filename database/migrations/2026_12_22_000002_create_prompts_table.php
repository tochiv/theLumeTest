<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prompt_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('status', 16)->default('pending');
            $table->unsignedInteger('rows_read')->default(0);
            $table->unsignedInteger('rows_added')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });

        Schema::create('prompts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->text('text');
            // Уникален хеш, а не текст: длинный текст не поместится в запись индекса.
            $table->char('text_hash', 64);
            // Бренд назван в самом вопросе. Такие ответы в отчёте считаем отдельно.
            $table->boolean('names_brand')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['project_id', 'text_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prompts');
        Schema::dropIfExists('prompt_imports');
    }
};
