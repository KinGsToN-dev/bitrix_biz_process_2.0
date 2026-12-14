<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Context;
use Bitrix\Main\Data\Cache;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Loader;
use Bitrix\Main\UI\PageNavigation;
use Bitrix\Main\UI\Filter\Options as FilterOptions;
use Bitrix\Crm\Model\Dynamic\TypeTable;
use Bitrix\Crm\Service\Container;
use Bitrix\Intranet\CustomSection\Entity\CustomSectionTable;
use Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable;

class CBphubHubComponent extends CBitrixComponent
{
    public const CACHE_VERSION = 'v6';

    private int $userId = 0;

    public function onPrepareComponentParams($arParams): array
    {
        $arParams['PAGE_SIZE'] = max(5, min(200, (int)($arParams['PAGE_SIZE'] ?? 20)));
        $arParams['ITEMS_LIMIT_PER_SOURCE'] = max(10, min(500, (int)($arParams['ITEMS_LIMIT_PER_SOURCE'] ?? 100)));
        $arParams['SHOW_TASKS_TAB'] = (($arParams['SHOW_TASKS_TAB'] ?? 'Y') === 'Y') ? 'Y' : 'N';
        $arParams['SHOW_CATALOG'] = (($arParams['SHOW_CATALOG'] ?? 'Y') === 'Y') ? 'Y' : 'N';
        $arParams['SHOW_REQUESTS'] = (($arParams['SHOW_REQUESTS'] ?? 'Y') === 'Y') ? 'Y' : 'N';
        $arParams['START_MODE'] = (string)($arParams['START_MODE'] ?? 'creation_guide');
        $arParams['CHECK_ADD_PERMISSIONS'] = (($arParams['CHECK_ADD_PERMISSIONS'] ?? 'Y') === 'Y') ? 'Y' : 'N';
        $arParams['PROCESSES_IBLOCK_TYPE'] = (string)($arParams['PROCESSES_IBLOCK_TYPE'] ?? 'bitrix_processes');
        $arParams['PROCESSES_BASE_URL'] = (string)($arParams['PROCESSES_BASE_URL'] ?? '/bizproc/processes/');
        $arParams['CACHE_TIME'] = isset($arParams['CACHE_TIME']) ? (int)$arParams['CACHE_TIME'] : 120;
        $arParams['EXTRA_PROCESSES'] = is_array($arParams['EXTRA_PROCESSES'] ?? null) ? $arParams['EXTRA_PROCESSES'] : [];

        return $arParams;
    }

    public function executeComponent(): void
    {
        $this->userId = (int)CurrentUser::get()->getId();
        if ($this->userId <= 0) {
            global $USER;
            $this->userId = (int)($USER ? $USER->GetID() : 0);
        }

        if ($this->userId <= 0) {
            ShowError('Не удалось определить текущего пользователя.');
            return;
        }

        $request = Context::getCurrent()->getRequest();
        $action = (string)$request->getQuery('action');

        // Режим 1: Слайдерная форма создания и запуска БП (fallback)
        if ($action === 'create_bp') {
            $iblockId = (int)$request->getQuery('iblock_id');
            $this->handleCreateBpAction($iblockId);
            return;
        }

        // Режим 2: Основной хаб (каталог + реестр + задания)
        $sectionCode = (string)($request->getQuery('section') ?: 'all');
        $activeTab = (string)($request->getQuery('tab') ?: 'my');
        if ($activeTab === 'tasks' && $this->arParams['SHOW_TASKS_TAB'] !== 'Y') {
            $activeTab = 'my';
        }
        $forceRefresh = ($request->getQuery('refresh') === '1');

        $filterId = 'bphub_hub_filter_' . $this->userId;
        $gridId = 'bphub_hub_grid_' . $this->userId;

        $filterDefinitions = $this->getFilterDefinitions();
        $filterPresets = $this->getFilterPresets();

        $filterOptions = new FilterOptions($filterId, $filterPresets);
        $filterData = $filterOptions->getFilter($filterDefinitions);

        $allCatalog = $this->buildCatalog();
        $sections = ['all' => 'Все разделы'];
        foreach ($allCatalog as $item) {
            $sections[$item['SECTION_CODE']] = $item['SECTION_TITLE'];
        }

        $catalogSearch = trim((string)($filterData['FIND'] ?? $request->getQuery('q') ?? ''));
        $filteredCatalog = $this->filterCatalog($allCatalog, $catalogSearch, $sectionCode);

        $rawRequests = $this->getCachedRequests($forceRefresh);
        $filteredRequests = $this->applyUiFilter($rawRequests, $filterData);

        $nav = new PageNavigation('bphub_requests_nav');
        $nav->allowAllRecords(false)
            ->setPageSize($this->arParams['PAGE_SIZE'])
            ->initFromUri();
        $nav->setRecordCount(count($filteredRequests));

        $pagedRequests = array_slice(
            $filteredRequests,
            $nav->getOffset(),
            $nav->getLimit()
        );

        $pendingTasks = [];
        $pendingTasksTotal = 0;
        $pendingTasksNav = null;
        if ($this->arParams['SHOW_TASKS_TAB'] === 'Y') {
            $allPendingTasks = $this->getPendingTasks();
            $pendingTasksTotal = count($allPendingTasks);
            $pendingTasksNav = new PageNavigation('bphub_tasks_nav');
            $pendingTasksNav->allowAllRecords(false)
                ->setPageSize($this->arParams['PAGE_SIZE'])
                ->initFromUri();
            $pendingTasksNav->setRecordCount($pendingTasksTotal);
            $pendingTasks = array_slice(
                $allPendingTasks,
                $pendingTasksNav->getOffset(),
                $pendingTasksNav->getLimit()
            );
        }

        $this->arResult = [
            'USER_ID' => $this->userId,
            'SECTION_CODE' => $sectionCode,
            'ACTIVE_TAB' => $activeTab,
            'SECTIONS' => $sections,
            'CATALOG' => $filteredCatalog,
            'MY_REQUESTS' => $pagedRequests,
            'MY_REQUESTS_TOTAL' => count($filteredRequests),
            'PENDING_TASKS' => $pendingTasks,
            'PENDING_TASKS_TOTAL' => $pendingTasksTotal,
            'PENDING_TASKS_NAV' => $pendingTasksNav,
            'SHOW_CATALOG' => $this->arParams['SHOW_CATALOG'] === 'Y',
            'SHOW_REQUESTS' => $this->arParams['SHOW_REQUESTS'] === 'Y',
            'START_MODE' => $this->arParams['START_MODE'],
            'FILTER_ID' => $filterId,
            'FILTER_DEFINITIONS' => $filterDefinitions,
            'FILTER_PRESETS' => $filterPresets,
            'GRID_ID' => $gridId,
            'NAV_OBJECT' => $nav,
            'PAGE_SIZE' => $this->arParams['PAGE_SIZE'],
            'SHOW_TASKS_TAB' => $this->arParams['SHOW_TASKS_TAB'] === 'Y',
        ];

        $this->includeComponentTemplate();
    }

