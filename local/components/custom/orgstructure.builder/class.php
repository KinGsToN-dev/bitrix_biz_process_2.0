<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Loader;

class CustomOrgstructureBuilderComponent extends CBitrixComponent
{
    private int $structureIblockId = 0;
    private int $userCounter = 1;

    public function onPrepareComponentParams($arParams): array
    {
        $arParams['DEFAULT_PARENT_ID'] = (int)($arParams['DEFAULT_PARENT_ID'] ?? 0);
        $arParams['DEFAULT_CREATE_USERS'] = (($arParams['DEFAULT_CREATE_USERS'] ?? 'Y') === 'Y') ? 'Y' : 'N';
        $arParams['DEFAULT_DRY_RUN'] = (($arParams['DEFAULT_DRY_RUN'] ?? 'Y') === 'Y') ? 'Y' : 'N';
        $arParams['TEST_EMAIL_DOMAIN'] = trim((string)($arParams['TEST_EMAIL_DOMAIN'] ?? 'test-org.local')) ?: 'test-org.local';
        $arParams['CACHE_TIME'] = (int)($arParams['CACHE_TIME'] ?? 3600);

        return $arParams;
    }

    public function executeComponent(): void
    {
        global $USER;

        $this->arResult = [
            'HAS_ACCESS' => is_object($USER) && $USER->IsAdmin(),
            'SECTIONS' => [],
            'FORM' => [
                'PARENT_ID' => $this->arParams['DEFAULT_PARENT_ID'],
                'RAW_STRUCTURE' => "Департамент ИТ | Отдел сопровождения БП, Отдел интеграций\nДепартамент закупок | Отдел снабжения",
                'CREATE_USERS' => $this->arParams['DEFAULT_CREATE_USERS'] === 'Y',
                'USERS_PER_DEPT' => 1,
                'DRY_RUN' => $this->arParams['DEFAULT_DRY_RUN'] === 'Y',
                'SKIP_EXISTING' => true,
            ],
            'PLAN' => [],
            'LOGS' => [],
            'ERRORS' => [],
        ];

        if (!$this->arResult['HAS_ACCESS']) {
            $this->arResult['ERRORS'][] = 'Доступ разрешен только администраторам портала.';
            $this->includeComponentTemplate();
            return;
        }

        if (!Loader::includeModule('iblock') || !Loader::includeModule('intranet')) {
            $this->arResult['ERRORS'][] = 'Не удалось подключить модули iblock и intranet.';
            $this->includeComponentTemplate();
            return;
        }

        $this->structureIblockId = (int)Option::get('intranet', 'iblock_structure');
        if ($this->structureIblockId <= 0) {
            $this->arResult['ERRORS'][] = 'Не найден инфоблок оргструктуры (intranet / iblock_structure).';
            $this->includeComponentTemplate();
            return;
        }

        $this->arResult['SECTIONS'] = $this->loadStructureSections();

        $request = Context::getCurrent()->getRequest();
        if ($request->isPost() && check_bitrix_sessid()) {
            $this->handlePost($request);
        }

        $this->includeComponentTemplate();
    }

    private function loadStructureSections(): array
    {
        $items = [];
        $rs = CIBlockSection::GetTreeList(
            ['IBLOCK_ID' => $this->structureIblockId, 'ACTIVE' => 'Y'],
            ['ID', 'NAME', 'DEPTH_LEVEL', 'IBLOCK_SECTION_ID']
        );

        while ($row = $rs->Fetch()) {
            $depth = max(0, (int)$row['DEPTH_LEVEL'] - 1);
            $items[] = [
                'ID' => (int)$row['ID'],
                'NAME' => (string)$row['NAME'],
                'DEPTH' => $depth,
                'LABEL' => str_repeat('— ', $depth) . $row['NAME'] . ' (ID: ' . $row['ID'] . ')',
            ];
        }

        return $items;
    }

    private function handlePost($request): void
    {
        $form = [
            'PARENT_ID' => (int)$request->getPost('PARENT_ID'),
            'RAW_STRUCTURE' => (string)$request->getPost('RAW_STRUCTURE'),
            'CREATE_USERS' => $request->getPost('CREATE_USERS') === 'Y',
            'USERS_PER_DEPT' => max(0, min(10, (int)$request->getPost('USERS_PER_DEPT'))),
            'DRY_RUN' => $request->getPost('DRY_RUN') === 'Y',
            'SKIP_EXISTING' => $request->getPost('SKIP_EXISTING') === 'Y',
        ];

        $this->arResult['FORM'] = $form;

        $treeSpec = $this->parseStructureLines($form['RAW_STRUCTURE']);
        if (empty($treeSpec)) {
            $this->arResult['ERRORS'][] = 'Укажите хотя бы один департамент или подразделение.';
            return;
        }

        $parentId = $form['PARENT_ID'] > 0 ? $form['PARENT_ID'] : 0;
        $this->userCounter = 1;

        try {
            $this->processBranch($treeSpec, $parentId, $form);

            if (!$form['DRY_RUN'] && class_exists('CIntranetUtils')) {
                CIntranetUtils::ClearCache();
                $this->arResult['LOGS'][] = 'Кеш модуля intranet очищен.';
            }
        } catch (\Throwable $e) {
            $this->arResult['ERRORS'][] = $e->getMessage();
        }
    }

    private function parseStructureLines(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $result = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $parts = explode('|', $line, 2);
            $deptName = trim($parts[0]);
            if ($deptName === '') {
                continue;
            }

            $children = [];
            if (!empty($parts[1])) {
                foreach (explode(',', $parts[1]) as $childName) {
                    $childName = trim($childName);
                    if ($childName !== '') {
                        $children[] = $childName;
                    }
                }
            }

            $result[] = [
                'name' => $deptName,
                'children' => $children,
            ];
        }

