<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Loader;
use Bitrix\Main\UI\Extension;
use Bitrix\UI\Buttons\Button;
use Bitrix\UI\Buttons\Color;
use Bitrix\UI\Toolbar\Facade\Toolbar;

Extension::load(['ui.buttons', 'ui.toolbar', 'ui.sidepanel', 'ui.alerts', 'main.ui.filter']);

/** @var array $arResult */
global $APPLICATION;

$filterParams = [
    'FILTER_ID' => $arResult['FILTER_ID'],
    'GRID_ID' => $arResult['GRID_ID'],
    'FILTER' => $arResult['FILTER_DEFINITIONS'],
    'FILTER_PRESETS' => $arResult['FILTER_PRESETS'],
    'ENABLE_LIVE_SEARCH' => false,
    'ENABLE_LABEL' => true,
    'RESET_TO_DEFAULT_MODE' => true,
];

$toolbarAdded = false;
if (Loader::includeModule('ui') && class_exists(Toolbar::class)) {
    Toolbar::addFilter($filterParams);

    $refreshButton = new Button([
        'text' => 'Обновить',
        'color' => Color::LIGHT_BORDER,
        'attrs' => [
            'id' => 'bphub-refresh-btn',
            'title' => 'Обновить данные',
        ],
    ]);
    Toolbar::addButton($refreshButton);
    $toolbarAdded = true;
}

$gridRows = [];
foreach ($arResult['MY_REQUESTS'] as $req) {
    $titleHtml = $req['OPEN_IN_SLIDER']
        ? '<a href="javascript:void(0)" onclick="bpHubOpenSlider(\'' . CUtil::JSEscape($req['URL']) . '\')">' . htmlspecialcharsbx($req['TITLE']) . '</a>'
        : '<a href="' . htmlspecialcharsbx($req['URL']) . '">' . htmlspecialcharsbx($req['TITLE']) . '</a>';

    if ($req['SEMANTICS'] === 'S') {
        $badgeStyle = 'background:#e8f8ee;color:#1b7e3c;border:1px solid #a6e3bb;';
    } elseif ($req['SEMANTICS'] === 'F') {
        $badgeStyle = 'background:#fdecec;color:#a82020;border:1px solid #f5b7b7;';
    } else {
        $badgeStyle = 'background:#eef6ff;color:#1c5fa8;border:1px solid #bdd9fa;';
    }

    $statusHtml = '<span class="bphub-badge" style="' . $badgeStyle . '">' . htmlspecialcharsbx($req['STATUS']) . '</span>';

    $gridRows[] = [
        'id' => $req['ROW_ID'],
        'columns' => [
            'TITLE' => $titleHtml,
            'PROCESS_NAME' => htmlspecialcharsbx($req['PROCESS_NAME']),
            'SOURCE_LABEL' => htmlspecialcharsbx($req['SOURCE_LABEL']),
            'STATUS' => $statusHtml,
            'ASSIGNED_NAME' => htmlspecialcharsbx($req['ASSIGNED_NAME']),
            'DATE_CREATE' => htmlspecialcharsbx($req['DATE_CREATE']),
            'DATE_UPDATE' => htmlspecialcharsbx($req['DATE_UPDATE']),
        ],
    ];
}
?>

