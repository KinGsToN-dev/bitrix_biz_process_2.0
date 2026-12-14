<?php
require('/opt/www/bitrix/modules/main/include/prolog_before.php');

use Bitrix\Main\Loader;
use Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable;

Loader::includeModule('bizproc');
Loader::includeModule('iblock');

echo "=== 1. GREP /bizproc/start/ ===\n";
$startDir = '/opt/www/bizproc/start';
if (is_dir($startDir)) {
    foreach (glob($startDir . '/*.php') as $f) {
        echo "--- FILE: $f ---\n";
        $lines = file($f);
        foreach ($lines as $i => $l) {
            if (preg_match('/workflow_template_id|template_id|TEMPLATE_ID|ID|start|slider/i', $l)) {
                echo ($i+1) . ': ' . trim($l) . "\n";
            }
        }
    }
} else {
    echo "Dir not found: $startDir\n";
}

echo "\n=== 2. GREP модуль bizproc (start) ===\n";
$modDir = '/opt/www/bitrix/modules/bizproc';
if (is_dir($modDir)) {
    exec("grep -rn \"workflow_template_id\\|template_id\" $modDir/install/components $modDir/admin 2>/dev/null | head -n 40", $out);
    foreach ($out as $l) echo $l . "\n";
}

echo "\n=== 3. IBLOCK -> TEMPLATE MAP ===\n";
$rows = WorkflowTemplateTable::getList([
    'select' => ['ID', 'NAME', 'DOCUMENT_TYPE', 'AUTO_EXECUTE'],
])->fetchAll();

$map = [];
foreach ($rows as $r) {
    $dt = is_array($r['DOCUMENT_TYPE']) ? implode('|', $r['DOCUMENT_TYPE']) : (string)$r['DOCUMENT_TYPE'];
    if (preg_match('/iblock_(\d+)/', $dt, $m)) {
        $map[(int)$m[1]][] = [
            'TPL_ID' => (int)$r['ID'],
            'NAME' => $r['NAME'],
            'DOC_TYPE' => $dt,
            'AUTO' => $r['AUTO_EXECUTE'],
        ];
    }
}

$rs = CIBlock::GetList(['SORT' => 'ASC'], ['=IBLOCK_TYPE_ID' => 'bitrix_processes']);
while ($ib = $rs->Fetch()) {
    $id = (int)$ib['ID'];
    $has = !empty($map[$id]);
    echo sprintf(
        "IBLOCK %d (%s): %s\n",
        $id,
        $ib['NAME'],
        $has ? 'HAS TEMPLATE' : 'NO TEMPLATE'
    );
    if ($has) {
        foreach ($map[$id] as $t) {
            echo "   -> TPL #{$t['TPL_ID']} {$t['NAME']} [{$t['DOC_TYPE']}]\n";
        }
    }
}