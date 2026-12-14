<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Loader;

class CustomVacationPortalComponent extends CBitrixComponent
{
    private int $structureIblockId = 0;

    public function onPrepareComponentParams($arParams): array
    {
        $arParams['HR_DEPARTMENT_ID'] = (int)($arParams['HR_DEPARTMENT_ID'] ?? 0);
        $arParams['ALLOW_ANY_AUTH_USER'] = (($arParams['ALLOW_ANY_AUTH_USER'] ?? 'Y') === 'Y') ? 'Y' : 'N';
        return $arParams;
    }

    public function executeComponent(): void
    {
        global $USER;

        $this->arResult = [
            'IS_AUTH' => is_object($USER) && $USER->IsAuthorized(),
            'IS_ADMIN' => is_object($USER) && $USER->IsAdmin(),
            'CURRENT_USER' => [],
            'ROUTING' => [
                'DEPT_ID' => 0,
                'DEPT_NAME' => 'Не определен',
                'MANAGER_ID' => 0,
                'MANAGER_NAME' => 'Не назначен',
                'HR_USERS' => [],
            ],
            'REQUESTS' => [],
            'MESSAGES' => [],
            'ERRORS' => [],
        ];

        if (!$this->arResult['IS_AUTH']) {
            $this->arResult['ERRORS'][] = 'Для работы с заявлениями на отпуск необходимо авторизоваться в портале.';
            $this->includeComponentTemplate();
            return;
        }

        if ($this->arParams['ALLOW_ANY_AUTH_USER'] !== 'Y' && !$this->arResult['IS_ADMIN']) {
            $this->arResult['ERRORS'][] = 'Недостаточно прав для доступа к странице.';
            $this->includeComponentTemplate();
            return;
        }

        if (!Loader::includeModule('iblock') || !Loader::includeModule('intranet')) {
            $this->arResult['ERRORS'][] = 'Не подключены модули iblock и intranet.';
            $this->includeComponentTemplate();
            return;
        }

        $this->structureIblockId = (int)Option::get('intranet', 'iblock_structure');
        if ($this->structureIblockId <= 0) {
            $this->arResult['ERRORS'][] = 'Не найден инфоблок оргструктуры.';
            $this->includeComponentTemplate();
            return;
        }

        $this->ensureTableExists();

        $userId = (int)$USER->GetID();
        $this->arResult['CURRENT_USER'] = $this->getUserInfo($userId);
        $this->arResult['ROUTING'] = $this->resolveRoutingForUser($userId, (int)$this->arParams['HR_DEPARTMENT_ID']);

        $request = Context::getCurrent()->getRequest();
        if ($request->isPost() && check_bitrix_sessid()) {
            $this->handlePost($request, $userId);
            $this->arResult['ROUTING'] = $this->resolveRoutingForUser($userId, (int)$this->arParams['HR_DEPARTMENT_ID']);
        }

        $this->arResult['REQUESTS'] = $this->loadRequests($userId, $this->arResult['IS_ADMIN'], $this->arResult['ROUTING']['HR_USERS']);
        $this->includeComponentTemplate();
    }

    private function ensureTableExists(): void
    {
        $conn = Application::getConnection();
        $sql = "CREATE TABLE IF NOT EXISTS b_custom_vacation_requests (
            ID INT AUTO_INCREMENT PRIMARY KEY,
            AUTHOR_ID INT NOT NULL,
            DEPT_ID INT NOT NULL DEFAULT 0,
            DEPT_NAME VARCHAR(255) NOT NULL DEFAULT '',
            MANAGER_ID INT NOT NULL DEFAULT 0,
            HR_IDS VARCHAR(255) NOT NULL DEFAULT '',
            VACATION_TYPE VARCHAR(100) NOT NULL,
            DATE_FROM DATE NOT NULL,
            DATE_TO DATE NOT NULL,
            COMMENT TEXT,
            STAGE VARCHAR(50) NOT NULL DEFAULT 'WAIT_MANAGER',
            MANAGER_DECISION VARCHAR(30) NOT NULL DEFAULT 'PENDING',
            MANAGER_COMMENT VARCHAR(500) NOT NULL DEFAULT '',
            HR_DECISION VARCHAR(30) NOT NULL DEFAULT 'PENDING',
            HR_COMMENT VARCHAR(500) NOT NULL DEFAULT '',
            CREATED_AT DATETIME NOT NULL,
            UPDATED_AT DATETIME NOT NULL,
            INDEX ix_author (AUTHOR_ID),
            INDEX ix_manager (MANAGER_ID),
            INDEX ix_stage (STAGE)
        ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";

        $conn->queryExecute($sql);
    }

