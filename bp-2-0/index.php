<?php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

$APPLICATION->SetTitle('Бизнес-процессы 2.0');

$APPLICATION->IncludeComponent(
    'bphub:hub',
    '',
    [
        'PAGE_SIZE' => 20,
        'ITEMS_LIMIT_PER_SOURCE' => 100,
        'SHOW_TASKS_TAB' => 'Y',
        'CHECK_ADD_PERMISSIONS' => 'Y',
        'CACHE_TIME' => 120,
        'EXTRA_PROCESSES' => [
            [
                'ID' => 'vacation_page',
                'SOURCE' => 'custom_page',
                'TITLE' => 'Заявления на отпуск (Сервисы)',
                'SECTION_CODE' => 'services',
                'SECTION_TITLE' => 'Сервисы',
                'CREATE_URL' => '/services/vacation/',
                'OPEN_IN_SLIDER' => true,
                'KEYWORDS' => 'отпуск отгул заявление кадры hr',
            ],
        ],
    ]
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
