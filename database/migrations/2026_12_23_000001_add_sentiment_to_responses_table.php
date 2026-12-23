<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Тональность ответа: от 0 (плохо) до 100 (хорошо), 50 — нейтрально.
 *
 * Рассчитано на работающий сервис и таблицу на 5 млн строк. Порядок выкатки описан в README.
 */
return new class extends Migration
{
    /**
     * Сколько ждать блокировку. Пока ALTER стоит за чьим-то долгим запросом, за ним в очередь встают все остальные,
     * и сервис замирает. Лучше быстро упасть, ничего не изменив, и запустить миграцию ещё раз.
     */
    private const LOCK_TIMEOUT = '2s';

    public function up(): void
    {
        $this->limitWaiting();

        Schema::table('responses', function (Blueprint $table) {
            // null значит «ещё не оценили»: с числом по умолчанию старые ответы было бы не отличить от нейтральных.
            // Postgres поправит только описание таблицы, а старый код, который о поле не знает, продолжит сохранять ответы.
            $table->smallInteger('sentiment')->nullable();
        });
    }

    public function down(): void
    {
        $this->limitWaiting();

        Schema::table('responses', function (Blueprint $table) {
            $table->dropColumn('sentiment');
        });
    }

    /** Действует только до конца транзакции этой миграции. */
    private function limitWaiting(): void
    {
        DB::statement("set local lock_timeout = '".self::LOCK_TIMEOUT."'");
    }
};