    private function getUserInfo(int $userId): array
    {
        $row = CUser::GetByID($userId)->Fetch();
        if (!$row) {
            return ['ID' => $userId, 'NAME' => 'Пользователь #' . $userId, 'LOGIN' => '', 'WORK_POSITION' => '', 'UF_DEPARTMENT' => []];
        }

        $fullName = trim(($row['LAST_NAME'] ?? '') . ' ' . ($row['NAME'] ?? ''));
        if ($fullName === '') {
            $fullName = (string)$row['LOGIN'];
        }

        $depts = $row['UF_DEPARTMENT'] ?? [];
        if (!is_array($depts)) {
            $depts = $depts ? [(int)$depts] : [];
        }

        return [
            'ID' => (int)$row['ID'],
            'NAME' => $fullName,
            'LOGIN' => (string)$row['LOGIN'],
            'WORK_POSITION' => (string)($row['WORK_POSITION'] ?? ''),
            'UF_DEPARTMENT' => array_map('intval', $depts),
        ];
    }

    private function resolveRoutingForUser(int $userId, int $configuredHrDeptId): array
    {
        $user = $this->getUserInfo($userId);
        $deptIds = $user['UF_DEPARTMENT'];

        $primaryDeptId = !empty($deptIds) ? (int)end($deptIds) : 0;
        $deptName = 'Не указан';
        $managerId = 0;

        $visited = [];
        $currentDeptId = $primaryDeptId;

        while ($currentDeptId > 0 && !in_array($currentDeptId, $visited, true)) {
            $visited[] = $currentDeptId;
            $sec = CIBlockSection::GetList(
                [],
                ['IBLOCK_ID' => $this->structureIblockId, 'ID' => $currentDeptId],
                false,
                ['ID', 'NAME', 'IBLOCK_SECTION_ID', 'UF_HEAD']
            )->Fetch();

            if (!$sec) {
                break;
            }

            if ($currentDeptId === $primaryDeptId) {
                $deptName = (string)$sec['NAME'];
            }

            $headId = (int)($sec['UF_HEAD'] ?? 0);
            if ($headId > 0 && $headId !== $userId) {
                $managerId = $headId;
                break;
            }

            $currentDeptId = (int)($sec['IBLOCK_SECTION_ID'] ?? 0);
        }

        // Если руководитель отдела — сам текущий пользователь, ищем руководителя вышестоящего отдела
        if ($managerId === 0 && $primaryDeptId > 0) {
            $sec = CIBlockSection::GetList(
                [],
                ['IBLOCK_ID' => $this->structureIblockId, 'ID' => $primaryDeptId],
                false,
                ['ID', 'IBLOCK_SECTION_ID']
            )->Fetch();
            $parentId = (int)($sec['IBLOCK_SECTION_ID'] ?? 0);
            while ($parentId > 0 && !in_array($parentId, $visited, true)) {
                $visited[] = $parentId;
                $parentSec = CIBlockSection::GetList(
                    [],
                    ['IBLOCK_ID' => $this->structureIblockId, 'ID' => $parentId],
                    false,
                    ['ID', 'IBLOCK_SECTION_ID', 'UF_HEAD']
                )->Fetch();
                if (!$parentSec) {
                    break;
                }
                $headId = (int)($parentSec['UF_HEAD'] ?? 0);
                if ($headId > 0 && $headId !== $userId) {
                    $managerId = $headId;
                    break;
                }
                $parentId = (int)($parentSec['IBLOCK_SECTION_ID'] ?? 0);
            }
        }

        $managerName = $managerId > 0 ? $this->getUserInfo($managerId)['NAME'] : 'Руководитель не найден';
        $hrUsers = $this->resolveHrUsers($configuredHrDeptId);

        return [
            'DEPT_ID' => $primaryDeptId,
            'DEPT_NAME' => $deptName,
            'MANAGER_ID' => $managerId,
            'MANAGER_NAME' => $managerName,
            'HR_USERS' => $hrUsers,
        ];
    }

