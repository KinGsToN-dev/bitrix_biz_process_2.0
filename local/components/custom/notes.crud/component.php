<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Custom\Notes\NoteRepository;

/** @var CMain $APPLICATION */
/** @var CUser $USER */
/** @var array $arParams */

$arResult = [
    "ERRORS" => [],
    "SUCCESS" => null,
    "ITEMS" => [],
    "STATUSES" => ["NEW", "WORK", "DONE"],
    "MODULE_LOADED" => false,
];

if (!Loader::includeModule("custom.notes")) {
    $arResult["ERRORS"][] = "Модуль custom.notes не установлен или не подключён.";
    $this->IncludeComponentTemplate();
    return;
}

$arResult["MODULE_LOADED"] = true;
$currentUserId = (int)$USER->GetID();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!check_bitrix_sessid()) {
        $arResult["ERRORS"][] = "Ошибка проверки сессии (sessid). Обновите страницу.";
    } else {
        $action = (string)($_POST["ACTION"] ?? "");

        if ($action === "CREATE") {
            $res = NoteRepository::create([
                "TITLE"  => $_POST["TITLE"] ?? "",
                "BODY"   => $_POST["BODY"] ?? "",
                "STATUS" => $_POST["STATUS"] ?? "NEW",
            ], $currentUserId);

            if ($res["ok"]) {
                $arResult["SUCCESS"] = "Запись #" . (int)$res["id"] . " создана.";
            } else {
                $arResult["ERRORS"][] = $res["error"];
            }
        } elseif ($action === "UPDATE_STATUS") {
            $noteId = (int)($_POST["NOTE_ID"] ?? 0);
            $status = (string)($_POST["STATUS"] ?? "NEW");
            $res = NoteRepository::update($noteId, ["STATUS" => $status]);

            if ($res["ok"]) {
                $arResult["SUCCESS"] = "Статус записи #" . $noteId . " обновлён.";
            } else {
                $arResult["ERRORS"][] = $res["error"];
            }
        } elseif ($action === "DELETE") {
            $noteId = (int)($_POST["NOTE_ID"] ?? 0);
            $res = NoteRepository::delete($noteId);

            if ($res["ok"]) {
                $arResult["SUCCESS"] = "Запись #" . $noteId . " удалена.";
            } else {
                $arResult["ERRORS"][] = $res["error"];
            }
        }
    }
}

$pageSize = (int)($arParams["PAGE_SIZE"] ?? 20);
if ($pageSize <= 0) {
    $pageSize = 20;
}

$arResult["ITEMS"] = NoteRepository::getList([
    "limit" => $pageSize,
    "order" => ["ID" => "DESC"],
]);

$this->IncludeComponentTemplate();
