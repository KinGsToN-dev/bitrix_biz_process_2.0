<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

/** @var CMain $APPLICATION */
/** @var CUser $USER */
/** @var array $arParams */

$arResult = [
    "ERRORS" => [],
    "SUCCESS" => null,
    "FORM" => [
        "LOGIN" => "",
        "EMAIL" => "",
        "NAME" => "",
        "LAST_NAME" => "",
    ],
];

$defaultGroupId = (int)($arParams["DEFAULT_GROUP_ID"] ?? 3);
if ($defaultGroupId <= 0) {
    $defaultGroupId = 3;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["ADD_USER_SUBMIT"])) {
    if (!check_bitrix_sessid()) {
        $arResult["ERRORS"][] = "Ошибка проверки сессии (sessid). Обновите страницу.";
    } else {
        $login    = trim((string)($_POST["LOGIN"] ?? ""));
        $email    = trim((string)($_POST["EMAIL"] ?? ""));
        $name     = trim((string)($_POST["NAME"] ?? ""));
        $lastName = trim((string)($_POST["LAST_NAME"] ?? ""));
        $password = (string)($_POST["PASSWORD"] ?? "");

        $arResult["FORM"] = [
            "LOGIN" => $login,
            "EMAIL" => $email,
            "NAME" => $name,
            "LAST_NAME" => $lastName,
        ];

        if ($login === "" || $email === "" || $password === "") {
            $arResult["ERRORS"][] = "Заполните логин, email и пароль.";
        } else {
            $user = new CUser();
            $arFields = [
                "NAME"              => $name,
                "LAST_NAME"         => $lastName,
                "EMAIL"             => $email,
                "LOGIN"             => $login,
                "LID"               => SITE_ID,
                "ACTIVE"            => "Y",
                "GROUP_ID"          => [$defaultGroupId],
                "PASSWORD"          => $password,
                "CONFIRM_PASSWORD"  => $password,
            ];

            $newUserId = $user->Add($arFields);
            if ((int)$newUserId > 0) {
                $arResult["SUCCESS"] = "Пользователь создан. ID: " . (int)$newUserId;
                $arResult["FORM"] = [
                    "LOGIN" => "",
                    "EMAIL" => "",
                    "NAME" => "",
                    "LAST_NAME" => "",
                ];
            } else {
                $arResult["ERRORS"][] = $user->LAST_ERROR ?: "Не удалось создать пользователя.";
            }
        }
    }
}

$this->IncludeComponentTemplate();
