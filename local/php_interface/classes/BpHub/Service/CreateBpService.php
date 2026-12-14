<?php
namespace BpHub\Service;

use Bitrix\Main\Context;
use Bitrix\Main\Loader;
use Bitrix\Main\Data\Cache;
use Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable;

class CreateBpService
{
    private int $userId;
    private string $processesIblockType;
    private bool $checkAddPermissions;

    public function __construct(
        int $userId,
        string $processesIblockType = 'bitrix_processes',
        bool $checkAddPermissions = true
    ) {
        $this->userId = $userId;
        $this->processesIblockType = $processesIblockType;
        $this->checkAddPermissions = $checkAddPermissions;
    }

    public function process(int $iblockId): array
    {
        if (!Loader::includeModule('iblock')) {
            return ['_FATAL_ERROR' => 'Модуль iblock не подключен.'];
        }

        $iblock = \CIBlock::GetList(
            [],
            [
                '=ID' => $iblockId,
                '=IBLOCK_TYPE_ID' => $this->processesIblockType,
                '=ACTIVE' => 'Y',
            ]
        )->Fetch();

        if (!$iblock) {
            return ['_FATAL_ERROR' => 'Бизнес-процесс не найден или неактивен.'];
        }

        if ($this->checkAddPermissions && !\CIBlockSectionRights::UserHasRightTo($iblockId, 0, 'section_element_bind')) {
            return ['_FATAL_ERROR' => 'У вас нет прав на запуск этого бизнес-процесса.'];
        }

        $properties = $this->getIblockProperties($iblockId);
        $wfTemplates = $this->getIblockWorkflowTemplates($iblockId);
        $usersList = $this->getActiveUsersList();

        $iblockFields = \CIBlock::GetFields($iblockId);
        $needActiveFrom = (($iblockFields['ACTIVE_FROM']['IS_REQUIRED'] ?? 'N') === 'Y');
        $needActiveTo   = (($iblockFields['ACTIVE_TO']['IS_REQUIRED'] ?? 'N') === 'Y');

        $request = Context::getCurrent()->getRequest();
        $errors = [];
        $createdElementId = 0;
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
                    $vals = is_array($rawVal)
                        ? array_filter(array_map('trim', $rawVal), static fn($v) => $v !== '')
                        : [];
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
                    \AddMessage2Log('BPHUB ADD ERROR: ' . (string)$el->LAST_ERROR . ' fields=' . json_encode($fields, JSON_UNESCAPED_UNICODE), 'bphub');
                } else {
                    $createdElementId = $newId;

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

        return [
            'IBLOCK' => $iblock,
            'IBLOCK_FIELDS' => $iblockFields,
            'SHOW_ACTIVE_FIELDS' => !$hasDateProps,
            'PROPERTIES' => $properties,
            'WF_TEMPLATES' => $wfTemplates,
            'USERS_LIST' => $usersList,
            'ERRORS' => $errors,
            'CREATED_ELEMENT_ID' => $createdElementId,
            'VALUES' => $submittedValues,
        ];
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
}