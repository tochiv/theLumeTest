<?php

namespace App\Llm\Exceptions;

/** Провайдер не примет такой запрос: нет ключа, неверная модель. Повторять бессмысленно. */
final class RequestRejected extends LlmException {}
