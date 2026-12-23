<?php

// Только те правила, которые встречаются в API.
return [
    'array' => 'Поле :attribute должно быть списком.',
    'distinct' => 'Значение поля :attribute повторяется.',
    'extensions' => 'Файл в поле :attribute должен быть в формате: :values.',
    'file' => 'В поле :attribute должен быть файл.',
    'max' => [
        'array' => 'В поле :attribute не может быть больше :max элементов.',
        'file' => 'Файл в поле :attribute не может быть больше :max КБ.',
        'string' => 'Поле :attribute не может быть длиннее :max символов.',
    ],
    'required' => 'Поле :attribute обязательно.',
    'site_address' => 'Поле :attribute должно быть адресом сайта, например example.ru.',
    'site_page' => 'В поле :attribute нужен сайт целиком, а не страница на нём, например example.ru.',
    'string' => 'Поле :attribute должно быть строкой.',
    'uploaded' => 'Файл в поле :attribute не загрузился. Возможно, он слишком большой.',
];
