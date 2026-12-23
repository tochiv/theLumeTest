<?php

namespace App\Llm\Exceptions;

use RuntimeException;

/** Нейросеть не ответила. Что делать дальше, говорит конкретный вид ошибки. */
abstract class LlmException extends RuntimeException {}
