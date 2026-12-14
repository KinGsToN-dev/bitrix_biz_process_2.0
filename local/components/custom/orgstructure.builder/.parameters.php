<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;

$sectionsList = [0 => 'Корень оргструктуры'];

if (Loader::includeModule('iblock') && Loader::includeModule('intranet')) {
    $iblockId = (int)Option::get('intranet', 'iblock_structure');
    if ($iblockId > 0) {
        $rsSections = CIBlockSection::GetTreeList(
            ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'],
            ['ID', 'NAME', 'DEPTH_LEVEL']
        );
        while ($arSection = $rsSections->Fetch()) {
            $prefix = str_repeat('— ', max(0, (int)$arSection['DEPTH_LEVEL'] - 1));
            $sectionsList[(int)$arSection['ID']] = $prefix . $arSection['NAME'] . ' [' . $arSection['ID'] . ']';
        }
    }
}

$arComponentParameters = [
    'GROUPS' => [
        'STRUCTURE' => [
            'NAME' => 'Настройки структуры',
            'SORT' => 100,
        ],
        'TEST_DATA' => [
            'NAME' => 'Тестовые пользователи и режим запуска',
            'SORT' => 200,
        ],
    ],
    'PARAMETERS' => [
        'DEFAULT_PARENT_ID' => [
            'PARENT' => 'STRUCTURE',
            'NAME' => 'Родительское подразделение по умолчанию',
            'TYPE' => 'LIST',
            'VALUES' => $sectionsList,
            'DEFAULT' => 0,
        ],
        'DEFAULT_CREATE_USERS' => [
            'PARENT' => 'TEST_DATA',
            'NAME' => 'Создавать тестовых руководителей и сотрудников по умолчанию',
            'TYPE' => 'CHECKBOX',
            'DEFAULT' => 'Y',
        ],
        'DEFAULT_DRY_RUN' => [
            'PARENT' => 'TEST_DATA',
            'NAME' => 'Включать режим Dry-Run (предпросмотр) по умолчанию',
            'TYPE' => 'CHECKBOX',
            'DEFAULT' => 'Y',
        ],
        'TEST_EMAIL_DOMAIN' => [
            'PARENT' => 'TEST_DATA',
            'NAME' => 'Домен для email тестовых пользователей',
            'TYPE' => 'STRING',
            'DEFAULT' => 'test-org.local',
        ],
        'CACHE_TIME' => [
            'DEFAULT' => 3600,
        ],
    ],
];
