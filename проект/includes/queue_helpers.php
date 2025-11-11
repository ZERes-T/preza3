<?php

declare(strict_types=1);

if (!function_exists('tableExists')) {
    /**
     * Проверяет существование таблицы в текущей схеме.
     */
    function tableExists(PDO $db, string $table): bool
    {
        static $cache = [];
        $tableKey = strtolower($table);

        if (array_key_exists($tableKey, $cache)) {
            return $cache[$tableKey];
        }

        $stmt = $db->prepare('SHOW TABLES LIKE ?');
        if ($stmt === false) {
            return $cache[$tableKey] = false;
        }

        try {
            $stmt->execute([$table]);
            $cache[$tableKey] = (bool)$stmt->fetch(PDO::FETCH_NUM);
        } catch (Throwable $e) {
            $cache[$tableKey] = false;
        }

        return $cache[$tableKey];
    }
}

/**
 * Проверяет наличие столбца в указанной таблице и кэширует результат на время выполнения.
 */
function tableColumnExists(PDO $db, string $table, string $column): bool
{
    static $cache = [];
    $tableKey = strtolower($table);
    $columnKey = strtolower($column);

    if (isset($cache[$tableKey][$columnKey])) {
        return $cache[$tableKey][$columnKey];
    }

    if (!tableExists($db, $table)) {
        $cache[$tableKey][$columnKey] = false;
        return false;
    }

    $tableSafe = str_replace('`', '``', $table);
    $sql = sprintf('SHOW COLUMNS FROM `%s` LIKE ?', $tableSafe);
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return $cache[$tableKey][$columnKey] = false;
    }

    try {
        $stmt->execute([$column]);
        $cache[$tableKey][$columnKey] = (bool)$stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $cache[$tableKey][$columnKey] = false;
    }

    return $cache[$tableKey][$columnKey];
}

/**
 * Проверяет наличие столбца в таблице `queues` и кэширует результат.
 */
function queueColumnExists(PDO $db, string $column): bool
{
    return tableColumnExists($db, 'queues', $column);
}

/**
 * Обеспечивает наличие необходимых столбцов для работы очереди.
 */
function ensureQueueSchema(PDO $db): void
{
    static $ensured = false;

    if ($ensured) {
        return;
    }

    $ensured = true;

    if (!tableExists($db, 'queue_users')) {
        return;
    }

    if (!tableColumnExists($db, 'queue_users', 'email')) {
        $db->exec('ALTER TABLE queue_users ADD COLUMN email VARCHAR(255) DEFAULT NULL AFTER phone');
    }
}

/**
 * Проверяет, является ли столбец сгенерированным (virtual/stored).
 */
function isGeneratedColumn(PDO $db, string $table, string $column): bool
{
    static $cache = [];
    $tableKey = strtolower($table);
    $columnKey = strtolower($column);

    if (isset($cache[$tableKey][$columnKey])) {
        return $cache[$tableKey][$columnKey];
    }

    if (!tableColumnExists($db, $table, $column)) {
        return $cache[$tableKey][$columnKey] = false;
    }

    $stmt = $db->prepare(
        'SELECT EXTRA FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
         LIMIT 1'
    );

    if ($stmt === false) {
        return $cache[$tableKey][$columnKey] = false;
    }

    try {
        $stmt->execute([$table, $column]);
        $extra = (string)$stmt->fetchColumn();
    } catch (Throwable $e) {
        $extra = '';
    }

    return $cache[$tableKey][$columnKey] = stripos($extra, 'GENERATED') !== false;
}

/**
 * Возвращает предустановленный справочник направлений на случай отсутствия описаний в базе.
 */
function defaultQueueCatalogue(): array
{
    return [
        1 => ['name' => 'Социальная поддержка', 'letter' => 'А', 'description' => 'Назначение выплат, субсидий и льгот.'],
        2 => ['name' => 'Регистрация недвижимости', 'letter' => 'Б', 'description' => 'Приём документов для Росреестра и кадастрового учёта.'],
        3 => ['name' => 'Запись актов гражданского состояния', 'letter' => 'В', 'description' => 'Услуги ЗАГС: регистрация брака, рождения, изменения ФИО.'],
        4 => ['name' => 'Госуслуги для бизнеса', 'letter' => 'Г', 'description' => 'Регистрация предприятий, лицензии, разрешения.'],
        5 => ['name' => 'Консультации', 'letter' => 'Д', 'description' => 'Выдача справок и консультации по другим вопросам.'],
    ];
}

