<?php
namespace BpHub;

use Bitrix\Main\Loader;
use Bitrix\Main\Data\Cache;
use Bitrix\Crm\Model\Dynamic\TypeTable;
use Bitrix\Crm\Service\Container;
use Bitrix\Intranet\CustomSection\Entity\CustomSectionTable;
use Bitrix\Bizproc\Workflow\Entity\WorkflowStateTable;
use Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable;

/**
 * @deprecated Не используется в bphub:hub. Оставлен для обратной совместимости.
 *             Основная логика: local/components/bphub/hub/class.php
 */
class Aggregator
{
    private int $userId;
    private array $extraCatalogItems;
    private int $cacheTtl = 120;

    public function __construct(int $userId, array $extraCatalogItems = [], int $cacheTtl = 120)
    {
        $this->userId = $userId;
        $this->extraCatalogItems = $extraCatalogItems;
        $this->cacheTtl = $cacheTtl;
    }

    public function clearUserCache(): void
    {
        $cache = Cache::createInstance();
        $cache->cleanDir('bphub/user_' . $this->userId);
    }

    public function getCatalog(string $searchQuery = '', string $sectionCode = ''): array
    {
        $items = [];

        if (Loader::includeModule('crm')) {
            $sectionsMap = $this->getCustomSectionsMap();
            $userPermissions = Container::getInstance()->getUserPermissions();

            $rows = TypeTable::getList([
                'order' => ['TITLE' => 'ASC'],
                'select' => ['ID', 'ENTITY_TYPE_ID', 'TITLE', 'CODE', 'CUSTOM_SECTION_ID'],
            ]);

            while ($row = $rows->fetch()) {
                $entityTypeId = (int)$row['ENTITY_TYPE_ID'];

                if (method_exists($userPermissions, 'entityType') && !$userPermissions->entityType()->canAddItems($entityTypeId)) {
                    continue;
                }

                $sectionId = (int)($row['CUSTOM_SECTION_ID'] ?? 0);
                $sectionTitle = ($sectionId > 0 && isset($sectionsMap[$sectionId]))
                    ? $sectionsMap[$sectionId]['TITLE']
                    : 'CRM / Процессы';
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
                    'OPEN_IN_SLIDER' => true,
                    'KEYWORDS' => mb_strtolower((string)$row['TITLE'] . ' ' . (string)$row['CODE'] . ' ' . $sectionTitle),
                ];
            }
        }

        foreach ($this->extraCatalogItems as $extra) {
            $items[] = [
                'ID' => $extra['ID'] ?? uniqid('extra_'),
                'SOURCE' => $extra['SOURCE'] ?? 'custom',
                'ENTITY_TYPE_ID' => null,
                'TITLE' => (string)$extra['TITLE'],
                'CODE' => (string)($extra['CODE'] ?? ''),
                'SECTION_CODE' => (string)($extra['SECTION_CODE'] ?? 'services'),
                'SECTION_TITLE' => (string)($extra['SECTION_TITLE'] ?? 'Сервисы'),
                'CREATE_URL' => (string)$extra['CREATE_URL'],
                'OPEN_IN_SLIDER' => (bool)($extra['OPEN_IN_SLIDER'] ?? true),
                'KEYWORDS' => mb_strtolower(
                    (string)$extra['TITLE'] . ' ' .
                    (string)($extra['KEYWORDS'] ?? '') . ' ' .
                    (string)($extra['SECTION_TITLE'] ?? '')
                ),
            ];
        }

