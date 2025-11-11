<?php
return [
    'front_office' => [
        'label' => 'Фронт-офис очереди',
        'description' => 'Работа с электронной очередью, вызовом граждан и управлением потоками.',
        'route' => 'worker_page.php',
    ],
    'case_manager' => [
        'label' => 'Кейс-менеджер обращений',
        'description' => 'Распределение обращений, контроль сроков и коммуникация с заявителями.',
        'route' => 'applications.php',
    ],
    'specialist' => [
        'label' => 'Профильный специалист',
        'description' => 'Решение назначенных обращений и ведение внутренней переписки.',
        'route' => 'specialist_workspace.php',
    ],
    'supervisor' => [
        'label' => 'Руководитель смены',
        'description' => 'Мониторинг нагрузки, перераспределение и контроль качества работы.',
        'route' => 'supervisor_dashboard.php',
    ],
    'admin' => [
        'label' => 'Администратор системы',
        'description' => 'Управление пользователями, справочниками и настройками портала.',
        'route' => 'admin_page.php',
    ],
];
