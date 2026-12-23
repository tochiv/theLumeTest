<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // Один и тот же ключ означает тот же самый замер, поэтому повторный запуск не создаст новый.
            $table->string('key', 100);
            $table->timestamps();

            $table->unique(['project_id', 'key']);
        });

        Schema::create('provider_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('measurement_id')->constrained()->cascadeOnDelete();
            // Индекс нужен удалению проекта: без него база искала бы запросы каждого промпта по всей таблице.
            $table->foreignId('prompt_id')->index()->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('status', 16)->default('pending');
            // pending: не выдавать раньше; queued и processing: если не успели к этому времени, выдать снова.
            $table->timestamp('available_at')->useCurrent();
            $table->unsignedSmallInteger('error_count')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('finished_at')->nullable();

            // Главная защита от дублей: один вопрос одному провайдеру в рамках замера.
            $table->unique(['measurement_id', 'prompt_id', 'provider']);
        });

        // Диспетчер ищет только незаконченные строки. Готовых со временем будут миллионы, в индекс они не попадают.
        DB::statement(<<<'SQL'
            CREATE INDEX provider_requests_unfinished_index
            ON provider_requests (provider, status, available_at, id)
            WHERE status IN ('pending', 'queued', 'processing')
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_requests');
        Schema::dropIfExists('measurements');
    }
};
