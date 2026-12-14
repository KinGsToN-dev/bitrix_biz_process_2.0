<?php
namespace BpHub\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\Data\Cache;
use Bitrix\Crm\Model\Dynamic\TypeTable;
use Bitrix\Crm\Service\Container;

class RequestsService
{
    private int $userId;
    private string $cacheVersion;
    private int $cacheTtl;
    private int $limitPerSource;
    private string $processesIblockType;
    private string $processesBaseUrl;

    public function __construct(
        int $userId,
        string $cacheVersion = 'v6',
        int $cacheTtl = 120,
        int $limitPerSource = 100,
        string $processesIblockType = 'bitrix_processes',
        string $processesBaseUrl = '/bizproc/processes/'
    ) {
        $this->userId = $userId;
        $this->cacheVersion = $cacheVersion;
        $this->cacheTtl = $cacheTtl;
        $this->limitPerSource = max(10, min(500, $limitPerSource));
        $this->processesIblockType = $processesIblockType;
        $this->processesBaseUrl = rtrim($processesBaseUrl, '/') . '/';
    }

    public function clearCache(): void
    {
        $cache = Cache::createInstance();
        $cache->cleanDir('bphub/hub/u_' . $this->userId);
    }

    public function getCachedRequests(bool $forceRefresh): array
    {
        $ttl = $this->cacheTtl;
        if ($ttl <= 0) {
            return $this->fetchRequestsRaw();
        }

        $cache = Cache::createInstance();
        $cacheId = 'hub_requests_' . $this->cacheVersion . '_' . $this->userId . '_' . $this->limitPerSource;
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

    public function applyUiFilter(array $rows, array $filterData): array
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

    private function fetchRequestsRaw(): array
    {
        $result = [];
        $limitPerSource = $this->limitPerSource;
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
                \AddMessage2Log('BpHub CRM requests error: ' . $e->getMessage(), 'bphub');
            }
        }

        if (Loader::includeModule('iblock')) {
            try {
                $baseUrl = $this->processesBaseUrl;
                $hasBizproc = Loader::includeModule('bizproc');

                $rsIblocks = \CIBlock::GetList(
                    ['SORT' => 'ASC'],
                    [
                        '=IBLOCK_TYPE_ID' => $this->processesIblockType,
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
                            'TIMESTAMP' => !empty($el['TIMESTAMP_X']) ? (int)\MakeTimeStamp($el['TIMESTAMP_X']) : 0,
                            'URL' => '/bizproc/',
                            'OPEN_IN_SLIDER' => false,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                \AddMessage2Log('BpHub IBlock elements error: ' . $e->getMessage(), 'bphub');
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
}