/**
 * Получает метаданные очереди из таблицы `queues` и кэширует их на время выполнения.
 */
function getQueueMeta(PDO $db, int $queueId): ?array
{
    static $cache = [];

    if (isset($cache[$queueId])) {
        return $cache[$queueId];
    }

    $descriptionRequested = queueColumnExists($db, 'description');
    $select = $descriptionRequested
        ? 'SELECT id, name, letter, description FROM queues WHERE id = ? LIMIT 1'
        : 'SELECT id, name, letter FROM queues WHERE id = ? LIMIT 1';

    $stmt = $db->prepare($select);
    $stmt->execute([$queueId]);
    $meta = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($meta) {
        $meta['letter'] = trim((string)($meta['letter'] ?? '')) ?: 'Q';

        if (!$descriptionRequested || trim((string)($meta['description'] ?? '')) === '') {
            $defaults = defaultQueueCatalogue();
            $meta['description'] = $defaults[$queueId]['description'] ?? 'Приём по данному направлению ведётся специалистами центра.';
        }
    }

    return $cache[$queueId] = $meta;
}

/**
 * Возвращает метаданные очереди или выбрасывает исключение, если направление не найдено.
 */
function requireQueueMeta(PDO $db, int $queueId): array
{
    $meta = getQueueMeta($db, $queueId);
    if (!$meta) {
        throw new RuntimeException('Очередь с идентификатором ' . $queueId . ' не найдена.');
    }

    return $meta;
}

/**
 * Генерирует следующий номер в очереди и возвращает набор данных для вставки.
 */
function generateQueueCode(PDO $db, int $queueId): array
{
    $meta = requireQueueMeta($db, $queueId);
    $letter = $meta['letter'] ?: 'Q';

    $stmt = $db->prepare('SELECT MAX(CAST(queue_number AS UNSIGNED)) FROM queue_users WHERE queue_id = ?');
    $stmt->execute([$queueId]);
    $lastNumber = (int)$stmt->fetchColumn();

    $nextNumber = $lastNumber + 1;
    $queueNumber = str_pad((string)$nextNumber, 3, '0', STR_PAD_LEFT);

    return [
        'queue_id' => $queueId,
        'queue_letter' => $letter,
        'queue_number' => $queueNumber,
        'full_code' => $letter . $queueNumber,
        'meta' => $meta,
    ];
}

/**
 * Сохраняет новую запись в `queue_users` и возвращает идентификатор с кодом очереди.
 */
