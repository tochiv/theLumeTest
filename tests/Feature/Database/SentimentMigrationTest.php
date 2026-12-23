<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SentimentMigrationTest extends TestCase
{
    use RefreshDatabase;

    /** null значит «ещё не оценили», а старый код, который о поле не знает, продолжает сохранять ответы. */
    public function test_new_column_is_optional_and_has_no_default(): void
    {
        $column = collect(Schema::getColumns('responses'))->firstWhere('name', 'sentiment');

        $this->assertSame('smallint', $column['type']);
        $this->assertTrue($column['nullable']);
        $this->assertNull($column['default']);
    }

    public function test_index_is_built_and_works(): void
    {
        $index = DB::table('pg_index')
            ->join('pg_class', 'pg_class.oid', '=', 'pg_index.indexrelid')
            ->where('pg_class.relname', 'responses_measurement_id_sentiment_index')
            ->sole();

        $this->assertTrue($index->indisvalid);
    }
}
