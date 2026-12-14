<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\UI\Extension;

Extension::load(['ui.forms', 'ui.buttons', 'ui.alerts', 'ui.sidepanel']);

/** @var array $arResult */
$iblock = $arResult['IBLOCK'];
$properties = $arResult['PROPERTIES'];
$wfTemplates = $arResult['WF_TEMPLATES'];
$usersList = $arResult['USERS_LIST'];
$errors = $arResult['ERRORS'];
$createdId = (int)$arResult['CREATED_ELEMENT_ID'];
$values = $arResult['VALUES'];
$iblockFields = $arResult['IBLOCK_FIELDS'] ?? [];

$needActiveFrom = (($iblockFields['ACTIVE_FROM']['IS_REQUIRED'] ?? 'N') === 'Y') && !empty($arResult['SHOW_ACTIVE_FIELDS']);
$needActiveTo   = (($iblockFields['ACTIVE_TO']['IS_REQUIRED'] ?? 'N') === 'Y') && !empty($arResult['SHOW_ACTIVE_FIELDS']);

global $APPLICATION;
$APPLICATION->SetTitle('Запуск процесса: ' . $iblock['NAME']);
?>
<style>
    .bphub-slider-form { padding: 24px 28px 32px 36px; background: #fff; min-height: 100vh; box-sizing: border-box; }
    .bphub-slider-head { margin-bottom: 18px; padding-bottom: 12px; border-bottom: 1px solid #e2e7eb; }
    .bphub-slider-title { font-size: 20px; font-weight: 600; color: #20252a; margin: 0 0 4px; }
    .bphub-slider-sub { font-size: 13px; color: #6a737f; }
    .bphub-field { margin-bottom: 16px; }
    .bphub-label { display: block; font-size: 13px; font-weight: 600; color: #333; margin-bottom: 6px; }
    .bphub-req { color: #d00; margin-left: 3px; }
    .bphub-footer { margin-top: 24px; padding-top: 14px; border-top: 1px solid #e2e7eb; display: flex; gap: 10px; align-items: center; }
    .bphub-slider-form input[type="text"],
    .bphub-slider-form input[type="number"],
    .bphub-slider-form input[type="date"],
    .bphub-slider-form input[type="file"],
    .bphub-slider-form select,
    .bphub-slider-form textarea {
        width: 100%;
        box-sizing: border-box;
        padding: 8px 10px;
        border: 1px solid #c6cdd3;
        border-radius: 6px;
        font-size: 14px;
        line-height: 1.4;
        background: #fff;
        color: #20252a;
        outline: none;
    }
    .bphub-slider-form input:focus,
    .bphub-slider-form select:focus,
    .bphub-slider-form textarea:focus {
        border-color: #2fc6f6;
        box-shadow: 0 0 0 2px rgba(47,198,246,0.2);
    }
    .bphub-slider-form .ui-btn,
    .bphub-slider-form button[type="submit"],
    .bphub-slider-form button[type="button"] {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        height: 38px;
        padding: 0 18px;
        border-radius: 6px;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        border: 1px solid transparent;
        text-decoration: none;
    }
    .bphub-slider-form .ui-btn-success,
    .bphub-slider-form button[type="submit"] {
        background: #9ddc2b;
        color: #1a1a1a;
    }
    .bphub-slider-form .ui-btn-light,
    .bphub-slider-form button[type="button"] {
        background: #f4f6f8;
        color: #333;
        border-color: #d5dce0;
    }
    .bphub-debug-box {
        margin-top: 20px;
        padding: 12px;
        background: #1e1e1e;
        color: #b7f7b7;
        font-family: monospace;
        font-size: 12px;
        white-space: pre-wrap;
        border-radius: 6px;
        max-height: 300px;
        overflow: auto;
    }
</style>

<div class="bphub-slider-form">
    <div class="bphub-slider-head">
        <div class="bphub-slider-title"><?= htmlspecialcharsbx($iblock['NAME']) ?></div>
        <div class="bphub-slider-sub">Заполните данные для создания заявки и запуска бизнес-процесса</div>
    </div>

    <?php if ($createdId > 0 && empty($errors)): ?>
        <div class="ui-alert ui-alert-success">
            <span class="ui-alert-message">Заявка #<?= $createdId ?> успешно создана и отправлена в работу!</span>
        </div>
        <div class="bphub-footer">
            <button type="button" class="ui-btn ui-btn-primary" onclick="bpHubCloseSliderAndReload()">Закрыть и обновить список</button>
        </div>
        <script>
            function bpHubCloseSliderAndReload() {
                if (window.top && window.top.BX && window.top.BX.SidePanel && window.top.BX.SidePanel.Instance) {
                    window.top.BX.SidePanel.Instance.close();
                } else {
                    window.location.href = '<?= CUtil::JSEscape($APPLICATION->GetCurPage()) ?>?refresh=1';
                }
            }
            setTimeout(bpHubCloseSliderAndReload, 900);
        </script>
        <?php return; ?>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="ui-alert ui-alert-danger">
            <span class="ui-alert-message"><?= implode('<br>', array_map('htmlspecialcharsbx', $errors)) ?></span>
        </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" action="<?= htmlspecialcharsbx($_SERVER['REQUEST_URI'] ?? $APPLICATION->GetCurPageParam()) ?>">
        <?= bitrix_sessid_post() ?>

        <div class="bphub-field">
            <label class="bphub-label">Название / Краткая суть заявки</label>
            <input
                type="text"
                name="NAME"
                class="ui-ctl-element"
                value="<?= htmlspecialcharsbx($values['NAME']) ?>"
                placeholder="Если оставить пустым — сформируется автоматически"
            >
        </div>

        <?php foreach ($properties as $prop): ?>
            <?php
            $propId = (int)$prop['ID'];
            $isRequired = ($prop['IS_REQUIRED'] === 'Y');
            $propType = (string)$prop['PROPERTY_TYPE'];
            $userType = (string)($prop['USER_TYPE'] ?? '');
            $curVal = $values['PROPS'][$propId] ?? '';
            if (is_array($curVal)) {
                $curVal = (string)reset($curVal);
            }
            ?>
            <div class="bphub-field">
                <label class="bphub-label">
                    <?= htmlspecialcharsbx($prop['NAME']) ?>
                    <?php if ($isRequired): ?><span class="bphub-req">*</span><?php endif; ?>
                </label>

                <?php if ($propType === 'L'): ?>
                    <select name="PROPS[<?= $propId ?>]" class="ui-ctl-element" <?= $isRequired ? 'required' : '' ?>>
                        <option value="">— Выберите значение —</option>
                        <?php foreach ($prop['ENUM_ITEMS'] as $enum): ?>
                            <?php
                            $selected = ($curVal !== '')
                                ? ((string)$enum['ID'] === (string)$curVal)
                                : ($enum['DEF'] === 'Y');
                            ?>
                            <option value="<?= (int)$enum['ID'] ?>" <?= $selected ? 'selected' : '' ?>>
                                <?= htmlspecialcharsbx($enum['VALUE']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                <?php elseif ($userType === 'employee' || $userType === 'UserID'): ?>
                    <select name="PROPS[<?= $propId ?>]" class="ui-ctl-element" <?= $isRequired ? 'required' : '' ?>>
                        <option value="">— Выберите сотрудника —</option>
                        <?php foreach ($usersList as $uid => $uName): ?>
                            <option value="<?= (int)$uid ?>" <?= ((int)$curVal === (int)$uid) ? 'selected' : '' ?>>
                                <?= htmlspecialcharsbx($uName) ?> [<?= (int)$uid ?>]
                            </option>
                        <?php endforeach; ?>
                    </select>

                <?php elseif ($userType === 'Date' || $userType === 'DateTime'): ?>
                    <input
                        type="date"
                        name="PROPS[<?= $propId ?>]"
                        class="ui-ctl-element"
                        value="<?= htmlspecialcharsbx($curVal) ?>"
                        <?= $isRequired ? 'required' : '' ?>
                    >

                <?php elseif ($propType === 'N'): ?>
                    <input
                        type="number"
                        step="any"
                        name="PROPS[<?= $propId ?>]"
                        class="ui-ctl-element"
                        value="<?= htmlspecialcharsbx($curVal) ?>"
                        <?= $isRequired ? 'required' : '' ?>
                    >

                <?php elseif ($propType === 'F'): ?>
                    <input type="file" name="PROPS_FILE_<?= $propId ?>" <?= $isRequired ? 'required' : '' ?>>

                <?php elseif ($userType === 'HTML' || (int)$prop['ROW_COUNT'] > 1): ?>
                    <textarea
                        name="PROPS[<?= $propId ?>]"
                        class="ui-ctl-element"
                        rows="<?= max(3, (int)$prop['ROW_COUNT']) ?>"
                        <?= $isRequired ? 'required' : '' ?>
                    ><?= htmlspecialcharsbx($curVal) ?></textarea>

                <?php else: ?>
                    <input
                        type="text"
                        name="PROPS[<?= $propId ?>]"
                        class="ui-ctl-element"
                        value="<?= htmlspecialcharsbx($curVal) ?>"
                        <?= $isRequired ? 'required' : '' ?>
                    >
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php if ($needActiveFrom): ?>
            <div class="bphub-field">
                <label class="bphub-label">Начало активности <span class="bphub-req">*</span></label>
                <input type="date" name="ACTIVE_FROM" class="ui-ctl-element" value="<?= htmlspecialcharsbx($values['ACTIVE_FROM'] ?? date('Y-m-d')) ?>" required>
            </div>
        <?php endif; ?>

        <?php if ($needActiveTo): ?>
            <div class="bphub-field">
                <label class="bphub-label">Окончание активности <span class="bphub-req">*</span></label>
                <input type="date" name="ACTIVE_TO" class="ui-ctl-element" value="<?= htmlspecialcharsbx($values['ACTIVE_TO'] ?? date('Y-m-d', strtotime('+1 day'))) ?>" required>
            </div>
        <?php endif; ?>

        <?php foreach ($wfTemplates as $tpl): ?>
            <?php
            $tplId = (int)$tpl['ID'];
            if (empty($tpl['PARAMETERS'])) {
                continue;
            }
            ?>
            <?php foreach ($tpl['PARAMETERS'] as $paramKey => $paramMeta): ?>
                <?php
                $pReq = !empty($paramMeta['Required']);
                $pType = (string)($paramMeta['Type'] ?? 'string');
                $pVal = (string)($values['WF_PARAMS'][$tplId][$paramKey] ?? ($paramMeta['Default'] ?? ''));
                ?>
                <div class="bphub-field">
                    <label class="bphub-label">
                        <?= htmlspecialcharsbx((string)($paramMeta['Name'] ?? $paramKey)) ?>
                        <?php if ($pReq): ?><span class="bphub-req">*</span><?php endif; ?>
                    </label>
                    <?php if ($pType === 'user'): ?>
                        <select name="WF_PARAMS[<?= $tplId ?>][<?= htmlspecialcharsbx($paramKey) ?>]" class="ui-ctl-element" <?= $pReq ? 'required' : '' ?>>
                            <option value="">— Выберите сотрудника —</option>
                            <?php foreach ($usersList as $uid => $uName): ?>
                                <option value="<?= (int)$uid ?>" <?= ((int)$pVal === (int)$uid) ? 'selected' : '' ?>>
                                    <?= htmlspecialcharsbx($uName) ?> [<?= (int)$uid ?>]
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($pType === 'text'): ?>
                        <textarea name="WF_PARAMS[<?= $tplId ?>][<?= htmlspecialcharsbx($paramKey) ?>]" class="ui-ctl-element" rows="3" <?= $pReq ? 'required' : '' ?>><?= htmlspecialcharsbx($pVal) ?></textarea>
                    <?php else: ?>
                        <input type="text" name="WF_PARAMS[<?= $tplId ?>][<?= htmlspecialcharsbx($paramKey) ?>]" class="ui-ctl-element" value="<?= htmlspecialcharsbx($pVal) ?>" <?= $pReq ? 'required' : '' ?>>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <?php if (empty($properties)): ?>
            <div class="bphub-field">
                <label class="bphub-label">Комментарий / Описание</label>
                <textarea name="PREVIEW_TEXT" class="ui-ctl-element" rows="4"><?= htmlspecialcharsbx($values['PREVIEW_TEXT']) ?></textarea>
            </div>
        <?php endif; ?>

        <div class="bphub-footer">
            <button type="submit" class="ui-btn ui-btn-success">Запустить процесс</button>
            <button type="button" class="ui-btn ui-btn-light" onclick="if(window.top&&window.top.BX&&window.top.BX.SidePanel){window.top.BX.SidePanel.Instance.close();}">Отмена</button>
        </div>

        <?php if (!empty($_GET['bphub_debug'])): ?>
            <div class="bphub-debug-box">
                <strong>=== BPHUB DEBUG ===</strong>
                IBLOCK_ID: <?= (int)($iblock['ID'] ?? 0) ?>
                ERRORS: <?= htmlspecialcharsbx(json_encode($errors, JSON_UNESCAPED_UNICODE)) ?>
                CREATED_ELEMENT_ID: <?= (int)$createdId ?>
                WF_TEMPLATES: <?= htmlspecialcharsbx(json_encode($wfTemplates, JSON_UNESCAPED_UNICODE)) ?>
                POST: <?= htmlspecialcharsbx(json_encode($_POST, JSON_UNESCAPED_UNICODE)) ?>
            </div>
        <?php endif; ?>
    </form>
</div>