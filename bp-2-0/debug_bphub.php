<?php
define('NO_KEEP_STATISTIC', true);
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

use Bitrix\Main\Loader;
use Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable;

header('Content-Type: text/plain; charset=UTF-8');

global $USER;
$userId = (int)$USER->GetID();
echo "USER_ID: $userId\n";
echo "REQUEST_URI: " . ($_SERVER['REQUEST_URI'] ?? '') . "\n";
echo "GET: " . json_encode($_GET, JSON_UNESCAPED_UNICODE) . "\n";
echo "POST: " . json_encode($_POST, JSON_UNESCAPED_UNICODE) . "\n\n";

$iblockId = isset($_GET['iblock_id']) && is_numeric($_GET['iblock_id']) ? (int)$_GET['iblock_id'] : 0;
if ($iblockId <= 0 && Loader::includeModule('iblock')) {
    $rs = CIBlock::GetList([], ['=IBLOCK_TYPE_ID' => 'bitrix_processes', '=ACTIVE' => 'Y']);
    if ($ib = $rs->Fetch()) {
        $iblockId = (int)$ib['ID'];
        echo "Auto-selected IBLOCK_ID: $iblockId ({$ib['NAME']})\n";
    }
}

if ($iblockId > 0 && Loader::includeModule('iblock')) {
    $ib = CIBlock::GetList([], ['=ID' => $iblockId])->Fetch();
    echo "\n=== IBLOCK ($iblockId): " . ($ib['NAME'] ?? '?') . " ===\n";

    $fields = CIBlock::GetFields($iblockId);
    echo "ACTIVE_FROM IS_REQUIRED: " . ($fields['ACTIVE_FROM']['IS_REQUIRED'] ?? 'N') . "\n";
    echo "ACTIVE_TO   IS_REQUIRED: " . ($fields['ACTIVE_TO']['IS_REQUIRED'] ?? 'N') . "\n";

    echo "\n=== IBLOCK PROPERTIES ===\n";
    $rsProps = CIBlockProperty::GetList(['SORT' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']);
    while ($p = $rsProps->Fetch()) {
        echo sprintf(
            "ID=%d CODE=%s TYPE=%s USER_TYPE=%s REQ=%s MULT=%s NAME=%s\n",
            $p['ID'], $p['CODE'], $p['PROPERTY_TYPE'], $p['USER_TYPE'], $p['IS_REQUIRED'], $p['MULTIPLE'], $p['NAME']
        );
    }
}

echo "\n=== WORKFLOW TEMPLATES (exact iblock_$iblockId) ===\n";
if (Loader::includeModule('bizproc') && class_exists(WorkflowTemplateTable::class)) {
    $rows = WorkflowTemplateTable::getList([
        'select' => ['ID', 'NAME', 'AUTO_EXECUTE', 'DOCUMENT_TYPE', 'PARAMETERS'],
    ]);
    while ($row = $rows->fetch()) {
        $docType = $row['DOCUMENT_TYPE'];
        $docStr = is_array($docType) ? json_encode($docType, JSON_UNESCAPED_UNICODE) : (string)$docType;
        if ($iblockId > 0 && !preg_match('/(^|[^0-9])iblock_' . $iblockId . '($|[^0-9])/', $docStr)) {
            continue;
        }
        echo "TPL ID={$row['ID']} NAME={$row['NAME']} AUTO_EXECUTE={$row['AUTO_EXECUTE']} DOC_TYPE=$docStr PARAMS=" . json_encode($row['PARAMETERS'], JSON_UNESCAPED_UNICODE) . "\n";
    }
}

echo "\n=== TEST CREATE (only if ?test_add=Y) ===\n";
if ($iblockId > 0 && ($_GET['test_add'] ?? '') === 'Y' && Loader::includeModule('iblock')) {
    $el = new CIBlockElement();
    $fields = [
        'IBLOCK_ID' => $iblockId,
        'ACTIVE' => 'Y',
        'NAME' => 'DEBUG TEST ' . date('Y-m-d H:i:s'),
        'CREATED_BY' => $userId,
        'MODIFIED_BY' => $userId,
        'ACTIVE_FROM' => date('d.m.Y H:i:s'),
        'ACTIVE_TO' => date('d.m.Y H:i:s', strtotime('+1 day')),
    ];
    $res = $el->Add($fields, false, true, true);
    echo "Add result: " . var_export($res, true) . "\n";
    echo "LAST_ERROR: " . $el->LAST_ERROR . "\n";
}

echo "\nDONE.\n";