    private function handleCreateBpAction(int $iblockId): void
    {
        if (!Loader::includeModule('iblock')) {
            ShowError('Модуль iblock не подключен.');
            return;
        }

        $iblock = \CIBlock::GetList(
            [],
            [
                '=ID' => $iblockId,
                '=IBLOCK_TYPE_ID' => $this->arParams['PROCESSES_IBLOCK_TYPE'],
                '=ACTIVE' => 'Y',
            ]
        )->Fetch();

        if (!$iblock) {
            ShowError('Бизнес-процесс не найден или неактивен.');
            return;
        }

        $checkPerms = ($this->arParams['CHECK_ADD_PERMISSIONS'] === 'Y');
        if ($checkPerms && !\CIBlockSectionRights::UserHasRightTo($iblockId, 0, 'section_element_bind')) {
            ShowError('У вас нет прав на запуск этого бизнес-процесса.');
            return;
        }

        $properties = $this->getIblockProperties($iblockId);
        $wfTemplates = $this->getIblockWorkflowTemplates($iblockId);
        $usersList = $this->getActiveUsersList();

        $request = Context::getCurrent()->getRequest();
        $errors = [];
        $createdElementId = 0;
        $iblockFields = \CIBlock::GetFields($iblockId);
        $needActiveFrom = (($iblockFields['ACTIVE_FROM']['IS_REQUIRED'] ?? 'N') === 'Y');
        $needActiveTo   = (($iblockFields['ACTIVE_TO']['IS_REQUIRED'] ?? 'N') === 'Y');

        $submittedValues = [
            'NAME' => '',
            'PREVIEW_TEXT' => '',
            'PROPS' => [],
            'WF_PARAMS' => [],
            'ACTIVE_FROM' => '',
            'ACTIVE_TO' => '',
        ];

        if ($request->isPost() && check_bitrix_sessid()) {
            $postData = $request->getPostList()->toArray();
            $submittedValues['NAME'] = trim((string)($postData['NAME'] ?? ''));
            $submittedValues['PREVIEW_TEXT'] = trim((string)($postData['PREVIEW_TEXT'] ?? ''));
            $submittedValues['PROPS'] = is_array($postData['PROPS'] ?? null) ? $postData['PROPS'] : [];
            $submittedValues['WF_PARAMS'] = is_array($postData['WF_PARAMS'] ?? null) ? $postData['WF_PARAMS'] : [];
            $submittedValues['ACTIVE_FROM'] = trim((string)($postData['ACTIVE_FROM'] ?? ''));
            $submittedValues['ACTIVE_TO'] = trim((string)($postData['ACTIVE_TO'] ?? ''));

            $propValues = [];
            foreach ($properties as $prop) {
                $propId = (int)$prop['ID'];
                $propCode = (string)$prop['CODE'];
                $rawVal = $submittedValues['PROPS'][$propId] ?? null;

                if ($prop['PROPERTY_TYPE'] === 'D') {
                    $val = is_array($rawVal) ? trim((string)reset($rawVal)) : trim((string)$rawVal);
                    if ($val !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
                        $val = date('d.m.Y', strtotime($val));
                    }
                    if ($prop['IS_REQUIRED'] === 'Y' && $val === '') {
                        $errors[] = 'Заполните обязательное поле: ' . $prop['NAME'];
                    }
                    if ($val !== '') {
                        $propValues[$propId] = $val;
                    }
                    continue;
                }

                if ($prop['PROPERTY_TYPE'] === 'F') {
                    $fileArr = $_FILES['PROPS_FILE_' . $propId] ?? null;
                    if (is_array($fileArr) && !empty($fileArr['tmp_name'])) {
                        $propValues[$propId] = $fileArr;
                    } elseif ($prop['IS_REQUIRED'] === 'Y') {
                        $errors[] = 'Заполните обязательное поле: ' . $prop['NAME'];
                    }
                    continue;
                }

                if ($prop['USER_TYPE'] === 'HTML') {
                    $textVal = trim((string)$rawVal);
                    if ($prop['IS_REQUIRED'] === 'Y' && $textVal === '') {
                        $errors[] = 'Заполните обязательное поле: ' . $prop['NAME'];
                    }
                    if ($textVal !== '') {
                        $propValues[$propId] = ['VALUE' => ['TEXT' => $textVal, 'TYPE' => 'TEXT']];
                    }
                    continue;
                }

                if ($prop['MULTIPLE'] === 'Y') {
                    $vals = is_array($rawVal) ? array_filter(array_map('trim', $rawVal), static fn($v) => $v !== '') : [];
                    if ($prop['IS_REQUIRED'] === 'Y' && empty($vals)) {
                        $errors[] = 'Заполните обязательное поле: ' . $prop['NAME'];
                    }
                    if (!empty($vals)) {
                        $propValues[$propId] = $vals;
                    }
                } else {
                    $val = is_array($rawVal) ? trim((string)reset($rawVal)) : trim((string)$rawVal);
                    if ($prop['IS_REQUIRED'] === 'Y' && $val === '') {
                        $errors[] = 'Заполните обязательное поле: ' . $prop['NAME'];
                    }
                    if ($val !== '') {
                        $propValues[$propId] = $val;
                    }
                }
            }

            // Проверяем обязательные параметры шаблонов БП
            $wfParametersNormalized = [];
            foreach ($wfTemplates as $tpl) {
                $tplId = (int)$tpl['ID'];
                foreach ($tpl['PARAMETERS'] as $paramKey => $paramMeta) {
                    $pVal = trim((string)($submittedValues['WF_PARAMS'][$tplId][$paramKey] ?? ''));
                    if (!empty($paramMeta['Required']) && $pVal === '') {
                        $errors[] = 'Заполните параметр процесса: ' . ($paramMeta['Name'] ?? $paramKey);
                    }
                    if ($pVal !== '') {
                        if (($paramMeta['Type'] ?? '') === 'user') {
                            $wfParametersNormalized[$tplId][$paramKey] = 'user_' . (int)$pVal;
                        } else {
                            $wfParametersNormalized[$tplId][$paramKey] = $pVal;
                        }
                    }
                }
            }

            if ($submittedValues['NAME'] === '') {
                $userName = $usersList[$this->userId] ?? ('Сотрудник #' . $this->userId);
                $submittedValues['NAME'] = $iblock['NAME'] . ' — ' . $userName . ' (' . date('d.m.Y') . ')';
            }

            if (empty($errors)) {
                // Поддержка стандартных полей ACTIVE_FROM / ACTIVE_TO
                $datePropsValues = [];
                foreach ($properties as $prop) {
                    if (($prop['PROPERTY_TYPE'] ?? '') === 'D') {
                        $pid = (int)$prop['ID'];
                        if (!empty($propValues[$pid])) {
                            $dv = $propValues[$pid];
                            if (is_array($dv)) {
                                $dv = reset($dv);
                            }
                            $datePropsValues[] = (string)$dv;
                        }
                    }
                }

                $activeFrom = $submittedValues['ACTIVE_FROM'];
                $activeTo   = $submittedValues['ACTIVE_TO'];

                if ($needActiveFrom && $activeFrom === '') {
                    $activeFrom = $datePropsValues[0] ?? date('d.m.Y H:i:s');
                }
                if ($needActiveTo && $activeTo === '') {
                    $activeTo = $datePropsValues[1] ?? date('d.m.Y 23:59:59', strtotime('+1 day'));
                }

                $normalizeDate = static function (string $val): string {
                    $val = trim($val);
                    if ($val === '') {
                        return '';
                    }
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
                        return date('d.m.Y 00:00:00', strtotime($val));
                    }
                    if (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $val)) {
                        return $val . ' 00:00:00';
                    }
                    return $val;
                };

                $el = new \CIBlockElement();
                $fields = [
                    'IBLOCK_ID' => $iblockId,
                    'ACTIVE' => 'Y',
                    'NAME' => $submittedValues['NAME'],
                    'PREVIEW_TEXT' => $submittedValues['PREVIEW_TEXT'],
                    'CREATED_BY' => $this->userId,
                    'MODIFIED_BY' => $this->userId,
                    'PROPERTY_VALUES' => $propValues,
                ];
                if ($needActiveFrom && $activeFrom !== '') {
                    $fields['ACTIVE_FROM'] = $normalizeDate($activeFrom);
                    $fields['DATE_ACTIVE_FROM'] = $fields['ACTIVE_FROM'];
                }
                if ($needActiveTo && $activeTo !== '') {
                    $fields['ACTIVE_TO'] = $normalizeDate($activeTo);
                    $fields['DATE_ACTIVE_TO'] = $fields['ACTIVE_TO'];
                }

                $newId = (int)$el->Add($fields, false, true, true);
                if ($newId <= 0) {
                    $errors[] = strip_tags((string)$el->LAST_ERROR) ?: 'Ошибка создания элемента заявки.';
                    AddMessage2Log('BPHUB ADD ERROR: ' . (string)$el->LAST_ERROR . ' fields=' . json_encode($fields, JSON_UNESCAPED_UNICODE), 'bphub');
                } else {
                    $createdElementId = $newId;

                    // Запускаем привязанные бизнес-процессы на создание документа
                    if (Loader::includeModule('bizproc')) {
                        Loader::includeModule('lists');

                        $docVariants = [
                            ['iblock', 'CIBlockDocument', 'iblock_' . $iblockId],
                            ['lists', 'BizprocDocumentLists', 'iblock_' . $iblockId],
                            ['lists', \Bitrix\Lists\BizprocDocumentLists::class, 'iblock_' . $iblockId],
                        ];

                        $chosenDocType = $docVariants[0];
                        $existingStates = [];
                        foreach ($docVariants as $variant) {
                            $states = \CBPDocument::GetDocumentStates(
                                $variant,
                                [$variant[0], $variant[1], $newId]
                            );
                            if (!empty($states)) {
                                $existingStates = $states;
                                $chosenDocType = $variant;
                                break;
                            }
                        }

                        // Если БП ещё не стартовал автоматически — запускаем
                        if (empty($existingStates)) {
                            $documentId = [$chosenDocType[0], $chosenDocType[1], $newId];

                            if (!empty($wfTemplates)) {
                                foreach ($wfTemplates as $tpl) {
                                    $tplId = (int)$tpl['ID'];
                                    $wfErrors = [];
                                    $paramsForTpl = $wfParametersNormalized[$tplId] ?? [];
                                    $paramsForTpl['TargetUser'] = 'user_' . $this->userId;

                                    \CBPDocument::StartWorkflow(
                                        $tplId,
                                        $documentId,
                                        $paramsForTpl,
                                        $wfErrors
                                    );

                                    if (!empty($wfErrors)) {
                                        foreach ($wfErrors as $wfErr) {
                                            $errors[] = (string)($wfErr['message'] ?? 'Ошибка запуска БП');
                                        }
                                    }
                                }
                            } else {
                                $autoErrors = [];
                                \CBPDocument::AutoStartWorkflows(
                                    $chosenDocType,
                                    \CBPDocumentEventType::Create,
                                    $documentId,
                                    ['TargetUser' => 'user_' . $this->userId],
                                    $autoErrors
                                );
                            }
                        }
                    }

                    // Сбрасываем кеш заявок пользователя
                    $cache = Cache::createInstance();
                    $cache->cleanDir('bphub/hub/u_' . $this->userId);
                }
            }
        }

        $hasDateProps = false;
        foreach ($properties as $p) {
            if (($p['PROPERTY_TYPE'] ?? '') === 'D') {
                $hasDateProps = true;
                break;
            }
        }

        $this->arResult = [
            'MODE' => 'create_bp',
            'IBLOCK' => $iblock,
            'IBLOCK_FIELDS' => $iblockFields ?? [],
            'SHOW_ACTIVE_FIELDS' => !$hasDateProps,
            'PROPERTIES' => $properties,
            'WF_TEMPLATES' => $wfTemplates,
            'USERS_LIST' => $usersList,
            'USER_ID' => $this->userId,
            'ERRORS' => $errors,
            'CREATED_ELEMENT_ID' => $createdElementId,
            'VALUES' => $submittedValues,
        ];

        $this->includeComponentTemplate('create_bp');
    }

    private function getIblockProperties(int $iblockId): array
    {
        $props = [];
        $rsProps = \CIBlockProperty::GetList(
            ['SORT' => 'ASC', 'ID' => 'ASC'],
            ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']
        );

        while ($prop = $rsProps->Fetch()) {
            $propId = (int)$prop['ID'];
            $enumItems = [];
            if ($prop['PROPERTY_TYPE'] === 'L') {
                $rsEnums = \CIBlockPropertyEnum::GetList(
                    ['SORT' => 'ASC', 'VALUE' => 'ASC'],
                    ['IBLOCK_ID' => $iblockId, 'PROPERTY_ID' => $propId]
                );
                while ($enum = $rsEnums->Fetch()) {
                    $enumItems[] = [
                        'ID' => (int)$enum['ID'],
                        'VALUE' => (string)$enum['VALUE'],
                        'DEF' => (string)$enum['DEF'],
                    ];
                }
            }
            $prop['ENUM_ITEMS'] = $enumItems;
            $props[] = $prop;
        }

        return $props;
    }

    private function getIblockWorkflowTemplates(int $iblockId): array
    {
        $templates = [];
        if (!Loader::includeModule('bizproc') || !class_exists(WorkflowTemplateTable::class)) {
            return $templates;
        }

        $docSuffix = 'iblock_' . $iblockId;
        $rows = WorkflowTemplateTable::getList([
            'select' => ['ID', 'NAME', 'AUTO_EXECUTE', 'PARAMETERS', 'DOCUMENT_TYPE'],
        ]);

        while ($row = $rows->fetch()) {
            $docType = $row['DOCUMENT_TYPE'] ?? [];
            $matched = false;

            if (is_array($docType)) {
                foreach ($docType as $part) {
                    if ((string)$part === $docSuffix) {
                        $matched = true;
                        break;
                    }
                }
            } elseif (is_string($docType) && strpos($docType, $docSuffix) !== false) {
                $matched = true;
            }

            if (!$matched) {
                continue;
            }

            $autoExec = (int)($row['AUTO_EXECUTE'] ?? 0);
            if (($autoExec & 1) === 1 || $autoExec === 0) {
                $params = is_array($row['PARAMETERS'] ?? null) ? $row['PARAMETERS'] : [];
                $templates[] = [
                    'ID' => (int)$row['ID'],
                    'NAME' => (string)$row['NAME'],
                    'AUTO_EXECUTE' => $autoExec,
                    'PARAMETERS' => $params,
                    'DOCUMENT_TYPE' => is_array($docType) ? $docType : [],
                ];
            }
        }

        return $templates;
    }

    private function getActiveUsersList(): array
    {
        $map = [];
        $rsUsers = \CUser::GetList(
            ['LAST_NAME' => 'ASC', 'NAME' => 'ASC'],
            ['ACTIVE' => 'Y'],
            ['FIELDS' => ['ID', 'NAME', 'LAST_NAME', 'LOGIN']]
        );

        while ($u = $rsUsers->Fetch()) {
            $fullName = trim((string)($u['LAST_NAME'] ?? '') . ' ' . (string)($u['NAME'] ?? ''));
            $map[(int)$u['ID']] = $fullName !== '' ? $fullName : (string)$u['LOGIN'];
        }

        return $map;
    }

    private function getFilterDefinitions(): array
    {
        return [
            [
                'id' => 'ROLE',
                'name' => 'Моя роль',
                'type' => 'list',
                'items' => [
                    'created' => 'Запущены мной',
                    'assigned' => 'Я ответственный',
                ],
                'default' => true,
            ],
            [
                'id' => 'STATE_GROUP',
                'name' => 'Статус',
                'type' => 'list',
                'items' => [
                    'in_work' => 'В работе',
                    'completed' => 'Завершены',
                    'failed' => 'Отклонены / Ошибка',
                ],
                'default' => true,
            ],
            [
                'id' => 'SOURCE',
                'name' => 'Источник',
                'type' => 'list',
                'items' => [
                    'smart' => 'Смарт-процесс',
                    'bizproc' => 'Бизнес-процесс',
                ],
                'default' => true,
            ],
            [
                'id' => 'ASSIGNED_BY_ID',
                'name' => 'Ответственный',
                'type' => 'dest_selector',
                'params' => [
                    'apiVersion' => 3,
                    'context' => 'BPHUB_FILTER_ASSIGNED',
                    'multiple' => 'N',
                    'contextCode' => 'U',
                    'enableAll' => 'N',
                    'enableSonetgroups' => 'N',
                    'allowEmailInvitation' => 'N',
                    'departmentSelectDisable' => 'Y',
                    'isNumeric' => 'Y',
                    'prefix' => 'U',
                ],
                'default' => true,
            ],
        ];
    }

    private function getFilterPresets(): array
    {
        return [
            'in_work' => [
                'name' => 'В работе',
                'default' => false,
                'fields' => [
                    'STATE_GROUP' => 'in_work',
                ],
            ],
            'started_by_me' => [
                'name' => 'Запущены мной',
                'default' => false,
                'fields' => [
                    'ROLE' => 'created',
                ],
            ],
            'i_am_assigned' => [
                'name' => 'Я исполнитель',
                'default' => false,
                'fields' => [
                    'ROLE' => 'assigned',
                ],
            ],
            'completed' => [
                'name' => 'Завершены',
                'default' => false,
                'fields' => [
                    'STATE_GROUP' => 'completed',
                ],
            ],
        ];
    }

    private function buildCatalog(): array
    {
        $items = [];
        $checkPerms = ($this->arParams['CHECK_ADD_PERMISSIONS'] === 'Y');
        global $APPLICATION;
        $curPage = $APPLICATION ? $APPLICATION->GetCurPage() : '/bp-2-0/';

        // 1. Смарт-процессы CRM и цифровых рабочих мест
        if (Loader::includeModule('crm')) {
            try {
                $sectionsMap = $this->getCustomSectionsMap();
                $userPermissions = Container::getInstance()->getUserPermissions();

                $rows = TypeTable::getList([
                    'order' => ['TITLE' => 'ASC'],
                    'select' => ['ID', 'ENTITY_TYPE_ID', 'TITLE', 'CODE', 'CUSTOM_SECTION_ID'],
                ]);

                while ($row = $rows->fetch()) {
                    $entityTypeId = (int)$row['ENTITY_TYPE_ID'];

                    if ($checkPerms && method_exists($userPermissions, 'entityType')) {
                        if (!$userPermissions->entityType()->canAddItems($entityTypeId)) {
                            continue;
                        }
                    }

                    $sectionId = (int)($row['CUSTOM_SECTION_ID'] ?? 0);
                    $sectionTitle = ($sectionId > 0 && isset($sectionsMap[$sectionId]))
                        ? $sectionsMap[$sectionId]['TITLE']
                        : 'CRM / Смарт-процессы';
                    $currentSectionCode = ($sectionId > 0 && isset($sectionsMap[$sectionId]))
                        ? $sectionsMap[$sectionId]['CODE']
                        : 'crm';

                    $items[] = [
                        'ID' => 'smart_' . $entityTypeId,
                        'SOURCE' => 'smart',
                        'ENTITY_TYPE_ID' => $entityTypeId,
                        'TITLE' => (string)$row['TITLE'],
                        'CODE' => (string)$row['CODE'],
                        'SECTION_CODE' => $currentSectionCode,
                        'SECTION_TITLE' => $sectionTitle,
                        'CREATE_URL' => '/crm/type/' . $entityTypeId . '/details/0/',
                        'LIST_URL' => '/crm/type/' . $entityTypeId . '/list/',
                        'OPEN_IN_SLIDER' => true,
                        'KEYWORDS' => mb_strtolower((string)$row['TITLE'] . ' ' . (string)$row['CODE'] . ' ' . $sectionTitle),
                    ];
                }
            } catch (\Throwable $e) {
                AddMessage2Log('BpHub CRM catalog error: ' . $e->getMessage(), 'bphub');
            }
        }

        // 2. Бизнес-процессы (bitrix_processes) — только реальные БП с привязанными шаблонами
        if (Loader::includeModule('iblock')) {
            try {
                $templatesByIblock = [];
                if (Loader::includeModule('bizproc') && class_exists(\Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable::class)) {
                    $tplRows = \Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable::getList([
                        'select' => ['ID', 'DOCUMENT_TYPE'],
                    ]);
                    while ($tplRow = $tplRows->fetch()) {
                        $dt = is_array($tplRow['DOCUMENT_TYPE'])
                            ? implode('|', $tplRow['DOCUMENT_TYPE'])
                            : (string)$tplRow['DOCUMENT_TYPE'];
                        if (preg_match('/iblock_(\d+)/', $dt, $m)) {
                            $templatesByIblock[(int)$m[1]][] = (int)$tplRow['ID'];
                        }
                    }
                }

                $iblockFilter = [
                    '=IBLOCK_TYPE_ID' => $this->arParams['PROCESSES_IBLOCK_TYPE'],
                    '=ACTIVE' => 'Y',
                    'CHECK_PERMISSIONS' => $checkPerms ? 'Y' : 'N',
                    'MIN_PERMISSION' => 'R',
                ];

                $rsIblocks = \CIBlock::GetList(['SORT' => 'ASC', 'NAME' => 'ASC'], $iblockFilter);
                while ($ib = $rsIblocks->Fetch()) {
                    $iblockId = (int)$ib['ID'];
                    if (empty($templatesByIblock[$iblockId])) {
                        continue;
                    }
                    if ($checkPerms && !\CIBlockSectionRights::UserHasRightTo($iblockId, 0, 'section_element_bind')) {
                        continue;
                    }

                    $title = (string)$ib['NAME'];
                    $code = (string)($ib['CODE'] ?? '');
                    $createUrl = '/bp-2-0/?action=create_bp&iblock_id=' . $iblockId;

                    $items[] = [
                        'ID' => 'bp_iblock_' . $iblockId,
                        'SOURCE' => 'bizproc',
                        'IBLOCK_ID' => $iblockId,
                        'TEMPLATE_IDS' => $templatesByIblock[$iblockId],
                        'ENTITY_TYPE_ID' => null,
                        'TITLE' => $title,
                        'CODE' => $code,
                        'SECTION_CODE' => 'bizproc_processes',
                        'SECTION_TITLE' => 'Бизнес-процессы',
                        'CREATE_URL' => $createUrl,
                        'OPEN_IN_SLIDER' => true,
                        'KEYWORDS' => mb_strtolower($title . ' ' . $code . ' бизнес-процессы процессы'),
                    ];
                }
            } catch (\Throwable $e) {
                AddMessage2Log('BpHub IBlock processes catalog error: ' . $e->getMessage(), 'bphub');
            }
        }
        // 3. Дополнительные кастомные страницы / сервисы
        foreach ($this->arParams['EXTRA_PROCESSES'] as $extra) {
            if (!is_array($extra) || empty($extra['TITLE']) || empty($extra['CREATE_URL'])) {
                continue;
            }
            $sectionTitle = (string)($extra['SECTION_TITLE'] ?? 'Сервисы');
            $items[] = [
                'ID' => (string)($extra['ID'] ?? md5($extra['TITLE'] . $extra['CREATE_URL'])),
                'SOURCE' => (string)($extra['SOURCE'] ?? 'custom'),
                'ENTITY_TYPE_ID' => null,
                'TITLE' => (string)$extra['TITLE'],
                'CODE' => (string)($extra['CODE'] ?? ''),
                'SECTION_CODE' => (string)($extra['SECTION_CODE'] ?? 'services'),
                'SECTION_TITLE' => $sectionTitle,
                'CREATE_URL' => (string)$extra['CREATE_URL'],
                'OPEN_IN_SLIDER' => (bool)($extra['OPEN_IN_SLIDER'] ?? true),
                'KEYWORDS' => mb_strtolower(
                    (string)$extra['TITLE'] . ' ' .
                    (string)($extra['KEYWORDS'] ?? '') . ' ' .
                    $sectionTitle
                ),
            ];
        }

        return $items;
    }

    private function filterCatalog(array $items, string $searchQuery, string $sectionCode): array
    {
        return array_values(array_filter(
            $items,
            static function (array $item) use ($searchQuery, $sectionCode): bool {
                if ($sectionCode !== '' && $sectionCode !== 'all' && $item['SECTION_CODE'] !== $sectionCode) {
                    return false;
                }
                if ($searchQuery !== '') {
                    return mb_strpos($item['KEYWORDS'], mb_strtolower($searchQuery)) !== false;
                }
                return true;
            }
        ));
    }

    private function getCachedRequests(bool $forceRefresh): array
    {
        $ttl = (int)$this->arParams['CACHE_TIME'];
        if ($ttl <= 0) {
            return $this->fetchRequestsRaw();
        }

        $cache = Cache::createInstance();
        $cacheId = 'hub_requests_' . self::CACHE_VERSION . '_' . $this->userId . '_' . $this->arParams['ITEMS_LIMIT_PER_SOURCE'];
        $cacheDir = 'bphub/hub/u_' . $this->userId;

        if ($forceRefresh) {
            $cache->clean($cacheId, $cacheDir);
        }

        if ($cache->initCache($ttl, $cacheId, $cacheDir)) {
            $vars = $cache->getVars();
            return is_array($vars) ? $vars : [];
        }

        $cache->startDataCache();
        $data = $this->fetchRequestsRaw();
        $cache->endDataCache($data);

        return $data;
    }

    private function fetchRequestsRaw(): array
    {
        $result = [];
        $limitPerSource = (int)$this->arParams['ITEMS_LIMIT_PER_SOURCE'];
        $userIdsToLoad = [];

        if (Loader::includeModule('crm')) {
            try {
                $container = Container::getInstance();
                $rows = TypeTable::getList([
                    'select' => ['ENTITY_TYPE_ID', 'TITLE'],
                ]);

                while ($row = $rows->fetch()) {
                    $entityTypeId = (int)$row['ENTITY_TYPE_ID'];
                    $factory = $container->getFactory($entityTypeId);
                    if (!$factory) {
                        continue;
                    }

                    $stageMap = [];
                    if ($factory->isStagesSupported()) {
                        foreach ($factory->getStages() as $stage) {
                            $stageMap[(string)$stage->getStatusId()] = [
                                'NAME' => (string)$stage->getName(),
                                'SEMANTICS' => (string)$stage->getSemantics(),
                            ];
                        }
                    }

                    $items = $factory->getItems([
                        'filter' => [
                            'LOGIC' => 'OR',
                            ['=CREATED_BY' => $this->userId],
                            ['=ASSIGNED_BY_ID' => $this->userId],
                        ],
                        'order' => ['UPDATED_TIME' => 'DESC', 'ID' => 'DESC'],
                        'limit' => $limitPerSource,
                    ]);

                    foreach ($items as $item) {
                        $stageId = method_exists($item, 'getStageId') ? (string)$item->getStageId() : '';
                        $stageInfo = $stageMap[$stageId] ?? [
                            'NAME' => ($stageId !== '' ? $stageId : 'В работе'),
                            'SEMANTICS' => 'P',
                        ];
                        $itemId = (int)$item->getId();
                        $createdBy = method_exists($item, 'getCreatedBy') ? (int)$item->getCreatedBy() : 0;
                        $assignedId = method_exists($item, 'getAssignedById') ? (int)$item->getAssignedById() : 0;
                        if ($assignedId > 0) {
                            $userIdsToLoad[$assignedId] = true;
                        }

                        $stateGroup = 'in_work';
                        if ($stageInfo['SEMANTICS'] === 'S') {
                            $stateGroup = 'completed';
                        } elseif ($stageInfo['SEMANTICS'] === 'F') {
                            $stateGroup = 'failed';
                        }

                        $result[] = [
                            'ROW_ID' => 'smart_' . $entityTypeId . '_' . $itemId,
                            'SOURCE' => 'smart',
                            'SOURCE_LABEL' => 'Смарт-процесс',
                            'PROCESS_NAME' => (string)$row['TITLE'],
                            'TITLE' => (string)($item->getTitle() ?: ('Заявка #' . $itemId)),
                            'STATUS' => $stageInfo['NAME'],
                            'SEMANTICS' => $stageInfo['SEMANTICS'],
                            'STATE_GROUP' => $stateGroup,
                            'CREATED_BY' => $createdBy,
                            'ASSIGNED_ID' => $assignedId,
                            'ASSIGNED_NAME' => $assignedId > 0 ? ('ID ' . $assignedId) : '—',
                            'DATE_CREATE' => $item->getCreatedTime() ? $item->getCreatedTime()->toString() : '',
                            'DATE_UPDATE' => $item->getUpdatedTime() ? $item->getUpdatedTime()->toString() : '',
                            'TIMESTAMP' => $item->getUpdatedTime() ? $item->getUpdatedTime()->getTimestamp() : 0,
                            'URL' => '/crm/type/' . $entityTypeId . '/details/' . $itemId . '/',
                            'OPEN_IN_SLIDER' => true,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                AddMessage2Log('BpHub CRM requests error: ' . $e->getMessage(), 'bphub');
            }
        }

        if (Loader::includeModule('iblock')) {
            try {
                $baseUrl = rtrim($this->arParams['PROCESSES_BASE_URL'], '/') . '/';
                $hasBizproc = Loader::includeModule('bizproc');

                $rsIblocks = \CIBlock::GetList(
                    ['SORT' => 'ASC'],
                    [
                        '=IBLOCK_TYPE_ID' => $this->arParams['PROCESSES_IBLOCK_TYPE'],
                        '=ACTIVE' => 'Y',
                    ]
                );

                while ($ib = $rsIblocks->Fetch()) {
                    $iblockId = (int)$ib['ID'];
                    $processName = (string)$ib['NAME'];
                    $docEntity = class_exists('\Bitrix\Lists\BizprocDocumentLists')
                        ? \Bitrix\Lists\BizprocDocumentLists::class
                        : 'BizprocDocument';

                    $rsElements = \CIBlockElement::GetList(
                        ['TIMESTAMP_X' => 'DESC', 'ID' => 'DESC'],
                        [
                            'IBLOCK_ID' => $iblockId,
                            'CREATED_BY' => $this->userId,
                            'CHECK_PERMISSIONS' => 'Y',
                        ],
                        false,
                        ['nTopCount' => $limitPerSource],
                        ['ID', 'IBLOCK_ID', 'NAME', 'CREATED_BY', 'DATE_CREATE', 'TIMESTAMP_X']
                    );

                    while ($el = $rsElements->Fetch()) {
                        $elId = (int)$el['ID'];
                        $statusText = 'Завершен';
                        $semantics = 'S';
                        $stateGroup = 'completed';

                        if ($hasBizproc) {
                            $states = \CBPDocument::GetDocumentStates(
                                ['lists', $docEntity, 'iblock_' . $iblockId],
                                ['lists', $docEntity, $elId]
                            );
                            if (empty($states)) {
                                $states = \CBPDocument::GetDocumentStates(
                                    ['iblock', 'CIBlockDocument', 'iblock_' . $iblockId],
                                    ['iblock', 'CIBlockDocument', $elId]
                                );
                            }

                            if (!empty($states)) {
                                $lastState = end($states);
                                $stateTitle = (string)($lastState['STATE_TITLE'] ?? '');
                                $stateName = (string)($lastState['STATE_NAME'] ?? '');
                                $isRunning = isset($lastState['WORKFLOW_STATUS'])
                                    && (int)$lastState['WORKFLOW_STATUS'] === 1;

                                if ($stateTitle !== '') {
                                    $statusText = $stateTitle;
                                } elseif ($isRunning) {
                                    $statusText = 'В работе';
                                }

                                if ($isRunning || $stateName === 'InProgress') {
                                    $semantics = 'P';
                                    $stateGroup = 'in_work';
                                } elseif (mb_stripos($statusText, 'отклон') !== false || mb_stripos($statusText, 'отказ') !== false) {
                                    $semantics = 'F';
                                    $stateGroup = 'failed';
                                } else {
                                    $semantics = 'S';
                                    $stateGroup = 'completed';
                                }
                            }
                        }

                        $result[] = [
                            'ROW_ID' => 'bp_el_' . $iblockId . '_' . $elId,
                            'SOURCE' => 'bizproc',
                            'SOURCE_LABEL' => 'Бизнес-процесс',
                            'PROCESS_NAME' => $processName,
                            'TITLE' => (string)($el['NAME'] ?: ($processName . ' #' . $elId)),
                            'STATUS' => $statusText,
                            'SEMANTICS' => $semantics,
                            'STATE_GROUP' => $stateGroup,
                            'CREATED_BY' => (int)$el['CREATED_BY'],
                            'ASSIGNED_ID' => 0,
                            'ASSIGNED_NAME' => 'Маршрут БП',
                            'DATE_CREATE' => (string)($el['DATE_CREATE'] ?? ''),
                            'DATE_UPDATE' => (string)($el['TIMESTAMP_X'] ?? ''),
                            'TIMESTAMP' => !empty($el['TIMESTAMP_X']) ? (int)MakeTimeStamp($el['TIMESTAMP_X']) : 0,
                            'URL' => '/bizproc/',
                            'OPEN_IN_SLIDER' => false,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                AddMessage2Log('BpHub IBlock elements error: ' . $e->getMessage(), 'bphub');
            }
        }

        if (!empty($userIdsToLoad)) {
            $usersMap = $this->getUsersByIds(array_keys($userIdsToLoad));
            foreach ($result as &$row) {
                $aid = (int)($row['ASSIGNED_ID'] ?? 0);
                if ($aid > 0 && isset($usersMap[$aid])) {
                    $row['ASSIGNED_NAME'] = $usersMap[$aid];
                }
            }
            unset($row);
        }

        usort($result, static function (array $a, array $b): int {
            return ($b['TIMESTAMP'] ?? 0) <=> ($a['TIMESTAMP'] ?? 0);
        });

        return $result;
    }

    private function applyUiFilter(array $rows, array $filterData): array
    {
        $find = trim((string)($filterData['FIND'] ?? ''));
        $role = (string)($filterData['ROLE'] ?? '');
        $stateGroup = (string)($filterData['STATE_GROUP'] ?? '');
        $source = (string)($filterData['SOURCE'] ?? '');
        $assignedRaw = (string)($filterData['ASSIGNED_BY_ID'] ?? '');
        $assignedId = (int)preg_replace('/\D+/', '', $assignedRaw);

        return array_values(array_filter(
            $rows,
            function (array $row) use ($find, $role, $stateGroup, $source, $assignedId): bool {
                if ($role === 'created' && (int)$row['CREATED_BY'] !== $this->userId) {
                    return false;
                }
                if ($role === 'assigned' && (int)$row['ASSIGNED_ID'] !== $this->userId) {
                    return false;
                }
                if ($stateGroup !== '' && ($row['STATE_GROUP'] ?? '') !== $stateGroup) {
                    return false;
                }
                if ($source !== '' && ($row['SOURCE'] ?? '') !== $source) {
                    return false;
                }
                if ($assignedId > 0 && (int)($row['ASSIGNED_ID'] ?? 0) !== $assignedId) {
                    return false;
                }
                if ($find !== '') {
                    $haystack = mb_strtolower(
                        $row['TITLE'] . ' ' .
                        $row['PROCESS_NAME'] . ' ' .
                        $row['STATUS'] . ' ' .
                        $row['ASSIGNED_NAME']
                    );
                    if (mb_strpos($haystack, mb_strtolower($find)) === false) {
                        return false;
                    }
                }
                return true;
            }
        ));
    }

    private function getPendingTasks(): array
    {
        $tasks = [];
        if (!Loader::includeModule('bizproc')) {
            return $tasks;
        }

        try {
            $dbTasks = \CBPTaskService::GetList(
                ['MODIFIED' => 'DESC'],
                [
                    'USER_ID' => $this->userId,
                    'STATUS' => \CBPTaskStatus::Running,
                ],
                false,
                ['nTopCount' => $this->arParams['ITEMS_LIMIT_PER_SOURCE']],
                ['ID', 'WORKFLOW_ID', 'NAME', 'DESCRIPTION', 'MODIFIED', 'DOCUMENT_NAME']
            );

            while ($task = $dbTasks->Fetch()) {
                $taskId = (int)$task['ID'];
                $tasks[] = [
                    'ID' => $taskId,
                    'NAME' => (string)($task['NAME'] ?: 'Задание #' . $taskId),
                    'DOCUMENT_NAME' => (string)($task['DOCUMENT_NAME'] ?? ''),
                    'DESCRIPTION' => (string)($task['DESCRIPTION'] ?? ''),
                    'MODIFIED' => (string)($task['MODIFIED'] ?? ''),
                    'TASK_URL' => '/company/personal/bizproc/' . $taskId . '/',
                ];
            }
        } catch (\Throwable $e) {
            AddMessage2Log('BpHub pending tasks error: ' . $e->getMessage(), 'bphub');
        }

        return $tasks;
    }

    private function getUsersByIds(array $ids): array
    {
        $map = [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) {
            return $map;
        }

        $rsUsers = \CUser::GetList(
            ['ID' => 'ASC'],
            ['ID' => implode('|', $ids)],
            ['FIELDS' => ['ID', 'NAME', 'LAST_NAME', 'LOGIN']]
        );

        while ($u = $rsUsers->Fetch()) {
            $fullName = trim((string)($u['NAME'] ?? '') . ' ' . (string)($u['LAST_NAME'] ?? ''));
            $map[(int)$u['ID']] = $fullName !== '' ? $fullName : (string)$u['LOGIN'];
        }

        return $map;
    }

    private function getCustomSectionsMap(): array
    {
        $map = [];
        if (!Loader::includeModule('intranet')) {
            return $map;
        }

        $rows = CustomSectionTable::getList([
            'select' => ['ID', 'CODE', 'TITLE'],
        ]);

        while ($row = $rows->fetch()) {
            $map[(int)$row['ID']] = [
                'CODE' => (string)$row['CODE'],
                'TITLE' => (string)$row['TITLE'],
            ];
        }

        return $map;
    }
}
