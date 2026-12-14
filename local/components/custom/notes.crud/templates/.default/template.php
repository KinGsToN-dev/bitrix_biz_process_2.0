<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\UI\Extension;

/** @var array $arResult */

Extension::load(["popup", "ui.buttons", "ui.forms", "ui.notification", "ui.alerts"]);
?>
<div id="custom-notes-app" style="max-width: 980px; padding: 18px; background: #fff; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.08);">
    <?php foreach ($arResult["ERRORS"] as $error): ?>
        <div class="ui-alert ui-alert-danger ui-alert-xs" style="margin-bottom: 12px;">
            <span class="ui-alert-message"><?= htmlspecialcharsbx($error) ?></span>
        </div>
    <?php endforeach; ?>

    <?php if (!$arResult["MODULE_LOADED"]): ?>
        <?php return; ?>
    <?php endif; ?>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
        <h3 style="margin: 0; font-size: 16px; color: #1e293b;">Журнал заявок / заметок</h3>
        <button type="button" id="custom-note-open-create" class="ui-btn ui-btn-primary ui-btn-sm">+ Новая запись</button>
    </div>

    <div style="overflow-x: auto;">
        <table id="custom-notes-table" style="width: 100%; border-collapse: collapse; font-size: 13px;">
            <thead>
                <tr style="background: #f1f5f9; color: #334155; text-align: left; border-bottom: 2px solid #cbd5e1;">
                    <th style="padding: 10px;">ID</th>
                    <th style="padding: 10px;">Заголовок</th>
                    <th style="padding: 10px;">Описание</th>
                    <th style="padding: 10px;">Статус</th>
                    <th style="padding: 10px;">Создал</th>
                    <th style="padding: 10px;">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($arResult["ITEMS"])): ?>
                    <tr id="custom-notes-empty-row">
                        <td colspan="6" style="padding: 16px; text-align: center; color: #64748b;">Записей пока нет</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($arResult["ITEMS"] as $item): ?>
                        <?php
                        $rawTitle = (string)$item["TITLE"];
                        $rawBody = (string)$item["BODY"];
                        $rawStatus = (string)$item["STATUS"];
                        ?>
                        <tr data-note-id="<?= (int)$item["ID"] ?>"
                            data-note-title="<?= htmlspecialcharsbx($rawTitle) ?>"
                            data-note-body="<?= htmlspecialcharsbx($rawBody) ?>"
                            data-note-status="<?= htmlspecialcharsbx($rawStatus) ?>"
                            style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 10px;"><?= (int)$item["ID"] ?></td>
                            <td class="note-title" style="padding: 10px; font-weight: 500;"><?= htmlspecialcharsbx($rawTitle) ?></td>
                            <td class="note-body" style="padding: 10px; color: #475569;"><?= nl2br(htmlspecialcharsbx($rawBody)) ?></td>
                            <td style="padding: 10px;">
                                <div style="display: inline-flex; gap: 6px; align-items: center;">
                                    <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-xs">
                                        <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                                        <select class="ui-ctl-element note-status-select">
                                            <?php foreach ($arResult["STATUSES"] as $st): ?>
                                                <option value="<?= htmlspecialcharsbx($st) ?>" <?= ($rawStatus === $st) ? "selected" : "" ?>>
                                                    <?= htmlspecialcharsbx($st) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <button type="button" class="ui-btn ui-btn-light-border ui-btn-xs note-save-status">OK</button>
                                </div>
                            </td>
                            <td style="padding: 10px;"><?= (int)$item["CREATED_BY"] ?></td>
                            <td style="padding: 10px; white-space: nowrap;">
                                <button type="button" class="ui-btn ui-btn-light-border ui-btn-xs note-edit-btn">Изменить</button>
                                <button type="button" class="ui-btn ui-btn-danger-light ui-btn-xs note-delete-btn">Удалить</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div id="custom-note-modal-holder" style="display: none;">
        <form id="custom-note-modal-form" style="padding: 8px 4px; width: 440px; max-width: 100%; box-sizing: border-box;">
            <input type="hidden" name="id" value="">

            <div style="margin-bottom: 12px;">
                <label style="display: block; font-size: 12px; color: #475569; margin-bottom: 4px;">Заголовок*</label>
                <div class="ui-ctl ui-ctl-textbox ui-ctl-w100">
                    <input type="text" name="title" class="ui-ctl-element" placeholder="Введите заголовок" required>
                </div>
            </div>

            <div style="margin-bottom: 12px;">
                <label style="display: block; font-size: 12px; color: #475569; margin-bottom: 4px;">Описание</label>
                <div class="ui-ctl ui-ctl-textarea ui-ctl-w100">
                    <textarea name="body" class="ui-ctl-element" rows="4" placeholder="Детали заявки или заметки"></textarea>
                </div>
            </div>

            <div style="margin-bottom: 16px;">
                <label style="display: block; font-size: 12px; color: #475569; margin-bottom: 4px;">Статус</label>
                <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                    <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                    <select name="status" class="ui-ctl-element">
                        <?php foreach ($arResult["STATUSES"] as $st): ?>
                            <option value="<?= htmlspecialcharsbx($st) ?>"><?= htmlspecialcharsbx($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" id="custom-note-modal-cancel" class="ui-btn ui-btn-link ui-btn-sm">Отмена</button>
                <button type="submit" id="custom-note-modal-submit" class="ui-btn ui-btn-primary ui-btn-sm">Сохранить</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const statuses = <?= json_encode($arResult["STATUSES"], JSON_UNESCAPED_UNICODE) ?>;

    function notify(text) {
        if (window.BX && BX.UI && BX.UI.Notification && BX.UI.Notification.Center) {
            BX.UI.Notification.Center.notify({ content: text });
        }
    }

    function escapeText(str) {
        const div = document.createElement("div");
        div.textContent = String(str == null ? "" : str);
        return div.innerHTML;
    }

    function formatMultiline(str) {
        return escapeText(str).split("\n").join("<br>");
    }

    function buildRowElement(item) {
        const tr = document.createElement("tr");
        tr.setAttribute("data-note-id", String(Number(item.ID)));
        tr.setAttribute("data-note-title", String(item.TITLE || ""));
        tr.setAttribute("data-note-body", String(item.BODY || ""));
        tr.setAttribute("data-note-status", String(item.STATUS || "NEW"));
        tr.style.borderBottom = "1px solid #e2e8f0";

        const tdId = document.createElement("td");
        tdId.style.padding = "10px";
        tdId.textContent = String(Number(item.ID));

        const tdTitle = document.createElement("td");
        tdTitle.className = "note-title";
        tdTitle.style.padding = "10px";
        tdTitle.style.fontWeight = "500";
        tdTitle.textContent = String(item.TITLE || "");

        const tdBody = document.createElement("td");
        tdBody.className = "note-body";
        tdBody.style.padding = "10px";
        tdBody.style.color = "#475569";
        tdBody.innerHTML = formatMultiline(item.BODY || "");

        const tdStatus = document.createElement("td");
        tdStatus.style.padding = "10px";

        const statusBox = document.createElement("div");
        statusBox.style.display = "inline-flex";
        statusBox.style.gap = "6px";
        statusBox.style.alignItems = "center";

        const ctlWrap = document.createElement("div");
        ctlWrap.className = "ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-xs";

        const arrow = document.createElement("div");
        arrow.className = "ui-ctl-after ui-ctl-icon-angle";

        const select = document.createElement("select");
        select.className = "ui-ctl-element note-status-select";
        for (let i = 0; i < statuses.length; i++) {
            const opt = document.createElement("option");
            opt.value = statuses[i];
            opt.textContent = statuses[i];
            if (item.STATUS === statuses[i]) {
                opt.selected = true;
            }
            select.appendChild(opt);
        }

        ctlWrap.appendChild(arrow);
        ctlWrap.appendChild(select);

        const okBtn = document.createElement("button");
        okBtn.type = "button";
        okBtn.className = "ui-btn ui-btn-light-border ui-btn-xs note-save-status";
        okBtn.textContent = "OK";

        statusBox.appendChild(ctlWrap);
        statusBox.appendChild(okBtn);
        tdStatus.appendChild(statusBox);

        const tdAuthor = document.createElement("td");
        tdAuthor.style.padding = "10px";
        tdAuthor.textContent = String(Number(item.CREATED_BY || 0));

        const tdActions = document.createElement("td");
        tdActions.style.padding = "10px";
        tdActions.style.whiteSpace = "nowrap";

        const editBtn = document.createElement("button");
        editBtn.type = "button";
        editBtn.className = "ui-btn ui-btn-light-border ui-btn-xs note-edit-btn";
        editBtn.textContent = "Изменить";

        const delBtn = document.createElement("button");
        delBtn.type = "button";
        delBtn.className = "ui-btn ui-btn-danger-light ui-btn-xs note-delete-btn";
        delBtn.style.marginLeft = "4px";
        delBtn.textContent = "Удалить";

        tdActions.appendChild(editBtn);
        tdActions.appendChild(delBtn);

        tr.appendChild(tdId);
        tr.appendChild(tdTitle);
        tr.appendChild(tdBody);
        tr.appendChild(tdStatus);
        tr.appendChild(tdAuthor);
        tr.appendChild(tdActions);

        return tr;
    }

    function initNotesApp() {
        const app = document.getElementById("custom-notes-app");
        const tbody = document.querySelector("#custom-notes-table tbody");
        const openCreateBtn = document.getElementById("custom-note-open-create");
        const modalHolder = document.getElementById("custom-note-modal-holder");
        const modalForm = document.getElementById("custom-note-modal-form");
        const cancelBtn = document.getElementById("custom-note-modal-cancel");

        let popup = null;
        let currentMode = "create";

        function hideAndParkForm() {
            if (modalForm && modalHolder) {
                modalHolder.style.display = "none";
                modalForm.style.display = "none";
                if (modalForm.parentNode !== modalHolder) {
                    modalHolder.appendChild(modalForm);
                }
            }
        }

        function closePopup() {
            if (popup) {
                popup.close();
            }
            hideAndParkForm();
        }

        function openModal(mode, data) {
            if (!window.BX || !BX.PopupWindow) {
                notify("BX.PopupWindow недоступен");
                return;
            }

            currentMode = mode;

            const idInput = modalForm.querySelector('input[name="id"]');
            const titleInput = modalForm.querySelector('input[name="title"]');
            const bodyInput = modalForm.querySelector('textarea[name="body"]');
            const statusSelect = modalForm.querySelector('select[name="status"]');

            idInput.value = data && data.id ? String(data.id) : "";
            titleInput.value = data && data.title ? data.title : "";
            bodyInput.value = data && data.body ? data.body : "";
            statusSelect.value = data && data.status ? data.status : (statuses[0] || "NEW");

            if (popup) {
                popup.destroy();
                popup = null;
            }

            modalHolder.style.display = "block";
            modalForm.style.display = "block";
            if (modalForm.parentNode !== modalHolder) {
                modalHolder.appendChild(modalForm);
            }

            const titleText = mode === "edit"
                ? "Редактирование записи #" + data.id
                : "Новая запись";

            popup = new BX.PopupWindow("custom-notes-popup", null, {
                content: modalForm,
                titleBar: titleText,
                closeIcon: true,
                autoHide: false,
                overlay: {
                    backgroundColor: "#0f172a",
                    opacity: 45
                },
                events: {
                    onAfterPopupShow: function () {
                        setTimeout(function () {
                            titleInput.focus();
                        }, 30);
                    },
                    onPopupClose: function () {
                        hideAndParkForm();
                    }
                }
            });

            popup.show();
        }

        if (openCreateBtn) {
            openCreateBtn.addEventListener("click", function (e) {
                e.preventDefault();
                openModal("create", { status: statuses[0] || "NEW" });
            });
        }

        if (cancelBtn) {
            cancelBtn.addEventListener("click", function () {
                closePopup();
            });
        }

        if (modalForm) {
            modalForm.addEventListener("submit", function (e) {
                e.preventDefault();

                const idVal = Number(modalForm.querySelector('input[name="id"]').value || 0);
                const titleVal = modalForm.querySelector('input[name="title"]').value;
                const bodyVal = modalForm.querySelector('textarea[name="body"]').value;
                const statusVal = modalForm.querySelector('select[name="status"]').value;

                const actionName = (currentMode === "edit" && idVal > 0)
                    ? "custom:notes.Controller.Note.update"
                    : "custom:notes.Controller.Note.create";

                const payload = (currentMode === "edit" && idVal > 0)
                    ? { id: idVal, title: titleVal, body: bodyVal, status: statusVal }
                    : { title: titleVal, body: bodyVal, status: statusVal };

                BX.ajax.runAction(actionName, { data: payload }).then(function (response) {
                    const item = response.data && response.data.item;
                    if (!item) return;

                    const newRow = buildRowElement(item);
                    if (currentMode === "edit" && idVal > 0) {
                        const existingRow = tbody.querySelector('tr[data-note-id="' + Number(item.ID) + '"]');
                        if (existingRow) {
                            existingRow.replaceWith(newRow);
                        }
                        notify("Запись #" + item.ID + " обновлена");
                    } else {
                        const emptyRow = document.getElementById("custom-notes-empty-row");
                        if (emptyRow) {
                            emptyRow.remove();
                        }
                        tbody.prepend(newRow);
                        notify("Запись #" + item.ID + " создана");
                    }

                    closePopup();
                }, function (response) {
                    const msg = (response.errors && response.errors[0] && response.errors[0].message) || "Ошибка сохранения";
                    notify(msg);
                });
            });
        }

        if (app) {
            app.addEventListener("click", function (e) {
                const row = e.target.closest("tr[data-note-id]");
                if (!row) return;
                const noteId = Number(row.getAttribute("data-note-id"));

                if (e.target.closest(".note-edit-btn")) {
                    e.preventDefault();
                    openModal("edit", {
                        id: noteId,
                        title: row.getAttribute("data-note-title") || "",
                        body: row.getAttribute("data-note-body") || "",
                        status: row.getAttribute("data-note-status") || (statuses[0] || "NEW")
                    });
                    return;
                }

                if (e.target.closest(".note-save-status")) {
                    const select = row.querySelector(".note-status-select");
                    BX.ajax.runAction("custom:notes.Controller.Note.updateStatus", {
                        data: { id: noteId, status: select.value }
                    }).then(function (response) {
                        const item = response.data && response.data.item;
                        if (item) {
                            row.setAttribute("data-note-status", item.STATUS);
                        }
                        notify("Статус записи #" + noteId + " обновлён");
                    }, function (response) {
                        const msg = (response.errors && response.errors[0] && response.errors[0].message) || "Ошибка обновления";
                        notify(msg);
                    });
                    return;
                }

                if (e.target.closest(".note-delete-btn")) {
                    BX.ajax.runAction("custom:notes.Controller.Note.delete", {
                        data: { id: noteId }
                    }).then(function () {
                        row.remove();
                        notify("Запись #" + noteId + " удалена");
                    }, function (response) {
                        const msg = (response.errors && response.errors[0] && response.errors[0].message) || "Ошибка удаления";
                        notify(msg);
                    });
                }
            });
        }
    }

    if (window.BX && typeof BX.ready === "function") {
        BX.ready(initNotesApp);
    } else if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initNotesApp);
    } else {
        initNotesApp();
    }
})();
</script>
