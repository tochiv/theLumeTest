<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Индекс по тональности. Строится параллельно с работой сервиса: ответы в это время сохраняются как обычно.
 *
 * Отдельно от поля, потому что запускать его надо позже, когда старые строки уже заполнены.
 */
return new class extends Migration
{
    /** Параллельное построение внутри транзакции Postgres не разрешает. */
    public $withinTransaction = false;

    public function up(): void
    {
        // Если прошлая попытка прервалась, от неё остался нерабочий индекс с тем же именем.
        $this->down();

        Schema::table('responses', function (Blueprint $table) {
            // Замер стоит первым: тональность всегда спрашивают внутри одного замера.
            // Индекс по одной тональности такой запрос не ускоряет, цифры в README.
            $table->index(['measurement_id', 'sentiment'])->online();
        });
    }

    public function down(): void
    {
        // Удалять индекс без блокировки Laravel не умеет, поэтому SQL.
        DB::statement('drop index concurrently if exists responses_measurement_id_sentiment_index');
    }
};
