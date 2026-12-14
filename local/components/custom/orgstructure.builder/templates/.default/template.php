<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

/** @var array $arResult */
$form = $arResult['FORM'];
?>

<div class="org-builder-box" style="max-width: 820px; padding: 20px; border: 1px solid #d5dce0; border-radius: 8px; background: #fff;">
    <h3 style="margin-top: 0;">Генератор тестовой оргструктуры</h3>

    <?php if (!empty($arResult['ERRORS'])): ?>
        <div style="padding: 12px; margin-bottom: 16px; background: #fff2f0; border: 1px solid #ffa39e; border-radius: 6px; color: #a8071a;">
            <?php foreach ($arResult['ERRORS'] as $error): ?>
                <div><?= htmlspecialcharsbx($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($arResult['PLAN'])): ?>
        <div style="padding: 12px; margin-bottom: 16px; background: #e6f4ff; border: 1px solid #91caff; border-radius: 6px; color: #0958d9;">
            <strong>Предпросмотр (Dry-Run — изменения в БД не внесены):</strong>
            <ul style="margin: 8px 0 0 18px;">
                <?php foreach ($arResult['PLAN'] as $line): ?>
                    <li><?= htmlspecialcharsbx($line) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!empty($arResult['LOGS'])): ?>
        <div style="padding: 12px; margin-bottom: 16px; background: #f6ffed; border: 1px solid #b7eb8f; border-radius: 6px; color: #135200;">
            <strong>Выполнено:</strong>
            <ul style="margin: 8px 0 0 18px;">
                <?php foreach ($arResult['LOGS'] as $line): ?>
                    <li><?= htmlspecialcharsbx($line) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($arResult['HAS_ACCESS'] && empty($arResult['ERRORS'])): ?>
        <form method="post">
            <?= bitrix_sessid_post() ?>

            <div style="margin-bottom: 14px;">
                <label style="display: block; font-weight: 600; margin-bottom: 6px;">Родительское подразделение</label>
                <select name="PARENT_ID" style="width: 100%; padding: 8px; border: 1px solid #c4cdd5; border-radius: 4px;">
                    <option value="0" <?= $form['PARENT_ID'] === 0 ? 'selected' : '' ?>>Корень оргструктуры</option>
                    <?php foreach ($arResult['SECTIONS'] as $section): ?>
                        <option value="<?= (int)$section['ID'] ?>" <?= $form['PARENT_ID'] === (int)$section['ID'] ? 'selected' : '' ?>>
                            <?= htmlspecialcharsbx($section['LABEL']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="margin-bottom: 14px;">
                <label style="display: block; font-weight: 600; margin-bottom: 6px;">
                    Департаменты и подразделения (каждая строка — отдельный блок; после «|» можно указать дочерние отделы через запятую)
                </label>
                <textarea name="RAW_STRUCTURE" rows="6" style="width: 100%; padding: 8px; border: 1px solid #c4cdd5; border-radius: 4px; font-family: monospace;"><?= htmlspecialcharsbx($form['RAW_STRUCTURE']) ?></textarea>
            </div>

            <div style="display: flex; flex-wrap: wrap; gap: 20px; margin-bottom: 16px;">
                <label style="display: inline-flex; align-items: center; gap: 6px; cursor: pointer;">
                    <input type="checkbox" name="DRY_RUN" value="Y" <?= $form['DRY_RUN'] ? 'checked' : '' ?>>
                    <span>Режим Dry-Run (только предпросмотр)</span>
                </label>

                <label style="display: inline-flex; align-items: center; gap: 6px; cursor: pointer;">
                    <input type="checkbox" name="CREATE_USERS" value="Y" <?= $form['CREATE_USERS'] ? 'checked' : '' ?>>
                    <span>Создавать тестовых руководителей (UF_HEAD)</span>
                </label>

                <label style="display: inline-flex; align-items: center; gap: 6px; cursor: pointer;">
                    <input type="checkbox" name="SKIP_EXISTING" value="Y" <?= $form['SKIP_EXISTING'] ? 'checked' : '' ?>>
                    <span>Пропускать существующие отделы</span>
                </label>

                <label style="display: inline-flex; align-items: center; gap: 6px;">
                    <span>Сотрудников на отдел:</span>
                    <input type="number" name="USERS_PER_DEPT" min="0" max="10" value="<?= (int)$form['USERS_PER_DEPT'] ?>" style="width: 64px; padding: 4px 6px; border: 1px solid #c4cdd5; border-radius: 4px;">
                </label>
            </div>

            <button type="submit" style="padding: 10px 18px; border: none; border-radius: 6px; background: #2fc6f6; color: #fff; font-weight: 600; cursor: pointer;">
                <?= $form['DRY_RUN'] ? 'Сформировать план (Dry-Run)' : 'Создать структуру' ?>
            </button>
        </form>
    <?php endif; ?>
</div>
