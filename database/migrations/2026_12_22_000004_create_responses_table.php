<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('responses', function (Blueprint $table) {
            $table->id();
            // unique: на один запрос не больше одного ответа.
            $table->foreignId('provider_request_id')->unique()->constrained()->cascadeOnDelete();
            // Повторяем замер и провайдера здесь, чтобы отчёт не соединял большие таблицы.
            $table->foreignId('measurement_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            // Модель в настройках могут сменить, а сравнивать замеры нужно честно.
            $table->string('model');
            $table->text('text');
            // Страницы, которые провайдер назвал отдельно от текста. Домены из них попадут в response_sources при разборе.
            $table->jsonb('sources')->default('[]');
            $table->boolean('brand_mentioned')->nullable();
            $table->timestamp('parsed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['measurement_id', 'provider']);
        });

        Schema::create('response_competitors', function (Blueprint $table) {
            $table->foreignId('response_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competitor_id')->constrained()->cascadeOnDelete();

            $table->primary(['response_id', 'competitor_id']);
        });

        Schema::create('response_sources', function (Blueprint $table) {
            $table->foreignId('response_id')->constrained()->cascadeOnDelete();
            $table->string('domain');

            $table->primary(['response_id', 'domain']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('response_sources');
        Schema::dropIfExists('response_competitors');
        Schema::dropIfExists('responses');
    }
};