        return array_values(array_filter($items, static function (array $item) use ($searchQuery, $sectionCode): bool {
            if ($sectionCode !== '' && $sectionCode !== 'all' && $item['SECTION_CODE'] !== $sectionCode) {
                return false;
            }
            if ($searchQuery !== '') {
                $needle = mb_strtolower(trim($searchQuery));
                return mb_strpos($item['KEYWORDS'], $needle) !== false;
            }
            return true;
        }));
    }

    public function getMyRequests(array $filter = [], bool $forceRefresh = false): array
    {
        $cache = Cache::createInstance();
        $cacheId = 'my_requests_v2_' . $this->userId;
        $cacheDir = 'bphub/user_' . $this->userId;

        if ($forceRefresh) {
            $cache->clean($cacheId, $cacheDir);
        }

        if ($cache->initCache($this->cacheTtl, $cacheId, $cacheDir)) {
            $rawList = $cache->getVars();
        } else {
            $cache->startDataCache();
            $rawList = $this->fetchMyRequestsRaw();
            $cache->endDataCache($rawList);
        }

        $result = $rawList;

        if (!empty($filter['FIND'])) {
            $needle = mb_strtolower(trim((string)$filter['FIND']));
            $result = array_values(array_filter($result, static function (array $row) use ($needle): bool {
                $haystack = mb_strtolower(
                    $row['TITLE'] . ' ' .
                    $row['PROCESS_NAME'] . ' ' .
                    $row['STATUS'] . ' ' .
                    $row['ASSIGNED_NAME']
                );
                return mb_strpos($haystack, $needle) !== false;
            }));
        }

        if (!empty($filter['SOURCE']) && $filter['SOURCE'] !== 'all') {
            $source = (string)$filter['SOURCE'];
            $result = array_values(array_filter($result, static function (array $row) use ($source): bool {
                return $row['SOURCE'] === $source;
            }));
        }

        return $result;
    }

    private function fetchMyRequestsRaw(): array
    {
        $result = [];
        $userNames = $this->getUsersMap();

        if (Loader::includeModule('crm')) {
            $rows = TypeTable::getList([
                'select' => ['ENTITY_TYPE_ID', 'TITLE'],
            ]);

            while ($row = $rows->fetch()) {
                $entityTypeId = (int)$row['ENTITY_TYPE_ID'];
                $factory = Container::getInstance()->getFactory($entityTypeId);
                if (!$factory) {
                    continue;
                }

                $stageMap = [];
                if ($factory->isStagesSupported()) {
                    foreach ($factory->getStages() as $stage) {
                        $stageMap[(string)$stage->getStatusId()] = [
                            'NAME' => (string)$stage->getName(),
                            'SEMANTICS' => (string)$stage->getSemantics(),
                            'COLOR' => (string)$stage->getColor(),
                        ];
                    }
                }

                $items = $factory->getItems([
                    'filter' => ['=CREATED_BY' => $this->userId],
                    'order' => ['UPDATED_TIME' => 'DESC', 'ID' => 'DESC'],
                    'limit' => 150,
                ]);

                foreach ($items as $item) {
                    $stageId = method_exists($item, 'getStageId') ? (string)$item->getStageId() : '';
                    $stageInfo = $stageMap[$stageId] ?? ['NAME' => ($stageId ?: 'В работе'), 'SEMANTICS' => 'P', 'COLOR' => '#2fc6f6'];
                    $itemId = (int)$item->getId();
                    $assignedId = method_exists($item, 'getAssignedById') ? (int)$item->getAssignedById() : 0;

                    $result[] = [
                        'ROW_ID' => 'smart_' . $entityTypeId . '_' . $itemId,
                        'SOURCE' => 'smart',
                        'SOURCE_LABEL' => 'Смарт-процесс',
                        'PROCESS_CODE' => 'SMART_' . $entityTypeId,
                        'PROCESS_NAME' => (string)$row['TITLE'],
                        'TITLE' => (string)($item->getTitle() ?: ('Заявка #' . $itemId)),
                        'STATUS' => $stageInfo['NAME'],
                        'SEMANTICS' => $stageInfo['SEMANTICS'],
                        'COLOR' => $stageInfo['COLOR'],
                        'ASSIGNED_NAME' => $userNames[$assignedId] ?? ($assignedId > 0 ? 'ID ' . $assignedId : '—'),
                        'DATE_CREATE' => $item->getCreatedTime() ? $item->getCreatedTime()->toString() : '',
                        'DATE_UPDATE' => $item->getUpdatedTime() ? $item->getUpdatedTime()->toString() : '',
                        'URL' => '/crm/type/' . $entityTypeId . '/details/' . $itemId . '/',
                        'OPEN_IN_SLIDER' => true,
                    ];
                }
            }
        }

        if (Loader::includeModule('bizproc') && class_exists(WorkflowStateTable::class)) {
            $templatesMap = $this->getWorkflowTemplatesMap();

            $dbRes = WorkflowStateTable::getList([
                'filter' => ['=STARTED_BY' => $this->userId],
                'order' => ['STARTED' => 'DESC'],
                'limit' => 150,
                'select' => ['ID', 'STATE_TITLE', 'STARTED', 'MODIFIED', 'WORKFLOW_TEMPLATE_ID'],
            ]);

            while ($bp = $dbRes->fetch()) {
                $wfId = (string)$bp['ID'];
                $templateId = (int)($bp['WORKFLOW_TEMPLATE_ID'] ?? 0);
                $templateName = $templatesMap[$templateId] ?? ('Бизнес-процесс #' . $templateId);

                $result[] = [
                    'ROW_ID' => 'bp_' . $wfId,
                    'SOURCE' => 'bizproc',
                    'SOURCE_LABEL' => 'Бизнес-процесс',
                    'PROCESS_CODE' => 'BP_' . $templateId,
                    'PROCESS_NAME' => $templateName,
                    'TITLE' => (string)($bp['STATE_TITLE'] ?: $templateName),
                    'STATUS' => (string)($bp['STATE_TITLE'] ?: 'Выполняется'),
                    'SEMANTICS' => 'P',
                    'COLOR' => '#868d95',
                    'ASSIGNED_NAME' => 'Согласующие БП',
                    'DATE_CREATE' => is_object($bp['STARTED'] ?? null) ? $bp['STARTED']->toString() : (string)($bp['STARTED'] ?? ''),
                    'DATE_UPDATE' => is_object($bp['MODIFIED'] ?? null) ? $bp['MODIFIED']->toString() : (string)($bp['MODIFIED'] ?? ''),
                    'URL' => '/bizproc/processes/',
                    'OPEN_IN_SLIDER' => true,
                ];
            }
        }

        return $result;
    }

    public function getPendingTasks(): array
    {
        $tasks = [];
        if (!Loader::includeModule('bizproc')) {
            return $tasks;
        }

        $dbTasks = \CBPTaskService::GetList(
            ['MODIFIED' => 'DESC'],
            [
                'USER_ID' => $this->userId,
                'STATUS' => \CBPTaskStatus::Running,
            ],
            false,
            ['nTopCount' => 100],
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

        return $tasks;
    }

    private function getWorkflowTemplatesMap(): array
    {
        $map = [];
        if (!Loader::includeModule('bizproc') || !class_exists(WorkflowTemplateTable::class)) {
            return $map;
        }

        $rows = WorkflowTemplateTable::getList([
            'select' => ['ID', 'NAME'],
        ]);

        while ($row = $rows->fetch()) {
            $map[(int)$row['ID']] = (string)$row['NAME'];
        }

        return $map;
    }

    private function getUsersMap(): array
    {
        $map = [];
        $rsUsers = \CUser::GetList(
            ['ID' => 'ASC'],
            ['ACTIVE' => 'Y'],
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
