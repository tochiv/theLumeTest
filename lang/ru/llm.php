<?php

return [
    'no_key' => 'Не задан ключ API, впишите его в файл .env',
    'disabled' => 'Нейросеть [:name] выключена',
    'not_registered' => 'Нейросеть [:name] не зарегистрирована',
    'limit_reached' => 'Лимит запросов исчерпан',
    'wait' => ':reason. Подождите :seconds с',
    'paused' => 'Нейросеть [:name] сейчас не отвечает, ждём :seconds с',
    'no_response' => 'Нет ответа: :reason',
    'empty_answer' => 'Пустой ответ',
    'http_error' => 'HTTP :status: :reason',
    'no_reason' => 'без описания',
    'bad_generation' => 'Модель сбилась: :reason',
    'cut_off' => 'Ответ обрезан: закончились токены. Можно поднять max_completion_tokens в config/llm.php',
    'search_failed' => 'Поиск не сработал: :reason',
    'source' => 'Источник: :url',
];
