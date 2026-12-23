<?php

namespace App\Console\Concerns;

use Illuminate\Database\Eloquent\Model;

/** Для команд, которые принимают номер проекта или замера. */
trait FindsByNumber
{
    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @return T|null
     */
    private function findByNumber(string $model, string $argument, string $notFound): ?Model
    {
        $number = $this->argument($argument);

        // Не число или слишком длинное число: такой записи точно нет, а база ответила бы ошибкой.
        $record = filter_var($number, FILTER_VALIDATE_INT) === false ? null : $model::find($number);

        if ($record === null) {
            $this->error(__($notFound, ['id' => $number]));
        }

        return $record;
    }
}
