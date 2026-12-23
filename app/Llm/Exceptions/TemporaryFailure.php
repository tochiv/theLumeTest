<?php

namespace App\Llm\Exceptions;

/** Сбой у провайдера: 500, таймаут, пустой ответ. Можно повторить, но ограниченное число раз. */
final class TemporaryFailure extends LlmException {}
