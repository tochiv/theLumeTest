<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Диспетчер раз в минуту ищет ответы, которые слишком долго ждут разбора. Разобранных со временем будут миллионы,
 * в этот индекс они не попадают. Строится параллельно с работой сервиса, как и индекс по тональности.
 */
return new class extends Migration
{
    /** Параллельное построение внутри транзакции Postgres не разрешает. */
    public $withinTransaction = false;

    public function up(): void
    {
        // Если прошлая попытка прервалась, от неё остался нерабочий индекс с тем же именем.
        $this->down();

        // Индекс по части строк Laravel строить не умеет, поэтому SQL.
        DB::statement(<<<'SQL'
            CREATE INDEX CONCURRENTLY responses_unparsed_index
            ON responses (measurement_id)
            WHERE parsed_at IS NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS responses_unparsed_index');
    }
};