    private function resolveHrUsers(int $configuredHrDeptId): array
    {
        $hrDeptId = $configuredHrDeptId;

        if ($hrDeptId <= 0) {
            $sec = CIBlockSection::GetList(
                ['ID' => 'ASC'],
                ['IBLOCK_ID' => $this->structureIblockId, '%NAME' => 'Отдел кадров'],
                false,
                ['ID', 'UF_HEAD']
            )->Fetch();
            if ($sec) {
                $hrDeptId = (int)$sec['ID'];
            }
        }

        $result = [];
        if ($hrDeptId > 0) {
            $sec = CIBlockSection::GetList(
                [],
                ['IBLOCK_ID' => $this->structureIblockId, 'ID' => $hrDeptId],
                false,
                ['ID', 'UF_HEAD']
            )->Fetch();

            if ($sec && (int)$sec['UF_HEAD'] > 0) {
                $headInfo = $this->getUserInfo((int)$sec['UF_HEAD']);
                $result[$headInfo['ID']] = $headInfo;
            }

            $rs = CUser::GetList(
                ['ID' => 'ASC'],
                [],
                ['ACTIVE' => 'Y', 'UF_DEPARTMENT' => $hrDeptId],
                ['SELECT' => ['ID', 'NAME', 'LAST_NAME', 'LOGIN', 'WORK_POSITION']]
            );
            while ($u = $rs->Fetch()) {
                $info = $this->getUserInfo((int)$u['ID']);
                $result[$info['ID']] = $info;
            }
        }

        return array_values($result);
    }

    private function handlePost($request, int $userId): void
    {
        $action = (string)$request->getPost('ACTION');
        $conn = Application::getConnection();
        $helper = $conn->getSqlHelper();
        $now = date('Y-m-d H:i:s');

        if ($action === 'CREATE_REQUEST') {
            $type = trim((string)$request->getPost('VACATION_TYPE'));
            $dateFrom = trim((string)$request->getPost('DATE_FROM'));
            $dateTo = trim((string)$request->getPost('DATE_TO'));
            $comment = trim((string)$request->getPost('COMMENT'));

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $this->arResult['ERRORS'][] = 'Укажите корректные даты начала и окончания отпуска.';
                return;
            }

            if ($dateFrom > $dateTo) {
                $this->arResult['ERRORS'][] = 'Дата начала отпуска не может быть позже даты окончания.';
                return;
            }

            $routing = $this->resolveRoutingForUser($userId, (int)$this->arParams['HR_DEPARTMENT_ID']);
            $hrIds = array_map(static fn(array $u): int => (int)$u['ID'], $routing['HR_USERS']);
            $hrIdsStr = implode(',', $hrIds);

            $initialStage = $routing['MANAGER_ID'] > 0 ? 'WAIT_MANAGER' : (!empty($hrIds) ? 'WAIT_HR' : 'APPROVED');

            $sql = sprintf(
                "INSERT INTO b_custom_vacation_requests
                (AUTHOR_ID, DEPT_ID, DEPT_NAME, MANAGER_ID, HR_IDS, VACATION_TYPE, DATE_FROM, DATE_TO, COMMENT, STAGE, CREATED_AT, UPDATED_AT)
                VALUES (%d, %d, '%s', %d, '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s')",
                $userId,
                (int)$routing['DEPT_ID'],
                $helper->forSql((string)$routing['DEPT_NAME']),
                (int)$routing['MANAGER_ID'],
                $helper->forSql($hrIdsStr),
                $helper->forSql($type ?: 'Ежегодный оплачиваемый отпуск'),
                $helper->forSql($dateFrom),
                $helper->forSql($dateTo),
                $helper->forSql($comment),
                $helper->forSql($initialStage),
                $helper->forSql($now),
                $helper->forSql($now)
            );

            $conn->queryExecute($sql);
            $this->arResult['MESSAGES'][] = 'Заявление на отпуск создано и направлено по маршруту согласования.';
            return;
        }

