<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

$arComponentDescription = [
    'NAME' => 'Конструктор оргструктуры (тесты)',
    'DESCRIPTION' => 'Быстрое создание департаментов и подразделений с тестовыми руководителями и режимом Dry-Run',
    'SORT' => 100,
    'CACHE_PATH' => 'Y',
    'PATH' => [
        'ID' => 'custom',
        'NAME' => 'Кастомные компоненты',
        'CHILD' => [
            'ID' => 'orgstructure',
            'NAME' => 'Оргструктура',
        ],
    ],
];
