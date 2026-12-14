<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

$arComponentParameters = [
    'PARAMETERS' => [
        'HR_DEPARTMENT_ID' => [
            'NAME' => 'ID отдела кадров (0 — автопоиск по названию «Отдел кадров»)',
            'TYPE' => 'STRING',
            'DEFAULT' => '0',
        ],
        'ALLOW_ANY_AUTH_USER' => [
            'NAME' => 'Разрешить доступ всем авторизованным сотрудникам',
            'TYPE' => 'CHECKBOX',
            'DEFAULT' => 'Y',
        ],
    ],
];
