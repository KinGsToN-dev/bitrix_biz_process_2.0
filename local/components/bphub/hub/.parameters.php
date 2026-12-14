<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

$arComponentParameters = [
    'PARAMETERS' => [
        'PAGE_SIZE' => [
            'PARENT' => 'BASE',
            'NAME' => 'Количество заявок на странице',
            'TYPE' => 'STRING',
            'DEFAULT' => '20',
        ],
        'ITEMS_LIMIT_PER_SOURCE' => [
            'PARENT' => 'BASE',
            'NAME' => 'Лимит записей на один источник (смарт-процесс / БП)',
            'TYPE' => 'STRING',
            'DEFAULT' => '100',
        ],
        'SHOW_TASKS_TAB' => [
            'PARENT' => 'VISUAL',
            'NAME' => 'Показывать вкладку «На согласовании»',
            'TYPE' => 'CHECKBOX',
            'DEFAULT' => 'Y',
        ],
        'CHECK_ADD_PERMISSIONS' => [
            'PARENT' => 'ADDITIONAL_SETTINGS',
            'NAME' => 'Скрывать смарт-процессы без права создания',
            'TYPE' => 'CHECKBOX',
            'DEFAULT' => 'Y',
        ],
        'CACHE_TIME' => [
            'DEFAULT' => 120,
        ],
    ],
];
