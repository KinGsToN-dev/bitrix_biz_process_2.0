<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Config\Option;
use Bitrix\Main\HttpApplication;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

$moduleId = "custom.notes";
$request = HttpApplication::getInstance()->getContext()->getRequest();

$aTabs = [
    [
        "DIV" => "edit1",
        "TAB" => "Настройки",
        "TITLE" => "Параметры модуля custom.notes",
    ],
];

if ($request->isPost() && check_bitrix_sessid()) {
    if ($request->getPost("save") || $request->getPost("apply")) {
        $defaultStatus = (string)$request->getPost("default_status");
        $pageSize = (int)$request->getPost("page_size");
        if ($pageSize <= 0) {
            $pageSize = 20;
        }

        Option::set($moduleId, "default_status", $defaultStatus);
        Option::set($moduleId, "page_size", (string)$pageSize);

        CAdminMessage::ShowNote(Loc::getMessage("CUSTOM_NOTES_OPT_SAVED"));
    }
}

$curStatus = Option::get($moduleId, "default_status", "NEW");
$curPageSize = (int)Option::get($moduleId, "page_size", 20);

$tabControl = new CAdminTabControl("tabControl", $aTabs);
$tabControl->Begin();
?>
<form method="post" action="<?= $APPLICATION->GetCurPage() ?>?mid=<?= urlencode($moduleId) ?>&lang=<?= LANGUAGE_ID ?>">
    <?= bitrix_sessid_post() ?>
    <?php $tabControl->BeginNextTab(); ?>
    <tr>
        <td width="40%"><?= Loc::getMessage("CUSTOM_NOTES_OPT_DEFAULT_STATUS") ?>:</td>
        <td width="60%">
            <select name="default_status">
                <option value="NEW" <?= $curStatus === "NEW" ? "selected" : "" ?>><?= Loc::getMessage("CUSTOM_NOTES_OPT_STATUS_NEW") ?></option>
                <option value="WORK" <?= $curStatus === "WORK" ? "selected" : "" ?>><?= Loc::getMessage("CUSTOM_NOTES_OPT_STATUS_WORK") ?></option>
                <option value="DONE" <?= $curStatus === "DONE" ? "selected" : "" ?>><?= Loc::getMessage("CUSTOM_NOTES_OPT_STATUS_DONE") ?></option>
            </select>
        </td>
    </tr>
    <tr>
        <td><?= Loc::getMessage("CUSTOM_NOTES_OPT_PAGE_SIZE") ?>:</td>
        <td>
            <input type="number" name="page_size" min="1" max="500" value="<?= (int)$curPageSize ?>">
        </td>
    </tr>
    <?php $tabControl->Buttons([]); ?>
    <?php $tabControl->End(); ?>
</form>