function createQueueTicket(PDO $db, int $queueId, string $name, string $phone = '', string $email = ''): array
{
    ensureQueueSchema($db);

    $code = generateQueueCode($db, $queueId);

    $fullCodeGenerated = isGeneratedColumn($db, 'queue_users', 'full_code');

    if ($fullCodeGenerated) {
        $insert = $db->prepare('
            INSERT INTO queue_users (queue_id, queue_letter, queue_number, user_name, phone, email, status, joined_at)
            VALUES (?, ?, ?, ?, ?, ?, \'waiting\', NOW())
        ');

        $insert->execute([
            $queueId,
            $code['queue_letter'],
            $code['queue_number'],
            $name,
            $phone,
            $email,
        ]);
    } else {
        $insert = $db->prepare('
            INSERT INTO queue_users (queue_id, queue_letter, queue_number, full_code, user_name, phone, email, status, joined_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, \'waiting\', NOW())
        ');

        $insert->execute([
            $queueId,
            $code['queue_letter'],
            $code['queue_number'],
            $code['full_code'],
            $name,
            $phone,
            $email,
        ]);
    }

    return [
        'id' => (int)$db->lastInsertId(),
        'full_code' => $code['full_code'],
        'queue_letter' => $code['queue_letter'],
        'queue_number' => $code['queue_number'],
    ];
}

/**
 * Возвращает контактную информацию по записи в очереди.
 */
function fetchQueueUserContact(PDO $db, int $queueUserId): ?array
{
    ensureQueueSchema($db);

    $stmt = $db->prepare('SELECT id, user_name, phone, email, full_code, queue_id FROM queue_users WHERE id = ? LIMIT 1');
    $stmt->execute([$queueUserId]);
    $contact = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$contact) {
        return null;
    }

    $queueId = (int)($contact['queue_id'] ?? 0);
    if ($queueId > 0) {
        $meta = getQueueMeta($db, $queueId);
        if ($meta) {
            $contact['queue_name'] = $meta['name'] ?? null;
            $contact['queue_description'] = $meta['description'] ?? null;
            $contact['queue_letter'] = $meta['letter'] ?? null;
        }
    }

    return $contact;
}

/**
 * Возвращает список очередей с количеством ожидающих.
 */
function fetchQueueOverview(PDO $db): array
{
    $descriptionRequested = queueColumnExists($db, 'description');
    $select = $descriptionRequested
        ? 'SELECT id, name, letter, description FROM queues ORDER BY id ASC'
        : 'SELECT id, name, letter FROM queues ORDER BY id ASC';

    $stmt = $db->query($select);
    $queues = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $defaults = defaultQueueCatalogue();

    $waitingMap = [];
    if (!empty($queues)) {
        $waitingStmt = $db->query("SELECT queue_id, COUNT(*) AS waiting FROM queue_users WHERE status IN ('waiting','returned','moved') GROUP BY queue_id");
        foreach ($waitingStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $waitingMap[(int)$row['queue_id']] = (int)$row['waiting'];
        }
    }

    if (empty($queues)) {
        foreach ($defaults as $id => $data) {
            $queues[] = ['id' => $id] + $data;
        }
    }

    foreach ($queues as &$queue) {
        $queue['letter'] = trim((string)($queue['letter'] ?? '')) ?: 'Q';
        $queueId = (int)$queue['id'];
        $queue['waiting'] = $waitingMap[$queueId] ?? 0;

        if (!array_key_exists('description', $queue) || trim((string)$queue['description']) === '') {
            $queue['description'] = $defaults[$queueId]['description'] ?? 'Приём по данному направлению ведётся специалистами центра.';
        }
    }
    unset($queue);

    return $queues;
}

/**
 * Преобразует букву очереди к латинице для безопасного отображения в URL/QR.
 */
function queueLetterToAscii(string $letter): string
{
    $char = mb_strtoupper(mb_substr($letter, 0, 1, 'UTF-8'), 'UTF-8');

    $map = [
        'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Д' => 'D',
        'Е' => 'E', 'Ё' => 'E', 'Ж' => 'ZH', 'З' => 'Z', 'И' => 'I',
        'Й' => 'I', 'К' => 'K', 'Л' => 'L', 'М' => 'M', 'Н' => 'N',
        'О' => 'O', 'П' => 'P', 'Р' => 'R', 'С' => 'S', 'Т' => 'T',
        'У' => 'U', 'Ф' => 'F', 'Х' => 'H', 'Ц' => 'TS', 'Ч' => 'CH',
        'Ш' => 'SH', 'Щ' => 'SCH', 'Ы' => 'Y', 'Э' => 'E', 'Ю' => 'YU', 'Я' => 'YA',
    ];

    if (isset($map[$char])) {
        return preg_replace('/[^A-Z0-9]/', '', $map[$char]);
    }

    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $char) ?: '';
    $ascii = strtoupper(preg_replace('/[^A-Z0-9]/', '', $ascii));

    return $ascii !== '' ? $ascii : 'Q';
}

/**
 * Подбирает сокращённое имя сотрудника для гражданских интерфейсов.
 */
function shortStaffName(?string $fullName): string
{
    if ($fullName === null) {
        return 'Сотрудник';
    }

    $normalized = trim(preg_replace('/\s+/u', ' ', $fullName));
    if ($normalized === '') {
        return 'Сотрудник';
    }

    $parts = explode(' ', $normalized);

    if (count($parts) >= 3) {
        $firstName = $parts[1];
        $lastInitial = mb_substr($parts[0], 0, 1, 'UTF-8');
        return $firstName . ' ' . $lastInitial . '.';
    }

    if (count($parts) === 2) {
        $firstName = $parts[0];
        $secondInitial = mb_substr($parts[1], 0, 1, 'UTF-8');
        return $firstName . ' ' . $secondInitial . '.';
    }

    return $parts[0];
}