<style>
    .bphub-card-wrap {
        background: #ffffff;
        border-radius: 16px;
        padding: 20px 24px 24px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        margin-top: 16px;
    }
    .bphub-pills { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
    .bphub-pill { padding: 6px 12px; border-radius: 16px; border: 1px solid #d5dce0; background: #fff; color: #333; text-decoration: none; font-size: 13px; }
    .bphub-pill.is-active { background: #2fc6f6; border-color: #2fc6f6; color: #fff; font-weight: 600; }
    .bphub-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 14px; margin-bottom: 26px; }
    .bphub-card { background: #fff; border: 1px solid #e2e7eb; border-radius: 8px; padding: 14px 16px; display: flex; flex-direction: column; justify-content: space-between; gap: 10px; }
    .bphub-card-tag { font-size: 11px; color: #6a737f; text-transform: uppercase; letter-spacing: 0.4px; }
    .bphub-card-title { font-size: 15px; font-weight: 600; color: #20252a; }
    .bphub-section-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin: 18px 0 12px; }
    .bphub-section-title { font-size: 17px; font-weight: 600; color: #20252a; margin: 0; }
    .bphub-tabs { display: flex; gap: 8px; border-bottom: 1px solid #e2e7eb; padding-bottom: 10px; margin-bottom: 14px; }
    .bphub-tab { padding: 7px 14px; border-radius: 6px; text-decoration: none; font-size: 14px; color: #333; background: #f4f6f8; font-weight: 500; }
    .bphub-tab.is-active { background: #2067b0; color: #fff; }
    .bphub-badge { display: inline-block; padding: 3px 8px; border-radius: 10px; font-size: 12px; font-weight: 500; }
    .bphub-task-card { background: #fff; border: 1px solid #e2e7eb; border-left: 4px solid #f5b014; border-radius: 6px; padding: 12px 16px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
    .bphub-empty { text-align: center; padding: 28px 16px; background: #f8fafb; border: 1px dashed #c6cdd3; border-radius: 8px; color: #6a737f; font-size: 14px; }
    .bphub-fallback-toolbar { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; flex-wrap: wrap; }

    @media (max-width: 768px) {
        .bphub-grid { grid-template-columns: 1fr; }
        .bphub-task-card { flex-direction: column; align-items: stretch; }
        .bphub-pills { overflow-x: auto; flex-wrap: nowrap; padding-bottom: 4px; }
        .bphub-tabs { overflow-x: auto; white-space: nowrap; }
    }
</style>

<?php if (!$toolbarAdded): ?>
    <div class="bphub-fallback-toolbar">
        <?php $APPLICATION->IncludeComponent('bitrix:main.ui.filter', '', $filterParams, false); ?>
        <a
            href="<?= htmlspecialcharsbx($APPLICATION->GetCurPageParam('refresh=1', ['refresh'])) ?>"
            id="bphub-refresh-btn"
            class="ui-btn ui-btn-light-border"
        >Обновить</a>
    </div>
<?php endif; ?>

<div class="bphub-card-wrap">
    <?php if (!isset($arResult['SHOW_CATALOG']) || $arResult['SHOW_CATALOG']): ?>
        <div class="bphub-pills">
            <?php foreach ($arResult['SECTIONS'] as $code => $label): ?>
                <?php
                $url = $APPLICATION->GetCurPageParam('section=' . urlencode($code), ['section']);
                $activeClass = ($arResult['SECTION_CODE'] === $code) ? ' is-active' : '';
                ?>
                <a href="<?= htmlspecialcharsbx($url) ?>" class="bphub-pill<?= $activeClass ?>">
                    <?= htmlspecialcharsbx($label) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="bphub-section-head">
            <h2 class="bphub-section-title">Каталог процессов (<span id="bphubCatalogCount"><?= count($arResult['CATALOG']) ?></span>)</h2>
        </div>

        <?php if (empty($arResult['CATALOG'])): ?>
            <div class="bphub-empty">Подходящих процессов не найдено. Измените поиск или выберите другой раздел.</div>
        <?php else: ?>
            <div class="bphub-grid" id="bphubCatalogGrid">
                <?php foreach ($arResult['CATALOG'] as $proc): ?>
                    <div class="bphub-card" data-keywords="<?= htmlspecialcharsbx($proc['KEYWORDS']) ?>">
                        <div>
                            <div class="bphub-card-tag"><?= htmlspecialcharsbx($proc['SECTION_TITLE']) ?></div>
                            <div class="bphub-card-title"><?= htmlspecialcharsbx($proc['TITLE']) ?></div>
                        </div>
                        <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                            <?php if ($proc['SOURCE'] === 'smart'): ?>
                                <button
                                    type="button"
                                    class="ui-btn ui-btn-xs ui-btn-success"
                                    onclick="bpHubOpenSlider('<?= CUtil::JSEscape($proc['CREATE_URL']) ?>')"
                                >
                                    + Создать (CRM)
                                </button>
                                <?php if (!empty($proc['LIST_URL'])): ?>
                                    <a
                                        class="ui-btn ui-btn-xs ui-btn-light"
                                        href="<?= htmlspecialcharsbx($proc['LIST_URL']) ?>"
                                        onclick="bpHubOpenSlider('<?= CUtil::JSEscape($proc['LIST_URL']) ?>'); return false;"
                                    >
                                        Список
                                    </a>
                                <?php endif; ?>
                            <?php elseif ($proc['SOURCE'] === 'bizproc'): ?>
                                <button
                                    type="button"
                                    class="ui-btn ui-btn-xs ui-btn-success"
                                    onclick="bpHubStartBp(<?= (int)($proc['IBLOCK_ID'] ?? 0) ?>, '<?= CUtil::JSEscape($proc['TITLE'] ?? '') ?>')"
                                >
                                    + Запустить БП
                                </button>
                            <?php elseif ($proc['OPEN_IN_SLIDER']): ?>
                                <button
                                    type="button"
                                    class="ui-btn ui-btn-xs ui-btn-success"
                                    onclick="bpHubOpenSlider('<?= CUtil::JSEscape($proc['CREATE_URL']) ?>')"
                                >
                                    + Создать заявку
                                </button>
                            <?php else: ?>
                                <a class="ui-btn ui-btn-xs ui-btn-success" href="<?= htmlspecialcharsbx($proc['CREATE_URL']) ?>">
                                    + Создать заявку
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (!isset($arResult['SHOW_REQUESTS']) || $arResult['SHOW_REQUESTS']): ?>
        <div class="bphub-tabs">
            <a
                href="<?= htmlspecialcharsbx($APPLICATION->GetCurPageParam('tab=my', ['tab'])) ?>"
                class="bphub-tab<?= $arResult['ACTIVE_TAB'] === 'my' ? ' is-active' : '' ?>"
            >
                Мои заявки (<?= (int)$arResult['MY_REQUESTS_TOTAL'] ?>)
            </a>
            <?php if ($arResult['SHOW_TASKS_TAB']): ?>
                <a
                    href="<?= htmlspecialcharsbx($APPLICATION->GetCurPageParam('tab=tasks', ['tab'])) ?>"
                    class="bphub-tab<?= $arResult['ACTIVE_TAB'] === 'tasks' ? ' is-active' : '' ?>"
                >
                    На согласовании (<?= (int)($arResult['PENDING_TASKS_TOTAL'] ?? count($arResult['PENDING_TASKS'])) ?>)
                </a>
            <?php endif; ?>
        </div>

        <?php if ($arResult['ACTIVE_TAB'] === 'tasks' && $arResult['SHOW_TASKS_TAB']): ?>
            <?php if (empty($arResult['PENDING_TASKS'])): ?>
                <div class="bphub-empty">Активных заданий на согласовании нет.</div>
            <?php else: ?>
                <?php foreach ($arResult['PENDING_TASKS'] as $task): ?>
                    <div class="bphub-task-card">
                        <div>
                            <div><strong><?= htmlspecialcharsbx($task['NAME']) ?></strong></div>
                            <?php if ($task['DOCUMENT_NAME'] !== ''): ?>
                                <div><?= htmlspecialcharsbx($task['DOCUMENT_NAME']) ?></div>
                            <?php endif; ?>
                            <?php if ($task['MODIFIED'] !== ''): ?>
                                <small>Обновлено: <?= htmlspecialcharsbx($task['MODIFIED']) ?></small>
                            <?php endif; ?>
                        </div>
                        <button
                            type="button"
                            class="ui-btn ui-btn-xs ui-btn-primary"
                            onclick="bpHubOpenSlider('<?= CUtil::JSEscape($task['TASK_URL']) ?>')"
                        >
                            Открыть задание
                        </button>
                    </div>
                <?php endforeach; ?>

                <?php if (!empty($arResult['PENDING_TASKS_NAV']) && $arResult['PENDING_TASKS_TOTAL'] > $arResult['PAGE_SIZE']): ?>
                    <?php $APPLICATION->IncludeComponent(
                        'bitrix:main.pagenavigation',
                        '',
                        [
                            'NAV_OBJECT' => $arResult['PENDING_TASKS_NAV'],
                            'SEPARATE' => 'N',
                        ],
                        false
                    ); ?>
                <?php endif; ?>
            <?php endif; ?>
        <?php else: ?>
            <?php
            $APPLICATION->IncludeComponent(
                'bitrix:main.ui.grid',
                '',
                [
                    'GRID_ID' => $arResult['GRID_ID'],
                    'COLUMNS' => [
                        ['id' => 'TITLE', 'name' => 'Заявка / Суть', 'sort' => 'TITLE', 'default' => true],
                        ['id' => 'PROCESS_NAME', 'name' => 'Процесс', 'sort' => 'PROCESS_NAME', 'default' => true],
                        ['id' => 'SOURCE_LABEL', 'name' => 'Источник', 'sort' => 'SOURCE_LABEL', 'default' => true],
                        ['id' => 'STATUS', 'name' => 'Статус / Стадия', 'sort' => 'STATUS', 'default' => true],
                        ['id' => 'ASSIGNED_NAME', 'name' => 'Ответственный', 'sort' => 'ASSIGNED_NAME', 'default' => true],
                        ['id' => 'DATE_CREATE', 'name' => 'Создана', 'sort' => 'DATE_CREATE', 'default' => true],
                        ['id' => 'DATE_UPDATE', 'name' => 'Обновлена', 'sort' => 'DATE_UPDATE', 'default' => false],
                    ],
                    'ROWS' => $gridRows,
                    'TOTAL_ROWS_COUNT' => (int)$arResult['MY_REQUESTS_TOTAL'],
                    'SHOW_ROW_CHECKBOXES' => false,
                    'NAV_OBJECT' => $arResult['NAV_OBJECT'],
                    'AJAX_MODE' => 'N',
                    'ALLOW_COLUMNS_SORT' => true,
                    'ALLOW_COLUMNS_RESIZE' => true,
                    'ALLOW_HORIZONTAL_SCROLL' => true,
                    'PAGE_SIZES' => [
                        ['NAME' => '10', 'VALUE' => '10'],
                        ['NAME' => '20', 'VALUE' => '20'],
                        ['NAME' => '50', 'VALUE' => '50'],
                    ],
                    'DEFAULT_PAGE_SIZE' => (int)$arResult['PAGE_SIZE'],
                ]
            );
            ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
function bpHubOpenSlider(url) {
    if (window.BX && BX.SidePanel && BX.SidePanel.Instance) {
        BX.SidePanel.Instance.open(url, {
            width: 820,
            cacheable: false,
            allowChangeHistory: false,
            events: {
                onCloseComplete: function() {
                    try {
                        var u = new URL(window.location.href);
                        u.searchParams.set('refresh', '1');
                        u.searchParams.delete('action');
                        u.searchParams.delete('iblock_id');
                        u.searchParams.delete('IFRAME');
                        window.location.href = u.toString();
                    } catch (e) {
                        window.location.reload();
                    }
                }
            }
        });
    } else {
        window.location.href = url;
    }
}

function bpHubStartBp(iblockId, title) {
    iblockId = parseInt(iblockId, 10);
    if (!iblockId) {
        bpHubOpenSlider('/bizproc/start/');
        return;
    }
    if (window.BX && BX.Runtime && typeof BX.Runtime.loadExtension === 'function') {
        BX.Runtime.loadExtension('lists.element.creation-guide').then(function(ext) {
            var guide = ext && ext.CreationGuide;
            if (guide && typeof guide.open === 'function') {
                guide.open({
                    iBlockTypeId: 'bitrix_processes',
                    iBlockId: iblockId,
                    analyticsP1: title || ''
                });
            } else {
                bpHubOpenSlider('/bp-2-0/?action=create_bp&iblock_id=' + iblockId);
            }
        }).catch(function() {
            bpHubOpenSlider('/bp-2-0/?action=create_bp&iblock_id=' + iblockId);
        });
    } else {
        bpHubOpenSlider('/bp-2-0/?action=create_bp&iblock_id=' + iblockId);
    }
}

if (typeof BX !== 'undefined') {
    BX.ready(function() {
        var filterId = '<?= CUtil::JSEscape($arResult['FILTER_ID']) ?>';
        var grid = document.getElementById('bphubCatalogGrid');
        var counter = document.getElementById('bphubCatalogCount');

        function filterCardsByText(text) {
            if (!grid) return;
            var q = (text || '').trim().toLowerCase();
            var cards = grid.querySelectorAll('.bphub-card');
            var visible = 0;
            cards.forEach(function(card) {
                var kw = (card.getAttribute('data-keywords') || '').toLowerCase();
                var match = (q === '' || kw.indexOf(q) !== -1);
                card.style.display = match ? '' : 'none';
                if (match) visible++;
            });
            if (counter) counter.textContent = String(visible);
        }

        document.addEventListener('input', function(e) {
            var t = e.target;
            if (t && t.matches && (
                t.matches('.main-ui-filter-search input') ||
                t.matches('.main-ui-filter-search-square input')
            )) {
                filterCardsByText(t.value);
            }
        });

        BX.addCustomEvent('BX.Main.Filter:apply', function(appliedFilterId) {
            if (appliedFilterId !== filterId) return;
            try {
                var u = new URL(window.location.href);
                u.searchParams.set('refresh', '1');
                window.location.href = u.toString();
            } catch (err) {
                window.location.reload();
            }
        });

        document.addEventListener('click', function(e) {
            var btn = e.target && e.target.closest ? e.target.closest('#bphub-refresh-btn') : null;
            if (btn) {
                e.preventDefault();
                try {
                    var u = new URL(window.location.href);
                    u.searchParams.set('refresh', '1');
                    window.location.href = u.toString();
                } catch (err) {
                    window.location.reload();
                }
            }
        });

        BX.addCustomEvent('SidePanel.Slider:onMessage', function(event) {
            try {
                var compat = event && event.getCompatData ? event.getCompatData() : null;
                var sliderEvent = compat && compat[0] ? compat[0] : null;
                if (sliderEvent && typeof sliderEvent.getEventId === 'function' &&
                    sliderEvent.getEventId() === 'BX.Lists.Element.CreationGuide:onElementCreated') {
                    setTimeout(function() {
                        var u = new URL(window.location.href);
                        u.searchParams.set('refresh', '1');
                        window.location.href = u.toString();
                    }, 300);
                }
            } catch (e) {}
        });
    });
}
</script>