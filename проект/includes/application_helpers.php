<?php
/**
 * Набор функций для работы с заявками граждан.
 */

if (!function_exists('tableExists')) {
    /**
     * Проверяет наличие таблицы в текущей базе данных.
     */
    function tableExists(PDO $db, string $tableName): bool
    {
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $stmt->execute([$tableName]);

        return (int)$stmt->fetchColumn() > 0;
    }
}

if (!function_exists('ensureApplicationTables')) {
    /**
     * Создаёт таблицы для заявлений и истории статусов, если они ещё не существуют.
     */
    function ensureApplicationTables(PDO $db): void
    {
        $db->exec(
            "CREATE TABLE IF NOT EXISTS applications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tracking_code VARCHAR(32) NOT NULL UNIQUE,
                access_token CHAR(64) DEFAULT NULL,
                applicant_name VARCHAR(255) NOT NULL,
                applicant_phone VARCHAR(32) DEFAULT NULL,
                applicant_email VARCHAR(255) DEFAULT NULL,
                service_category VARCHAR(120) NOT NULL,
                description TEXT,
                status VARCHAR(60) NOT NULL DEFAULT 'Получено',
                submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->exec(
            "CREATE TABLE IF NOT EXISTS application_updates (
                id INT AUTO_INCREMENT PRIMARY KEY,
                application_id INT NOT NULL,
                status VARCHAR(60) NOT NULL,
                comment TEXT,
                updated_by INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_updates_application
                    FOREIGN KEY (application_id) REFERENCES applications (id)
                    ON DELETE CASCADE,
                INDEX idx_application_created_at (application_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $assignmentColumns = [
            'application_id INT NOT NULL PRIMARY KEY',
            'assigned_to INT NULL',
            'assigned_role VARCHAR(60) NOT NULL',
            "priority ENUM('Низкий','Средний','Высокий','Критический') NOT NULL DEFAULT 'Средний'",
            'due_date DATE NULL',
            'assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'INDEX idx_application (application_id)',
            'INDEX idx_assigned_to (assigned_to)',
            'INDEX idx_priority_due (priority, due_date)'
        ];

        $db->exec(
            "CREATE TABLE IF NOT EXISTS application_assignments (" .
            implode(",\n                ", $assignmentColumns) .
            ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $assignmentColumnChecks = [
            'priority' => "ALTER TABLE application_assignments ADD COLUMN priority ENUM('Низкий','Средний','Высокий','Критический') NOT NULL DEFAULT 'Средний' AFTER assigned_role",
            'due_date' => "ALTER TABLE application_assignments ADD COLUMN due_date DATE NULL AFTER priority",
            'idx_priority_due' => 'ALTER TABLE application_assignments ADD INDEX idx_priority_due (priority, due_date)'
        ];

        $applicationColumnCheckStmt = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND COLUMN_NAME = ?"
        );

        $applicationIndexCheckStmt = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND INDEX_NAME = ?"
        );

        $applicationColumnCheckStmt->execute(['access_token']);
        if ((int)$applicationColumnCheckStmt->fetchColumn() === 0) {
            $db->exec("ALTER TABLE applications ADD COLUMN access_token CHAR(64) DEFAULT NULL AFTER tracking_code");
        }

        $applicationIndexCheckStmt->execute(['idx_app_access_token']);
        if ((int)$applicationIndexCheckStmt->fetchColumn() === 0) {
            $db->exec("ALTER TABLE applications ADD UNIQUE INDEX idx_app_access_token (access_token)");
        }

        $indexCheckStmt = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'application_assignments' AND INDEX_NAME = ?"
        );

        $columnCheckStmt = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'application_assignments' AND COLUMN_NAME = ?"
        );

        foreach ($assignmentColumnChecks as $key => $sql) {
            if (strpos($key, 'idx_') === 0) {
                $indexCheckStmt->execute([$key]);
                if ((int)$indexCheckStmt->fetchColumn() === 0) {
                    $db->exec($sql);
                }
            } else {
                $columnCheckStmt->execute([$key]);
                if ((int)$columnCheckStmt->fetchColumn() === 0) {
                    $db->exec($sql);
                }
            }
        }

        $db->exec(
            "CREATE TABLE IF NOT EXISTS application_notes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                application_id INT NOT NULL,
                author_id INT NULL,
                note TEXT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_application_created (application_id, created_at),
                INDEX idx_author (author_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->exec(
            "CREATE TABLE IF NOT EXISTS application_messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                application_id INT NOT NULL,
                direction ENUM('citizen','staff') NOT NULL DEFAULT 'citizen',
                author_id INT NULL,
                author_name VARCHAR(255) DEFAULT NULL,
                author_email VARCHAR(255) DEFAULT NULL,
                message TEXT,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_application_created (application_id, created_at),
                INDEX idx_application_direction (application_id, direction),
                INDEX idx_author_id (author_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $db->exec(
            "CREATE TABLE IF NOT EXISTS application_files (
                id INT AUTO_INCREMENT PRIMARY KEY,
                message_id INT NOT NULL,
                original_name VARCHAR(255) NOT NULL,
                stored_name VARCHAR(255) NOT NULL,
                mime_type VARCHAR(120) DEFAULT NULL,
                size INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_message_id (message_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $applicationsTableExists = tableExists($db, 'applications');
        if ($applicationsTableExists) {
            $applicationsMetaStmt = $db->prepare(
                "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications'"
            );
            $applicationsMetaStmt->execute();
            $applicationsMeta = $applicationsMetaStmt->fetch(PDO::FETCH_ASSOC);

            if ($applicationsMeta && strtoupper((string)$applicationsMeta['ENGINE']) === 'INNODB') {
                $assignmentConstraintStmt = $db->prepare(
                    "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_assignment_application'"
                );
                $assignmentConstraintStmt->execute();

                if ((int)$assignmentConstraintStmt->fetchColumn() === 0) {
                    $db->exec(
                        'ALTER TABLE application_assignments ' .
                        'ADD CONSTRAINT fk_assignment_application FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE'
                    );
                }
            }
        }

        $usersTableExists = tableExists($db, 'users');
        if ($usersTableExists) {
            $userIdMetaStmt = $db->prepare(
                "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'id'"
            );
            $userIdMetaStmt->execute();
            $userIdMeta = $userIdMetaStmt->fetch(PDO::FETCH_ASSOC);

            if ($userIdMeta && isset($userIdMeta['COLUMN_TYPE'])) {
                $assignmentMetaStmt = $db->prepare(
                    "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'application_assignments' AND COLUMN_NAME = 'assigned_to'"
                );
                $assignmentMetaStmt->execute();
                $assignmentMeta = $assignmentMetaStmt->fetch(PDO::FETCH_ASSOC);

                if (!$assignmentMeta || $assignmentMeta['COLUMN_TYPE'] !== $userIdMeta['COLUMN_TYPE']) {
                    $db->exec('ALTER TABLE application_assignments MODIFY assigned_to ' . $userIdMeta['COLUMN_TYPE'] . ' NULL');
                }

                $noteAuthorMetaStmt = $db->prepare(
                    "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'application_notes' AND COLUMN_NAME = 'author_id'"
                );
                $noteAuthorMetaStmt->execute();
                $noteAuthorMeta = $noteAuthorMetaStmt->fetch(PDO::FETCH_ASSOC);

                if (!$noteAuthorMeta || $noteAuthorMeta['COLUMN_TYPE'] !== $userIdMeta['COLUMN_TYPE']) {
                    $db->exec('ALTER TABLE application_notes MODIFY author_id ' . $userIdMeta['COLUMN_TYPE'] . ' NULL');
                }

                $messageAuthorMetaStmt = $db->prepare(
                    "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'application_messages' AND COLUMN_NAME = 'author_id'"
                );
                $messageAuthorMetaStmt->execute();
                $messageAuthorMeta = $messageAuthorMetaStmt->fetch(PDO::FETCH_ASSOC);

                if (!$messageAuthorMeta || $messageAuthorMeta['COLUMN_TYPE'] !== $userIdMeta['COLUMN_TYPE']) {
                    $db->exec('ALTER TABLE application_messages MODIFY author_id ' . $userIdMeta['COLUMN_TYPE'] . ' NULL');
                }
            }

            $constraintExistsStmt = $db->prepare(
                "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_assignment_user'"
            );
            $constraintExistsStmt->execute();

            if ((int)$constraintExistsStmt->fetchColumn() === 0) {
                $usersMetaStmt = $db->prepare(
                    "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'"
                );
                $usersMetaStmt->execute();
                $usersMeta = $usersMetaStmt->fetch(PDO::FETCH_ASSOC);

                if ($usersMeta && strtoupper((string)$usersMeta['ENGINE']) === 'INNODB') {
                    $db->exec(
                        'ALTER TABLE application_assignments ' .
                        'ADD CONSTRAINT fk_assignment_user FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL'
                    );
                }
            }

            $noteConstraintStmt = $db->prepare(
                "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_notes_author'"
            );
            $noteConstraintStmt->execute();

            if ((int)$noteConstraintStmt->fetchColumn() === 0) {
                $usersMetaStmt = $db->prepare(
                    "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'"
                );
                $usersMetaStmt->execute();
                $usersMeta = $usersMetaStmt->fetch(PDO::FETCH_ASSOC);

                if ($usersMeta && strtoupper((string)$usersMeta['ENGINE']) === 'INNODB') {
                    $db->exec(
                        'ALTER TABLE application_notes ' .
                        'ADD CONSTRAINT fk_notes_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL'
                    );
                }
            }

            $messageConstraintStmt = $db->prepare(
                "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_messages_author'"
            );
            $messageConstraintStmt->execute();

            if ((int)$messageConstraintStmt->fetchColumn() === 0) {
                $usersMetaStmt = $db->prepare(
                    "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'"
                );
                $usersMetaStmt->execute();
                $usersMeta = $usersMetaStmt->fetch(PDO::FETCH_ASSOC);

                if ($usersMeta && strtoupper((string)$usersMeta['ENGINE']) === 'INNODB') {
                    $db->exec(
                        'ALTER TABLE application_messages ' .
                        'ADD CONSTRAINT fk_messages_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL'
                    );
                }
            }
        }

        $nullableMetaStmt = $db->prepare(
            "SELECT COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'application_assignments' AND COLUMN_NAME = 'assigned_to'"
        );
        $nullableMetaStmt->execute();
        $nullableMeta = $nullableMetaStmt->fetch(PDO::FETCH_ASSOC);

        if ($nullableMeta && strtoupper((string)$nullableMeta['IS_NULLABLE']) === 'NO') {
            $columnType = $nullableMeta['COLUMN_TYPE'] ?? 'INT';
            $db->exec('ALTER TABLE application_assignments MODIFY assigned_to ' . $columnType . ' NULL');
        }

        $notesConstraintStmt = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_notes_application'"
        );
        $notesConstraintStmt->execute();

        if ((int)$notesConstraintStmt->fetchColumn() === 0) {
            $applicationsMetaStmt = $db->prepare(
                "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications'"
            );
            $applicationsMetaStmt->execute();
            $applicationsMeta = $applicationsMetaStmt->fetch(PDO::FETCH_ASSOC);

            if ($applicationsMeta && strtoupper((string)$applicationsMeta['ENGINE']) === 'INNODB') {
                $db->exec(
                    'ALTER TABLE application_notes ' .
                    'ADD CONSTRAINT fk_notes_application FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE'
                );
            }
        }

        $messageAppConstraintStmt = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_messages_application'"
        );
        $messageAppConstraintStmt->execute();

        if ((int)$messageAppConstraintStmt->fetchColumn() === 0) {
            $applicationsMetaStmt = $db->prepare(
                "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications'"
            );
            $applicationsMetaStmt->execute();
            $applicationsMeta = $applicationsMetaStmt->fetch(PDO::FETCH_ASSOC);

            if ($applicationsMeta && strtoupper((string)$applicationsMeta['ENGINE']) === 'INNODB') {
                $db->exec(
                    'ALTER TABLE application_messages ' .
                    'ADD CONSTRAINT fk_messages_application FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE'
                );
            }
        }

        $filesConstraintStmt = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_files_message'"
        );
        $filesConstraintStmt->execute();

        if ((int)$filesConstraintStmt->fetchColumn() === 0) {
            $messagesMetaStmt = $db->prepare(
                "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'application_messages'"
            );
            $messagesMetaStmt->execute();
            $messagesMeta = $messagesMetaStmt->fetch(PDO::FETCH_ASSOC);

            if ($messagesMeta && strtoupper((string)$messagesMeta['ENGINE']) === 'INNODB') {
                $db->exec(
                    'ALTER TABLE application_files ' .
                    'ADD CONSTRAINT fk_files_message FOREIGN KEY (message_id) REFERENCES application_messages (id) ON DELETE CASCADE'
                );
            }
        }

        ensureApplicationAccessTokens($db);

    }
}

if (!function_exists('ensureStaffColumns')) {
    /**
     * Добавляет недостающие поля в таблицу пользователей для поддержки e-mail и специализаций.
     */
    function ensureStaffColumns(PDO $db): void
    {
        $columns = [
            'email' => "ALTER TABLE users ADD COLUMN email VARCHAR(255) DEFAULT NULL AFTER username",
            'specialization' => "ALTER TABLE users ADD COLUMN specialization VARCHAR(120) DEFAULT NULL AFTER role"
        ];

        $checkStmt = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = ?"
        );

        foreach ($columns as $column => $alterSql) {
            $checkStmt->execute([$column]);
            if ((int)$checkStmt->fetchColumn() === 0) {
                $db->exec($alterSql);
            }
        }

        $rolesConfigPath = __DIR__ . '/../config/staff_roles.php';
        if (file_exists($rolesConfigPath)) {
            $rolesConfig = require $rolesConfigPath;
            if (is_array($rolesConfig) && !empty($rolesConfig)) {
                $roleKeys = array_keys($rolesConfig);
                $firstKey = function_exists('array_key_first') ? array_key_first($rolesConfig) : reset($roleKeys);
                $defaultRole = $firstKey !== null ? (string)$firstKey : 'front_office';

                $metaStmt = $db->query(
                    "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role' LIMIT 1"
                );
                $columnType = $metaStmt ? $metaStmt->fetchColumn() : null;

                $normalizeRole = static function (string $value) use ($roleKeys) {
                    $map = [
                        'worker' => 'front_office',
                        'operator' => 'front_office',
                        'queue_operator' => 'front_office',
                        'manager' => 'case_manager',
                    ];

                    if (isset($map[$value])) {
                        return $map[$value];
                    }

                    return in_array($value, $roleKeys, true) ? $value : null;
                };

                $needsAlter = false;
                $existingRoles = [];

                if (is_string($columnType) && stripos($columnType, 'enum(') === 0) {
                    if (preg_match_all("/'([^']+)'/", $columnType, $matches)) {
                        $existingRoles = $matches[1];
                    }

                    $missingRoles = array_diff($roleKeys, $existingRoles);
                    $legacyRoles = array_filter($existingRoles, static fn($role) => !in_array($role, $roleKeys, true));
                    if (!empty($missingRoles) || !empty($legacyRoles)) {
                        $needsAlter = true;
                    }
                } else {
                    $needsAlter = true;
                }

                if ($needsAlter) {
                    $updateStmt = $db->prepare('UPDATE users SET role = ? WHERE role = ?');
                    foreach (['worker', 'operator', 'queue_operator', 'manager'] as $legacyRole) {
                        $normalized = $normalizeRole($legacyRole);
                        if ($normalized !== null) {
                            $updateStmt->execute([$normalized, $legacyRole]);
                        }
                    }

                    $enumValues = implode("','", array_map(static fn($role) => addslashes($role), $roleKeys));
                    $alterSql = sprintf(
                        "ALTER TABLE users MODIFY role ENUM('%s') NOT NULL DEFAULT '%s'",
                        $enumValues,
                        addslashes((string)$defaultRole)
                    );
                    $db->exec($alterSql);
                }
            }
        }
    }
}

if (!function_exists('generateTrackingCode')) {
    /**
     * Генерирует уникальный код отслеживания вида REQ-YYMMDD-XXXXXX.
     */
    function generateTrackingCode(PDO $db): string
    {
        do {
            $code = 'REQ-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
            $stmt = $db->prepare('SELECT COUNT(*) FROM applications WHERE tracking_code = ?');
            $stmt->execute([$code]);
            $exists = (int)$stmt->fetchColumn() > 0;
        } while ($exists);

        return $code;
    }
}

if (!function_exists('generateApplicationAccessToken')) {
    /**
     * Генерирует безопасный токен доступа к порталу обращения.
     */
    function generateApplicationAccessToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}

if (!function_exists('assignApplicationAccessToken')) {
    /**
     * Возвращает существующий токен обращения или создаёт новый.
     */
    function assignApplicationAccessToken(PDO $db, int $applicationId): string
    {
        if ($applicationId <= 0) {
            return '';
        }

        $currentStmt = $db->prepare('SELECT access_token FROM applications WHERE id = ?');
        $currentStmt->execute([$applicationId]);
        $current = $currentStmt->fetchColumn();

        if (is_string($current) && $current !== '') {
            return $current;
        }

        $checkStmt = $db->prepare('SELECT COUNT(*) FROM applications WHERE access_token = ?');
        $updateStmt = $db->prepare('UPDATE applications SET access_token = ? WHERE id = ?');

        do {
            $token = generateApplicationAccessToken();
            $checkStmt->execute([$token]);
        } while ((int)$checkStmt->fetchColumn() > 0);

        $updateStmt->execute([$token, $applicationId]);

        return $token;
    }
}

if (!function_exists('ensureApplicationAccessTokens')) {
    /**
     * Заполняет токены доступа для обращений, если они отсутствуют.
     */
    function ensureApplicationAccessTokens(PDO $db): void
    {
        $selectStmt = $db->prepare('SELECT id FROM applications WHERE access_token IS NULL OR access_token = "" LIMIT 100');

        while (true) {
            $selectStmt->execute();
            $ids = $selectStmt->fetchAll(PDO::FETCH_COLUMN);

            if (empty($ids)) {
                break;
            }

            foreach ($ids as $id) {
                assignApplicationAccessToken($db, (int)$id);
            }

            if (count($ids) < 100) {
                break;
            }
        }
    }
}

if (!function_exists('getApplicationStatusOptions')) {
    /**
     * Доступные статусы обработки заявления.
     */
    function getApplicationStatusOptions(): array
    {
        return [
            'Получено',
            'В обработке',
            'Ожидает дополнительных документов',
            'На рассмотрении специалиста',
            'Решение принято',
            'Готово к выдаче',
            'Завершено',
            'Отказано'
        ];
    }
}

if (!function_exists('getApplicationPortalPath')) {
    /**
     * Возвращает относительный путь к защищённому порталу обращения.
     */
    function getApplicationPortalPath(string $trackingCode, string $token): string
    {
        return '/application_portal.php?code=' . rawurlencode($trackingCode) . '&token=' . rawurlencode($token);
    }
}

if (!function_exists('findApplicationByAccessPair')) {
    /**
     * Ищет обращение по коду и токену доступа.
     */
    function findApplicationByAccessPair(PDO $db, string $trackingCode, string $token): ?array
    {
        $trackingCode = trim($trackingCode);
        $token = trim($token);

        if ($trackingCode === '' || $token === '') {
            return null;
        }

        $stmt = $db->prepare('SELECT * FROM applications WHERE tracking_code = ? AND access_token = ?');
        $stmt->execute([$trackingCode, $token]);

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        return $application ?: null;
    }
}

if (!function_exists('fetchApplicationTimeline')) {
    /**
     * Возвращает историю обновлений обращения в хронологическом порядке.
     */
    function fetchApplicationTimeline(PDO $db, int $applicationId): array
    {
        $stmt = $db->prepare(
            'SELECT au.*, u.full_name FROM application_updates au '
            . 'LEFT JOIN users u ON u.id = au.updated_by WHERE au.application_id = ? ORDER BY au.created_at ASC, au.id ASC'
        );
        $stmt->execute([$applicationId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('getApplicationStorageDirectory')) {
    /**
     * Возвращает каталог для вложений обращения.
     */
    function getApplicationStorageDirectory(int $applicationId, bool $ensureExists = false): string
    {
        $baseDir = __DIR__ . '/../storage/applications';

        if ($ensureExists && !is_dir($baseDir)) {
            if (!@mkdir($baseDir, 0775, true) && !is_dir($baseDir)) {
                throw new RuntimeException('Не удалось подготовить каталог хранения вложений.');
            }
        }

        $applicationDir = $baseDir . '/' . $applicationId;

        if ($ensureExists && !is_dir($applicationDir)) {
            if (!@mkdir($applicationDir, 0770, true) && !is_dir($applicationDir)) {
                throw new RuntimeException('Не удалось создать каталог обращения.');
            }
        }

        return $applicationDir;
    }
}

if (!function_exists('normalizeUploadedFilesArray')) {
    /**
     * Преобразует массив $_FILES в плоский список файлов.
     */
    function normalizeUploadedFilesArray(array $files): array
    {
        if (!isset($files['name'])) {
            return [];
        }

        $normalized = [];

        if (is_array($files['name'])) {
            foreach ($files['name'] as $index => $name) {
                $normalized[] = [
                    'name' => $name,
                    'type' => $files['type'][$index] ?? '',
                    'tmp_name' => $files['tmp_name'][$index] ?? '',
                    'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $files['size'][$index] ?? 0,
                ];
            }
        } else {
            $normalized[] = [
                'name' => $files['name'],
                'type' => $files['type'] ?? '',
                'tmp_name' => $files['tmp_name'] ?? '',
                'error' => $files['error'] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'] ?? 0,
            ];
        }

        return $normalized;
    }
}

if (!function_exists('storeApplicationAttachment')) {
    /**
     * Сохраняет вложение обращения и возвращает его данные.
     */
    function storeApplicationAttachment(PDO $db, int $applicationId, int $messageId, array $file): array
    {
        $constraints = [
            'max_size' => 10 * 1024 * 1024,
            'forbidden_extensions' => ['php', 'phtml', 'phar', 'cgi', 'pl', 'exe', 'sh', 'bat', 'cmd'],
        ];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Не удалось загрузить файл. Попробуйте ещё раз.');
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $constraints['max_size']) {
            throw new RuntimeException('Размер файла превышает допустимый предел (10 МБ).');
        }

        $originalName = trim((string)($file['name'] ?? 'document'));
        if ($originalName === '') {
            $originalName = 'document';
        }

        $extension = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
        if ($extension !== '' && in_array($extension, $constraints['forbidden_extensions'], true)) {
            throw new RuntimeException('Загрузка файлов данного типа запрещена.');
        }

        $storageDir = getApplicationStorageDirectory($applicationId, true);
        $storedName = bin2hex(random_bytes(16));
        if ($extension !== '') {
            $storedName .= '.' . preg_replace('/[^a-z0-9]+/i', '', $extension);
        }

        $tmpPath = $file['tmp_name'] ?? '';
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new RuntimeException('Файл не найден на сервере.');
        }

        $destination = $storageDir . '/' . $storedName;
        if (!@move_uploaded_file($tmpPath, $destination)) {
            throw new RuntimeException('Не удалось сохранить файл на сервере.');
        }

        @chmod($destination, 0640);

        $mimeType = null;
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mimeType = finfo_file($finfo, $destination) ?: null;
                finfo_close($finfo);
            }
        }

        if ($mimeType === null) {
            $mimeType = $file['type'] ?? null;
        }

        $insertStmt = $db->prepare(
            'INSERT INTO application_files (message_id, original_name, stored_name, mime_type, size) VALUES (?, ?, ?, ?, ?)'
        );
        $insertStmt->execute([
            $messageId,
            mb_substr($originalName, 0, 255),
            $storedName,
            $mimeType,
            $size,
        ]);

        $fileId = (int)$db->lastInsertId();

        return [
            'id' => $fileId,
            'message_id' => $messageId,
            'original_name' => $originalName,
            'stored_name' => $storedName,
            'mime_type' => $mimeType,
            'size' => $size,
            'path' => $destination,
        ];
    }
}

if (!function_exists('createApplicationMessage')) {
    /**
     * Создаёт сообщение обращения и сохраняет вложения.
     */
    function createApplicationMessage(PDO $db, array $data, array $files = []): array
    {
        $applicationId = (int)($data['application_id'] ?? 0);
        if ($applicationId <= 0) {
            throw new InvalidArgumentException('Не указан идентификатор обращения.');
        }

        $direction = in_array($data['direction'] ?? 'citizen', ['citizen', 'staff'], true)
            ? $data['direction']
            : 'citizen';

        $authorId = isset($data['author_id']) ? ($data['author_id'] !== null ? (int)$data['author_id'] : null) : null;
        $authorName = trim((string)($data['author_name'] ?? ''));
        $authorEmail = trim((string)($data['author_email'] ?? ''));
        $messageText = trim((string)($data['message'] ?? ''));

        $normalizedFiles = [];
        foreach ($files as $file) {
            if (!is_array($file)) {
                continue;
            }

            $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if ($error !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Одно из вложений не удалось загрузить.');
            }

            $normalizedFiles[] = $file;
        }

        if ($messageText === '' && empty($normalizedFiles)) {
            throw new RuntimeException('Добавьте текст сообщения или вложение.');
        }

        $db->beginTransaction();

        try {
            $stmt = $db->prepare(
                'INSERT INTO application_messages (application_id, direction, author_id, author_name, author_email, message) '
                . 'VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $applicationId,
                $direction,
                $authorId,
                $authorName !== '' ? $authorName : null,
                $authorEmail !== '' ? $authorEmail : null,
                $messageText !== '' ? $messageText : null,
            ]);

            $messageId = (int)$db->lastInsertId();
            $attachments = [];

            foreach ($normalizedFiles as $file) {
                $attachments[] = storeApplicationAttachment($db, $applicationId, $messageId, $file);
            }

            $db->commit();

            $messageStmt = $db->prepare(
                'SELECT m.*, u.full_name FROM application_messages m '
                . 'LEFT JOIN users u ON u.id = m.author_id WHERE m.id = ?'
            );
            $messageStmt->execute([$messageId]);
            $message = $messageStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $message['attachments'] = $attachments;

            return $message;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}

if (!function_exists('fetchApplicationAttachmentsByMessage')) {
    /**
     * Возвращает вложения сгруппированные по идентификатору сообщения.
     */
    function fetchApplicationAttachmentsByMessage(PDO $db, array $messageIds): array
    {
        if (empty($messageIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($messageIds), '?'));
        $stmt = $db->prepare(
            "SELECT * FROM application_files WHERE message_id IN ({$placeholders}) ORDER BY id ASC"
        );
        $stmt->execute($messageIds);

        $attachments = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $messageId = (int)$row['message_id'];
            if (!isset($attachments[$messageId])) {
                $attachments[$messageId] = [];
            }
            $attachments[$messageId][] = $row;
        }

        return $attachments;
    }
}

if (!function_exists('fetchApplicationMessages')) {
    /**
     * Возвращает переписку по обращению с вложениями.
     */
    function fetchApplicationMessages(PDO $db, int $applicationId): array
    {
        $stmt = $db->prepare(
            'SELECT m.*, u.full_name FROM application_messages m '
            . 'LEFT JOIN users u ON u.id = m.author_id WHERE m.application_id = ? ORDER BY m.created_at ASC, m.id ASC'
        );
        $stmt->execute([$applicationId]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if (empty($messages)) {
            return [];
        }

        $messageIds = array_map(static fn($row) => (int)$row['id'], $messages);
        $attachments = fetchApplicationAttachmentsByMessage($db, $messageIds);

        foreach ($messages as &$message) {
            $messageId = (int)$message['id'];
            $message['attachments'] = $attachments[$messageId] ?? [];
        }
        unset($message);

        return $messages;
    }
}

if (!function_exists('fetchApplicationMessageFile')) {
    /**
     * Возвращает данные файла и связанного сообщения.
     */
    function fetchApplicationMessageFile(PDO $db, int $fileId): ?array
    {
        $stmt = $db->prepare(
            'SELECT f.*, m.application_id, m.direction, m.author_id, m.author_name, m.author_email '
            . 'FROM application_files f '
            . 'INNER JOIN application_messages m ON m.id = f.message_id WHERE f.id = ?'
        );
        $stmt->execute([$fileId]);
        $file = $stmt->fetch(PDO::FETCH_ASSOC);

        return $file ?: null;
    }
}

if (!function_exists('getApplicationAttachmentPath')) {
    /**
     * Формирует путь к физическому файлу вложения.
     */
    function getApplicationAttachmentPath(array $file): string
    {
        $applicationId = (int)($file['application_id'] ?? 0);
        $storedName = $file['stored_name'] ?? '';

        if ($applicationId <= 0 || $storedName === '') {
            return '';
        }

        return getApplicationStorageDirectory($applicationId) . '/' . $storedName;
    }
}

if (!function_exists('fetchApplicationAssignees')) {
    /**
     * Возвращает список назначенных сотрудников по обращению.
     */
    function fetchApplicationAssignees(PDO $db, int $applicationId): array
    {
        $stmt = $db->prepare(
            'SELECT u.id, u.full_name, u.email, u.role, u.specialization '
            . 'FROM application_assignments aa '
            . 'INNER JOIN users u ON u.id = aa.assigned_to '
            . 'WHERE aa.application_id = ?'
        );
        $stmt->execute([$applicationId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('getLatestApplicationStatus')) {
    /**
     * Возвращает последний статус из истории или статус из основной записи.
     */
    function getLatestApplicationStatus(PDO $db, int $applicationId, string $fallbackStatus): string
    {
        $stmt = $db->prepare(
            'SELECT status FROM application_updates WHERE application_id = ? ORDER BY created_at DESC LIMIT 1'
        );
        $stmt->execute([$applicationId]);
        $status = $stmt->fetchColumn();

        return $status !== false ? $status : $fallbackStatus;
    }
}

if (!function_exists('fetchApplicationCountsByStatus')) {
    /**
     * Возвращает агрегированные показатели заявлений по статусам.
     */
    function fetchApplicationCountsByStatus(PDO $db): array
    {
        $stmt = $db->query('SELECT status, COUNT(*) AS total FROM applications GROUP BY status');
        $counts = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $counts[$row['status']] = (int)$row['total'];
        }

        return $counts;
    }
}

if (!function_exists('fetchUnassignedApplications')) {
    /**
     * Возвращает список обращений без назначенного исполнителя.
     */
    function fetchUnassignedApplications(PDO $db): array
    {
        $stmt = $db->query(
            'SELECT a.* FROM applications a LEFT JOIN application_assignments aa ON aa.application_id = a.id WHERE aa.application_id IS NULL ORDER BY a.submitted_at DESC'
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('fetchApplicationAssignments')) {
    /**
     * Возвращает карту application_id => данные назначения.
     */
    function fetchApplicationAssignments(PDO $db, array $applicationIds): array
    {
        if (empty($applicationIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($applicationIds), '?'));
        $stmt = $db->prepare(
            "SELECT aa.application_id, aa.assigned_to, aa.assigned_role, aa.priority, aa.due_date, aa.assigned_at, u.full_name FROM application_assignments aa LEFT JOIN users u ON u.id = aa.assigned_to WHERE aa.application_id IN ({$placeholders})"
        );
        $stmt->execute($applicationIds);

        $result = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $result[(int)$row['application_id']] = $row;
        }

        return $result;
    }
}

if (!function_exists('fetchSpecialists')) {
    /**
     * Возвращает список специалистов (роль specialist) с указанной специализацией.
     */
    function fetchSpecialists(PDO $db, ?string $specialization = null): array
    {
        if ($specialization) {
            $stmt = $db->prepare("SELECT id, full_name, email, specialization FROM users WHERE role = 'specialist' AND (specialization = ? OR specialization IS NULL) ORDER BY full_name");
            $stmt->execute([$specialization]);
        } else {
            $stmt = $db->query("SELECT id, full_name, email, specialization FROM users WHERE role = 'specialist' ORDER BY full_name");
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('upsertApplicationAssignment')) {
    /**
     * Создаёт или обновляет назначение обращения.
     */
    function upsertApplicationAssignment(PDO $db, int $applicationId, int $userId, string $role, string $priority = 'Средний', ?string $dueDate = null): void
    {
        $stmt = $db->prepare(
            'INSERT INTO application_assignments (application_id, assigned_to, assigned_role, priority, due_date, assigned_at) VALUES (?, ?, ?, ?, ?, NOW()) '
            . 'ON DUPLICATE KEY UPDATE assigned_to = VALUES(assigned_to), assigned_role = VALUES(assigned_role), '
            . 'priority = VALUES(priority), due_date = VALUES(due_date), assigned_at = NOW()'
        );
        $stmt->execute([$applicationId, $userId, $role, $priority, $dueDate]);
    }
}

if (!function_exists('updateAssignmentAttributes')) {
    /**
     * Обновляет дополнительные параметры назначения (приоритет, срок исполнения).
     */
    function updateAssignmentAttributes(PDO $db, int $applicationId, array $attributes): void
    {
        $allowed = ['priority', 'due_date'];
        $set = [];
        $params = [];

        foreach ($attributes as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $set[] = $key . ' = ?';
                $params[] = $value;
            }
        }

        if (empty($set)) {
            return;
        }

        $params[] = $applicationId;
        $stmt = $db->prepare('UPDATE application_assignments SET ' . implode(', ', $set) . ' WHERE application_id = ?');
        $stmt->execute($params);
    }
}

if (!function_exists('fetchApplicationsForSpecialist')) {
    /**
     * Загружает обращения, назначенные конкретному пользователю.
     */
    function fetchApplicationsForSpecialist(PDO $db, int $userId): array
    {
        $stmt = $db->prepare(
            'SELECT a.*, aa.assigned_at, aa.priority, aa.due_date FROM applications a '
            . 'INNER JOIN application_assignments aa ON aa.application_id = a.id WHERE aa.assigned_to = ? ORDER BY a.updated_at DESC'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('addApplicationNote')) {
    /**
     * Добавляет внутреннюю заметку по обращению.
     */
    function addApplicationNote(PDO $db, int $applicationId, int $authorId, string $note): void
    {
        $stmt = $db->prepare(
            'INSERT INTO application_notes (application_id, author_id, note) VALUES (?, ?, ?)'
        );
        $stmt->execute([$applicationId, $authorId, $note]);
    }
}

if (!function_exists('fetchApplicationNotes')) {
    /**
     * Возвращает список внутренних заметок по обращению.
     */
    function fetchApplicationNotes(PDO $db, int $applicationId): array
    {
        $stmt = $db->prepare(
            'SELECT n.*, u.full_name FROM application_notes n '
            . 'LEFT JOIN users u ON u.id = n.author_id WHERE n.application_id = ? ORDER BY n.created_at DESC'
        );
        $stmt->execute([$applicationId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('fetchApplicationNoteCounts')) {
    /**
     * Возвращает количество внутренних заметок для списка обращений.
     */
    function fetchApplicationNoteCounts(PDO $db, array $applicationIds): array
    {
        if (empty($applicationIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($applicationIds), '?'));
        $stmt = $db->prepare(
            "SELECT application_id, COUNT(*) AS total FROM application_notes WHERE application_id IN ({$placeholders}) GROUP BY application_id"
        );
        $stmt->execute($applicationIds);

        $result = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $result[(int)$row['application_id']] = (int)$row['total'];
        }

        return $result;
    }
}

if (!function_exists('fetchSpecialistWorkload')) {
    /**
     * Возвращает загрузку специалистов по назначенным обращениям.
     */
    function fetchSpecialistWorkload(PDO $db): array
    {
        $stmt = $db->query(
            "SELECT u.id, u.full_name, u.specialization, "
            . "COUNT(aa.application_id) AS total, "
            . "SUM(CASE WHEN a.status IN ('Решение принято','Готово к выдаче','Завершено') THEN 0 ELSE 1 END) AS active, "
            . "SUM(CASE WHEN aa.due_date IS NOT NULL AND aa.due_date < CURDATE() AND a.status NOT IN ('Решение принято','Готово к выдаче','Завершено') THEN 1 ELSE 0 END) AS overdue "
            . "FROM users u "
            . "LEFT JOIN application_assignments aa ON aa.assigned_to = u.id "
            . "LEFT JOIN applications a ON a.id = aa.application_id "
            . "WHERE u.role = 'specialist' "
            . "GROUP BY u.id, u.full_name, u.specialization "
            . "ORDER BY u.full_name"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

?>
