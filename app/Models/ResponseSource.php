<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/** Сайт, на который опирался ответ. Записи только добавляем и удаляем вместе с ответом, поэтому своего id у них нет. */
#[Fillable(['domain'])]
#[WithoutIncrementing]
#[WithoutTimestamps]
class ResponseSource extends Model
{
    protected $primaryKey = null;
}