        return $result;
    }

    private function processBranch(array $nodes, int $parentSectionId, array $form): void
    {
        foreach ($nodes as $node) {
            $deptName = $node['name'];
            $existingId = $this->findExistingSectionId($deptName, $parentSectionId);
            $sectionId = $existingId;

            if ($existingId > 0 && $form['SKIP_EXISTING']) {
                $this->arResult['PLAN'][] = "Пропуск существующего подразделения «{$deptName}» (ID: {$existingId}, родитель: {$parentSectionId}).";
            } else {
                if ($form['DRY_RUN']) {
                    $this->arResult['PLAN'][] = "[DRY-RUN] Создать подразделение «{$deptName}» (родитель: {$parentSectionId}).";
                    $sectionId = -1;
                } else {
                    $sectionId = $this->createSection($deptName, $parentSectionId);
                    $this->arResult['LOGS'][] = "Создано подразделение «{$deptName}» (ID: {$sectionId}, родитель: {$parentSectionId}).";
                }
            }

            if ($form['CREATE_USERS'] && $sectionId !== 0) {
                $this->handleUsersForSection($deptName, $sectionId, (int)$form['USERS_PER_DEPT'], (bool)$form['DRY_RUN']);
            }

            if (!empty($node['children'])) {
                $childNodes = array_map(
                    static fn(string $childName): array => ['name' => $childName, 'children' => []],
                    $node['children']
                );
                $effectiveParentId = $sectionId > 0 ? $sectionId : 0;
                $this->processBranch($childNodes, $effectiveParentId, $form);
            }
        }
    }

    private function findExistingSectionId(string $name, int $parentId): int
    {
        $filter = [
            'IBLOCK_ID' => $this->structureIblockId,
            '=NAME' => $name,
            'SECTION_ID' => $parentId > 0 ? $parentId : false,
        ];

        $row = CIBlockSection::GetList(['ID' => 'ASC'], $filter, false, ['ID'])->Fetch();
        return $row ? (int)$row['ID'] : 0;
    }

    private function createSection(string $name, int $parentId): int
    {
        $bs = new CIBlockSection();
        $fields = [
            'ACTIVE' => 'Y',
            'IBLOCK_ID' => $this->structureIblockId,
            'IBLOCK_SECTION_ID' => $parentId > 0 ? $parentId : false,
            'NAME' => $name,
        ];

        $id = (int)$bs->Add($fields);
        if ($id <= 0) {
            throw new \RuntimeException("Ошибка создания подразделения «{$name}»: " . $bs->LAST_ERROR);
        }

        return $id;
    }

    private function handleUsersForSection(string $deptName, int $sectionId, int $extraEmployees, bool $dryRun): void
    {
        $idx = $this->userCounter++;
        $headLogin = 'test_head_' . $idx . '_' . substr(md5($deptName . '_' . $sectionId), 0, 5);
        $headName = 'Руководитель_' . $idx;
        $headLastName = 'Тест';

        if ($dryRun) {
            $this->arResult['PLAN'][] = "[DRY-RUN] Создать руководителя {$headName} {$headLastName} ({$headLogin}) и назначить UF_HEAD для «{$deptName}».";
        } else {
            $headId = $this->createTestUser($headLogin, $headName, $headLastName, 'Руководитель (' . $deptName . ')', [$sectionId]);
            $bs = new CIBlockSection();
            $bs->Update($sectionId, ['UF_HEAD' => $headId]);
            $this->arResult['LOGS'][] = "Создан руководитель {$headName} {$headLastName} (ID: {$headId}) для «{$deptName}».";
        }

        for ($i = 1; $i <= $extraEmployees; $i++) {
            $empLogin = 'test_emp_' . $idx . '_' . $i . '_' . substr(md5($deptName . '_' . $i), 0, 4);
            $empName = 'Сотрудник_' . $idx . '_' . $i;
            $empLastName = 'Тест';

            if ($dryRun) {
                $this->arResult['PLAN'][] = "[DRY-RUN] Создать сотрудника {$empName} {$empLastName} ({$empLogin}) в «{$deptName}».";
            } else {
                $empId = $this->createTestUser($empLogin, $empName, $empLastName, 'Специалист (' . $deptName . ')', [$sectionId]);
                $this->arResult['LOGS'][] = "Создан сотрудник {$empName} {$empLastName} (ID: {$empId}) в «{$deptName}».";
            }
        }
    }

    private function createTestUser(string $login, string $name, string $lastName, string $workPosition, array $deptIds): int
    {
        $existing = CUser::GetByLogin($login)->Fetch();
        $user = new CUser();

        $fields = [
            'NAME' => $name,
            'LAST_NAME' => $lastName,
            'WORK_POSITION' => $workPosition,
            'ACTIVE' => 'Y',
            'UF_DEPARTMENT' => $deptIds,
        ];

        if ($existing) {
            $userId = (int)$existing['ID'];
            if (!$user->Update($userId, $fields)) {
                throw new \RuntimeException("Ошибка обновления пользователя {$login}: " . $user->LAST_ERROR);
            }
            return $userId;
        }

        $fields += [
            'LOGIN' => $login,
            'EMAIL' => $login . '@' . $this->arParams['TEST_EMAIL_DOMAIN'],
            'GROUP_ID' => [3, 4],
            'PASSWORD' => 'TestPass_2026!',
            'CONFIRM_PASSWORD' => 'TestPass_2026!',
        ];

        $newId = (int)$user->Add($fields);
        if ($newId <= 0) {
            throw new \RuntimeException("Ошибка создания пользователя {$login}: " . $user->LAST_ERROR);
        }

        return $newId;
    }
}
