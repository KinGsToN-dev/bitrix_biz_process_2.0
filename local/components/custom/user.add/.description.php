<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

$arComponentDescription = [
    "NAME" => Loc::getMessage("CUSTOM_USER_ADD_NAME"),
    "DESCRIPTION" => Loc::getMessage("CUSTOM_USER_ADD_DESC"),
    "PATH" => [
        "ID" => "custom",
        "NAME" => Loc::getMessage("CUSTOM_USER_ADD_PATH_NAME"),
    ],
];
