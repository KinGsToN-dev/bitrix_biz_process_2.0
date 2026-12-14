<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

/** @var array $arResult */
$routing = $arResult['ROUTING'];
$stageLabels = [
    'WAIT_MANAGER' => 'Ожидает подпись руководителя',
    'WAIT_HR' => 'Ожидает подпись отдела кадров',
    'APPROVED' => 'Подписано и согласовано',
    'REJECTED' => 'Отклонено',
];
?>

<div style="max-width: 1080px; padding: 20px; background: #fff; border: 1px solid #d5dce0; border-radius: 8px;">
    <h2 style="margin-top: 0;">Заявления на отпуск — единая страница</h2>

    <?php foreach ($arResult['ERRORS'] as $err): ?>
        <div style="padding: 10px 14px; margin-bottom: 12px; background: #fff2f0; border: 1px solid #ffa39e; border-radius: 6px; color: #a8071a;">
            <?= htmlspecialcharsbx($err) ?>
        </div>
    <?php endforeach; ?>

    <?php foreach ($arResult['MESSAGES'] as $msg): ?>
        <div style="padding: 10px 14px; margin-bottom: 12px; background: #f6ffed; border: 1px solid #b7eb8f; border-radius: 6px; color: #135200;">
            <?= htmlspecialcharsbx($msg) ?>
        </div>
    <?php endforeach; ?>

    <?php if ($arResult['IS_AUTH'] && empty($arResult['ERRORS'])): ?>
        <div style="padding: 14px; margin-bottom: 18px; background: #f4f7fa; border-radius: 6px; border: 1px solid #e1e8ed;">
            <div><strong>Сотрудник:</strong> <?= htmlspecialcharsbx($arResult['CURRENT_USER']['NAME']) ?> (ID: <?= (int)$arResult['CURRENT_USER']['ID'] ?>)</div>
            <div><strong>Подразделение:</strong> <?= htmlspecialcharsbx($routing['DEPT_NAME']) ?> (ID: <?= (int)$routing['DEPT_ID'] ?>)</div>
            <div><strong>Руководитель на подписание:</strong> <?= htmlspecialcharsbx($routing['MANAGER_NAME']) ?> (ID: <?= (int)$routing['MANAGER_ID'] ?>)</div>
            <div><strong>Отдел кадров:</strong>
                <?php if (!empty($routing['HR_USERS'])): ?>
                    <?= htmlspecialcharsbx(implode(', ', array_map(static fn(array $u): string => $u['NAME'] . ' (ID:' . $u['ID'] . ')', $routing['HR_USERS']))) ?>
                <?php else: ?>
                    Не найден (укажите ID отдела кадров в параметрах компонента)
                <?php endif; ?>
            </div>
        </div>

        <form method="post" style="margin-bottom: 24px; padding: 16px; border: 1px solid #e1e8ed; border-radius: 6px;">
            <?= bitrix_sessid_post() ?>
            <input type="hidden" name="ACTION" value="CREATE_REQUEST">

            <h3 style="margin-top: 0;">Новое заявление на отпуск</h3>

            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 12px;">
                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 4px;">Тип отпуска</label>
                    <select name="VACATION_TYPE" style="width: 100%; padding: 8px; border: 1px solid #c4cdd5; border-radius: 4px;">
                        <option value="Ежегодный оплачиваемый отпуск">Ежегодный оплачиваемый отпуск</option>
                        <option value="Отпуск без сохранения заработной платы">Отпуск без сохранения ЗП</option>
                        <option value="Учебный отпуск">Учебный отпуск</option>
                    </select>
                </div>

                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 4px;">Дата начала</label>
                    <input type="date" name="DATE_FROM" required style="width: 100%; padding: 7px; border: 1px solid #c4cdd5; border-radius: 4px;">
                </div>

                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 4px;">Дата окончания</label>
                    <input type="date" name="DATE_TO" required style="width: 100%; padding: 7px; border: 1px solid #c4cdd5; border-radius: 4px;">
                </div>
            </div>

            <div style="margin-bottom: 12px;">
                <label style="display: block; font-weight: 600; margin-bottom: 4px;">Комментарий / передача дел</label>
                <input type="text" name="COMMENT" placeholder="Например: задачи переданы коллеге по отделу" style="width: 100%; padding: 8px; border: 1px solid #c4cdd5; border-radius: 4px;">
            </div>

            <button type="submit" style="padding: 10px 18px; background: #2fc6f6; color: #fff; border: none; border-radius: 6px; font-weight: 600; cursor: pointer;">
                Отправить заявление
            </button>
        </form>

        <h3>Реестр заявлений и согласование</h3>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
                <thead>
                    <tr style="background: #f8fafc; text-align: left; border-bottom: 2px solid #e2e8f0;">
                        <th style="padding: 8px;">ID</th>
                        <th style="padding: 8px;">Сотрудник / Отдел</th>
                        <th style="padding: 8px;">Период / Тип</th>
                        <th style="padding: 8px;">Маршрут (Руководитель -> HR)</th>
                        <th style="padding: 8px;">Статус</th>
                        <th style="padding: 8px;">Действие</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($arResult['REQUESTS'])): ?>
                        <tr>
                            <td colspan="6" style="padding: 14px; text-align: center; color: #64748b;">Заявлений пока нет.</td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($arResult['REQUESTS'] as $req): ?>
                        <tr style="border-bottom: 1px solid #e2e8f0; vertical-align: top;">
                            <td style="padding: 10px;">#<?= (int)$req['ID'] ?></td>
                            <td style="padding: 10px;">
                                <strong><?= htmlspecialcharsbx($req['AUTHOR_NAME']) ?></strong><br>
                                <span style="color: #64748b;"><?= htmlspecialcharsbx($req['DEPT_NAME']) ?></span>
                                <?php if (!empty($req['COMMENT'])): ?>
                                    <div style="margin-top: 4px; font-size: 12px; color: #475569;">«<?= htmlspecialcharsbx($req['COMMENT']) ?>»</div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px;">
                                <?= htmlspecialcharsbx($req['DATE_FROM']) ?> — <?= htmlspecialcharsbx($req['DATE_TO']) ?><br>
                                <span style="color: #64748b;"><?= htmlspecialcharsbx($req['VACATION_TYPE']) ?></span>
                            </td>
                            <td style="padding: 10px;">
                                <div><strong>Руководитель:</strong> <?= htmlspecialcharsbx($req['MANAGER_NAME']) ?> (<?= htmlspecialcharsbx($req['MANAGER_DECISION']) ?>)</div>
                                <div><strong>HR:</strong> <?= htmlspecialcharsbx($req['HR_NAMES_STR']) ?> (<?= htmlspecialcharsbx($req['HR_DECISION']) ?>)</div>
                            </td>
                            <td style="padding: 10px;">
                                <strong><?= htmlspecialcharsbx($stageLabels[$req['STAGE']] ?? $req['STAGE']) ?></strong>
                                <?php if (!empty($req['MANAGER_COMMENT'])): ?>
                                    <div style="font-size: 12px; color: #475569;">Рук.: <?= htmlspecialcharsbx($req['MANAGER_COMMENT']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($req['HR_COMMENT'])): ?>
                                    <div style="font-size: 12px; color: #475569;">HR: <?= htmlspecialcharsbx($req['HR_COMMENT']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px; min-width: 220px;">
                                <?php if ($req['CAN_ACT']): ?>
                                    <form method="post">
                                        <?= bitrix_sessid_post() ?>
                                        <input type="hidden" name="ACTION" value="DECISION">
                                        <input type="hidden" name="REQUEST_ID" value="<?= (int)$req['ID'] ?>">
                                        <input type="text" name="STEP_COMMENT" placeholder="Комментарий..." style="width: 100%; padding: 5px 7px; margin-bottom: 6px; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 12px;">
                                        <div style="display: flex; gap: 6px;">
                                            <button type="submit" name="DECISION" value="APPROVE" style="padding: 6px 10px; background: #16a34a; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-size: 12px; font-weight: 600;">
                                                Подписать
                                            </button>
                                            <button type="submit" name="DECISION" value="REJECT" style="padding: 6px 10px; background: #dc2626; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-size: 12px; font-weight: 600;">
                                                Отклонить
                                            </button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <span style="color: #94a3b8; font-size: 12px;">Ожидание / недоступно для вашей роли</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
