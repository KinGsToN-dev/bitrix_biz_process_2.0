<?php
namespace BpHub\Service;

use Bitrix\Main\Loader;
use Bitrix\Crm\Model\Dynamic\TypeTable;
use Bitrix\Intranet\CustomSection\Entity\CustomSectionTable;

class CatalogService
{
    private PermissionService $permissions;
    private string $processesIblockType;
    private array $extraProcesses;
    private string $curPage;

    public function __construct(
        PermissionService $permissions,
        string $processesIblockType = 'bitrix_processes',
        array $extraProcesses = [],
        string $curPage = '/bp-2-0/'
    ) {
        $this->permissions = $permissions;
        $this->processesIblockType = $processesIblockType;
        $this->extraProcesses = $extraProcesses;
        $this->curPage = $curPage !== '' ? $curPage : '/bp-2-0/';
    }

    public function buildCatalog(): array
    {
        $items = [];
        $checkPerms = $this->permissions->isCheckEnabled();

        // 1. Смарт-процессы CRM и цифровых рабочих мест
        if (Loader::includeModule('crm')) {
            try {
                $sectionsMap = $this->getCustomSectionsMap();

                $rows = TypeTable::getList([
                    'order' => ['TITLE' => 'ASC'],
                    'select' => ['ID', 'ENTITY_TYPE_ID', 'TITLE', 'CODE', 'CUSTOM_SECTION_ID'],
                ]);

                while ($row = $rows->fetch()) {
                    $entityTypeId = (int)$row['ENTITY_TYPE_ID'];

                    if (!$this->permissions->canAddSmartProcess($entityTypeId)) {
                        continue;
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
                \AddMessage2Log('BpHub CRM catalog error: ' . $e->getMessage(), 'bphub');
            }
        }

        // 2. Бизнес-процессы (bitrix_processes) — только реальные БП с привязанными шаблонами
        if (Loader::includeModule('iblock')) {
            try {
                $templatesByIblock = $this->getTemplatesByIblockMap();

                $iblockFilter = [
                    '=IBLOCK_TYPE_ID' => $this->processesIblockType,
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
                    if (!$this->permissions->canAddIblockElement($iblockId)) {
                        continue;
                    }

                    $title = (string)$ib['NAME'];
                    $code = (string)($ib['CODE'] ?? '');
                    $createUrl = $this->curPage . '?action=create_bp&iblock_id=' . $iblockId;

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
                \AddMessage2Log('BpHub IBlock processes catalog error: ' . $e->getMessage(), 'bphub');
            }
        }

        // 3. Дополнительные кастомные страницы / сервисы
        foreach ($this->extraProcesses as $extra) {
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

    public function filterCatalog(array $items, string $searchQuery, string $sectionCode): array
    {
        return array_values(array_filter(
            $items,
            static function (array $item) use ($searchQuery, $sectionCode): bool {
                if ($sectionCode !== '' && $sectionCode !== 'all' && ($item['SECTION_CODE'] ?? '') !== $sectionCode) {
                    return false;
                }
                if ($searchQuery !== '') {
                    return mb_strpos((string)($item['KEYWORDS'] ?? ''), mb_strtolower($searchQuery)) !== false;
                }
                return true;
            }
        ));
    }

    private function getTemplatesByIblockMap(): array
    {
        $map = [];
        if (!Loader::includeModule('bizproc')) {
            return $map;
        }
        if (!class_exists(\Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable::class)) {
            return $map;
        }
        try {
            $rows = \Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable::getList([
                'select' => ['ID', 'DOCUMENT_TYPE'],
            ]);
            while ($row = $rows->fetch()) {
                $dt = is_array($row['DOCUMENT_TYPE'])
                    ? implode('|', $row['DOCUMENT_TYPE'])
                    : (string)$row['DOCUMENT_TYPE'];
                if (preg_match('/iblock_(\d+)/', $dt, $m)) {
                    $map[(int)$m[1]][] = (int)$row['ID'];
                }
            }
        } catch (\Throwable $e) {
            \AddMessage2Log('BpHub templates map error: ' . $e->getMessage(), 'bphub');
        }
        return $map;
    }

    private function getCustomSectionsMap(): array
    {
        $map = [];
        if (!Loader::includeModule('intranet')) {
            return $map;
        }
        try {
            $rows = CustomSectionTable::getList([
                'select' => ['ID', 'CODE', 'TITLE'],
            ]);
            while ($row = $rows->fetch()) {
                $map[(int)$row['ID']] = [
                    'CODE' => (string)$row['CODE'],
                    'TITLE' => (string)$row['TITLE'],
                ];
            }
        } catch (\Throwable $e) {
            \AddMessage2Log('BpHub custom sections error: ' . $e->getMessage(), 'bphub');
        }
        return $map;
    }
}