<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Application;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

class custom_notes extends CModule
{
    public $MODULE_ID = "custom.notes";
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $PARTNER_NAME;
    public $PARTNER_URI;

    public function __construct()
    {
        $arModuleVersion = [];
        $versionFile = __DIR__ . "/version.php";
        if (file_exists($versionFile)) {
            include $versionFile;
        }

        $this->MODULE_VERSION = $arModuleVersion["VERSION"] ?? "1.0.0";
        $this->MODULE_VERSION_DATE = $arModuleVersion["VERSION_DATE"] ?? "2026-12-08 00:00:00";
        $this->MODULE_NAME = Loc::getMessage("CUSTOM_NOTES_MODULE_NAME");
        $this->MODULE_DESCRIPTION = Loc::getMessage("CUSTOM_NOTES_MODULE_DESC");
        $this->PARTNER_NAME = Loc::getMessage("CUSTOM_NOTES_PARTNER_NAME");
        $this->PARTNER_URI = Loc::getMessage("CUSTOM_NOTES_PARTNER_URI");
    }

    public function DoInstall()
    {
        global $APPLICATION;

        if (!check_bitrix_sessid()) {
            return;
        }

        $this->InstallDB();
        ModuleManager::registerModule($this->MODULE_ID);

        $APPLICATION->IncludeAdminFile(
            Loc::getMessage("CUSTOM_NOTES_INSTALL_TITLE"),
            __DIR__ . "/step.php"
        );
    }

    public function DoUninstall()
    {
        global $APPLICATION;

        if (!check_bitrix_sessid()) {
            return;
        }

        $this->UnInstallDB();
        ModuleManager::unRegisterModule($this->MODULE_ID);

        $APPLICATION->IncludeAdminFile(
            Loc::getMessage("CUSTOM_NOTES_UNINSTALL_TITLE"),
            __DIR__ . "/unstep.php"
        );
    }

    public function InstallDB()
    {
        $connection = Application::getConnection();
        $sql = "CREATE TABLE IF NOT EXISTS `b_custom_notes` (
            `ID` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `TITLE` VARCHAR(255) NOT NULL,
            `BODY` TEXT NULL,
            `STATUS` VARCHAR(32) NOT NULL DEFAULT 'NEW',
            `CREATED_BY` INT UNSIGNED NOT NULL DEFAULT 0,
            `DATE_CREATE` DATETIME NOT NULL,
            `DATE_UPDATE` DATETIME NULL,
            PRIMARY KEY (`ID`),
            INDEX `IX_CUSTOM_NOTES_STATUS` (`STATUS`),
            INDEX `IX_CUSTOM_NOTES_CREATED_BY` (`CREATED_BY`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

        $connection->queryExecute($sql);
    }

    public function UnInstallDB()
    {
        $connection = Application::getConnection();
        if ($connection->isTableExists("b_custom_notes")) {
            $connection->dropTable("b_custom_notes");
        }
    }
}
