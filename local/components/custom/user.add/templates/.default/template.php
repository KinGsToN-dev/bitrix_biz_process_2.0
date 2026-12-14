<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

/** @var array $arResult */
?>
<div class="custom-user-add" style="max-width: 480px;">
    <?php if (!empty($arResult["ERRORS"])): ?>
        <div style="color: #b00020; margin-bottom: 12px;">
            <?php foreach ($arResult["ERRORS"] as $error): ?>
                <div><?= htmlspecialcharsbx($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($arResult["SUCCESS"])): ?>
        <div style="color: #1b5e20; margin-bottom: 12px;">
            <?= htmlspecialcharsbx($arResult["SUCCESS"]) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="">
        <?= bitrix_sessid_post() ?>

        <div style="margin-bottom: 10px;">
            <label>Логин*:<br>
                <input type="text" name="LOGIN" value="<?= htmlspecialcharsbx($arResult["FORM"]["LOGIN"]) ?>" required style="width: 100%;">
            </label>
        </div>

        <div style="margin-bottom: 10px;">
            <label>Email*:<br>
                <input type="email" name="EMAIL" value="<?= htmlspecialcharsbx($arResult["FORM"]["EMAIL"]) ?>" required style="width: 100%;">
            </label>
        </div>

        <div style="margin-bottom: 10px;">
            <label>Имя:<br>
                <input type="text" name="NAME" value="<?= htmlspecialcharsbx($arResult["FORM"]["NAME"]) ?>" style="width: 100%;">
            </label>
        </div>

        <div style="margin-bottom: 10px;">
            <label>Фамилия:<br>
                <input type="text" name="LAST_NAME" value="<?= htmlspecialcharsbx($arResult["FORM"]["LAST_NAME"]) ?>" style="width: 100%;">
            </label>
        </div>

        <div style="margin-bottom: 12px;">
            <label>Пароль*:<br>
                <input type="password" name="PASSWORD" required style="width: 100%;">
            </label>
        </div>

        <button type="submit" name="ADD_USER_SUBMIT" value="Y">Добавить пользователя</button>
    </form>
</div>
