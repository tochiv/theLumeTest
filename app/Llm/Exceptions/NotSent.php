<?php

namespace App\Llm\Exceptions;

/** Запрос не ушёл: нет связи с провайдером. LimitedProvider возвращает место в лимите и превращает это в ожидание. */
final class NotSent extends LlmException {}