        if ($action === 'DECISION') {
            $reqId = (int)$request->getPost('REQUEST_ID');
            $decision = (string)$request->getPost('DECISION'); // APPROVE | REJECT
            $stepComment = trim((string)$request->getPost('STEP_COMMENT'));

            if ($reqId <= 0 || !in_array($decision, ['APPROVE', 'REJECT'], true)) {
                $this->arResult['ERRORS'][] = 'Некорректные параметры решения по заявке.';
                return;
            }

            $row = $conn->queryScalar(sprintf("SELECT COUNT(*) FROM b_custom_vacation_requests WHERE ID = %d", $reqId));
            if ((int)$row <= 0) {
                $this->arResult['ERRORS'][] = 'Заявление не найдено.';
                return;
            }

            $item = $conn->query(sprintf("SELECT * FROM b_custom_vacation_requests WHERE ID = %d", $reqId))->fetch();
            $hrIds = array_filter(array_map('intval', explode(',', (string)$item['HR_IDS'])));
            $isManager = ((int)$item['MANAGER_ID'] === $userId) || $this->arResult['IS_ADMIN'];
            $isHr = in_array($userId, $hrIds, true) || $this->arResult['IS_ADMIN'];

            if ($item['STAGE'] === 'WAIT_MANAGER') {
                if (!$isManager) {
                    $this->arResult['ERRORS'][] = 'Согласовать этот этап может только руководитель отдела.';
                    return;
                }
                if ($decision === 'REJECT') {
                    $conn->queryExecute(sprintf(
                        "UPDATE b_custom_vacation_requests
                         SET STAGE = 'REJECTED', MANAGER_DECISION = 'REJECTED', MANAGER_COMMENT = '%s', UPDATED_AT = '%s'
                         WHERE ID = %d",
                        $helper->forSql($stepComment),
                        $helper->forSql($now),
                        $reqId
                    ));
                    $this->arResult['MESSAGES'][] = "Заявление #{$reqId} отклонено руководителем.";
                } else {
                    $nextStage = !empty($hrIds) ? 'WAIT_HR' : 'APPROVED';
                    $conn->queryExecute(sprintf(
                        "UPDATE b_custom_vacation_requests
                         SET STAGE = '%s', MANAGER_DECISION = 'APPROVED', MANAGER_COMMENT = '%s', UPDATED_AT = '%s'
                         WHERE ID = %d",
                        $helper->forSql($nextStage),
                        $helper->forSql($stepComment),
                        $helper->forSql($now),
                        $reqId
                    ));
                    $this->arResult['MESSAGES'][] = "Заявление #{$reqId} подписано руководителем и передано дальше ({$nextStage}).";
                }
                return;
            }

            if ($item['STAGE'] === 'WAIT_HR') {
                if (!$isHr) {
                    $this->arResult['ERRORS'][] = 'Подписать этот этап могут только сотрудники отдела кадров.';
                    return;
                }
                if ($decision === 'REJECT') {
                    $conn->queryExecute(sprintf(
                        "UPDATE b_custom_vacation_requests
                         SET STAGE = 'REJECTED', HR_DECISION = 'REJECTED', HR_COMMENT = '%s', UPDATED_AT = '%s'
                         WHERE ID = %d",
                        $helper->forSql($stepComment),
                        $helper->forSql($now),
                        $reqId
                    ));
                    $this->arResult['MESSAGES'][] = "Заявление #{$reqId} отклонено отделом кадров.";
                } else {
                    $conn->queryExecute(sprintf(
                        "UPDATE b_custom_vacation_requests
                         SET STAGE = 'APPROVED', HR_DECISION = 'APPROVED', HR_COMMENT = '%s', UPDATED_AT = '%s'
                         WHERE ID = %d",
                        $helper->forSql($stepComment),
                        $helper->forSql($now),
                        $reqId
                    ));
                    $this->arResult['MESSAGES'][] = "Заявление #{$reqId} полностью подписано и согласовано отделом кадров.";
                }
            }
        }
    }

    private function loadRequests(int $userId, bool $isAdmin, array $hrUsers): array
    {
        $conn = Application::getConnection();
        $res = $conn->query("SELECT * FROM b_custom_vacation_requests ORDER BY ID DESC LIMIT 50");
        $userCache = [];
        $items = [];

        $getName = static function (int $uid) use (&$userCache): string {
            if ($uid <= 0) {
                return '—';
            }
            if (!isset($userCache[$uid])) {
                $u = CUser::GetByID($uid)->Fetch();
                $userCache[$uid] = $u ? trim(($u['LAST_NAME'] ?? '') . ' ' . ($u['NAME'] ?? '')) ?: (string)$u['LOGIN'] : 'ID #' . $uid;
            }
            return $userCache[$uid];
        };

        while ($row = $res->fetch()) {
            $hrIds = array_filter(array_map('intval', explode(',', (string)$row['HR_IDS'])));
            $canAct = false;

            if ($isAdmin) {
                $canAct = in_array($row['STAGE'], ['WAIT_MANAGER', 'WAIT_HR'], true);
            } elseif ($row['STAGE'] === 'WAIT_MANAGER' && (int)$row['MANAGER_ID'] === $userId) {
                $canAct = true;
            } elseif ($row['STAGE'] === 'WAIT_HR' && in_array($userId, $hrIds, true)) {
                $canAct = true;
            }

            $hrNames = array_map($getName, $hrIds);
            $row['AUTHOR_NAME'] = $getName((int)$row['AUTHOR_ID']);
            $row['MANAGER_NAME'] = $getName((int)$row['MANAGER_ID']);
            $row['HR_NAMES_STR'] = !empty($hrNames) ? implode(', ', $hrNames) : 'Не назначен';
            $row['CAN_ACT'] = $canAct;
            $items[] = $row;
        }

        return $items;
    }
}
