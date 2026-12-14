<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Context;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\UI\PageNavigation;
use Bitrix\Main\UI\Filter\Options as FilterOptions;
use BpHub\Service\PermissionService;
use BpHub\Service\CatalogService;
use BpHub\Service\RequestsService;
use BpHub\Service\TasksService;
use BpHub\Service\CreateBpService;

$serviceDir = dirname(__DIR__, 3) . '/php_interface/classes/BpHub/Service';
foreach (['PermissionService', 'CatalogService', 'RequestsService', 'TasksService', 'CreateBpService'] as $serviceClass) {
    $serviceFile = $serviceDir . '/' . $serviceClass . '.php';
    if (is_file($serviceFile)) {
        require_once $serviceFile;
    }
}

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

        $checkPerms = ($this->arParams['CHECK_ADD_PERMISSIONS'] === 'Y');
        $permissions = new PermissionService($this->userId, $checkPerms);

        global $APPLICATION;
        $curPage = $APPLICATION ? $APPLICATION->GetCurPage() : '/bp-2-0/';

        $catalogService = new CatalogService(
            $permissions,
            $this->arParams['PROCESSES_IBLOCK_TYPE'],
            $this->arParams['EXTRA_PROCESSES'],
            $curPage
        );

        $allCatalog = $catalogService->buildCatalog();
        $sections = ['all' => 'Все разделы'];
        foreach ($allCatalog as $item) {
            $secCode = (string)($item['SECTION_CODE'] ?? 'crm');
            $secTitle = (string)($item['SECTION_TITLE'] ?? 'CRM / Смарт-процессы');
            $sections[$secCode] = $secTitle;
        }

        $catalogSearch = trim((string)($filterData['FIND'] ?? $request->getQuery('q') ?? ''));
        $filteredCatalog = $catalogService->filterCatalog($allCatalog, $catalogSearch, $sectionCode);

        $requestsService = new RequestsService(
            $this->userId,
            self::CACHE_VERSION,
            $this->arParams['CACHE_TIME'],
            $this->arParams['ITEMS_LIMIT_PER_SOURCE'],
            $this->arParams['PROCESSES_IBLOCK_TYPE'],
            $this->arParams['PROCESSES_BASE_URL']
        );

        $rawRequests = $requestsService->getCachedRequests($forceRefresh);
        $filteredRequests = $requestsService->applyUiFilter($rawRequests, $filterData);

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
            $tasksService = new TasksService($this->userId, $this->arParams['ITEMS_LIMIT_PER_SOURCE']);
            $allPendingTasks = $tasksService->getPendingTasks();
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
        $checkPerms = ($this->arParams['CHECK_ADD_PERMISSIONS'] === 'Y');
        $service = new CreateBpService(
            $this->userId,
            $this->arParams['PROCESSES_IBLOCK_TYPE'],
            $checkPerms
        );

        $result = $service->process($iblockId);
        if (!empty($result['_FATAL_ERROR'])) {
            ShowError((string)$result['_FATAL_ERROR']);
            return;
        }

        $this->arResult = array_merge(
            [
                'MODE' => 'create_bp',
                'USER_ID' => $this->userId,
            ],
            $result
        );

        $this->includeComponentTemplate('create_bp');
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
}