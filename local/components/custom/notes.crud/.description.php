<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

$arComponentDescription = [
    "NAME" => Loc::getMessage("CUSTOM_NOTES_CRUD_NAME"),
    "DESCRIPTION" => Loc::getMessage("CUSTOM_NOTES_CRUD_DESC"),
    "PATH" => [
        "ID" => "custom",
        "NAME" => Loc::getMessage("CUSTOM_NOTES_CRUD_PATH"),
    ],
];
