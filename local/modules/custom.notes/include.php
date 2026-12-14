<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;

Loader::registerAutoLoadClasses("custom.notes", [
    "Custom\\Notes\\NoteTable" => "lib/NoteTable.php",
    "Custom\\Notes\\NoteRepository" => "lib/NoteRepository.php",
    "Custom\\Notes\\Controller\\Note" => "lib/Controller/Note.php",
]);
