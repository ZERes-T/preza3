<?php
if (!function_exists('getNotificationConfig')) {
    function getNotificationConfig(): array
    {
        static $config;
        if ($config !== null) {
            return $config;
        }

        $defaults = [
            'from_email' => 'no-reply@example.com',
            'from_name' => 'Портал обращений граждан',
            'transport' => 'mail',
            'log_path' => __DIR__ . '/../storage/mail.log',
            'reply_to' => null,
            'admin_email' => null,
        ];

        $configPath = __DIR__ . '/../config/notifications.php';
        if (file_exists($configPath)) {
            $loaded = require $configPath;
            if (is_array($loaded)) {
                $config = array_merge($defaults, $loaded);
            }
        }

        if ($config === null) {
            $config = $defaults;
        }

        return $config;
    }
}

if (!function_exists('sendPortalMail')) {
    function sendPortalMail(string $to, string $subject, string $htmlBody, ?string $textBody = null): bool
    {
        if (trim($to) === '') {
            return false;
        }

        $config = getNotificationConfig();
        $headers = [];
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-Type: text/html; charset=UTF-8';

        $fromEmail = $config['from_email'] ?? 'no-reply@example.com';
        $fromName = trim($config['from_name'] ?? '');
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

        if ($fromName !== '') {
            $encodedName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
            $headers[] = 'From: ' . $encodedName . " <{$fromEmail}>";
        } else {
            $headers[] = 'From: ' . $fromEmail;
        }

        if (!empty($config['reply_to'])) {
            $headers[] = 'Reply-To: ' . $config['reply_to'];
        }

        if ($textBody !== null && $textBody !== '') {
            $boundary = md5((string)microtime(true));
            $headers[1] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';

            $body = "--{$boundary}\r\n";
            $body .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n";
            $body .= $textBody . "\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
            $body .= $htmlBody . "\r\n";
            $body .= "--{$boundary}--";
        } else {
            $body = $htmlBody;
        }

        $transport = strtolower((string)($config['transport'] ?? 'mail'));

        if ($transport === 'log') {
            $logPath = $config['log_path'] ?? (__DIR__ . '/../storage/mail.log');
            return logPortalMail($logPath, $to, $subject, $headers, $body);
        }

        return mail($to, $encodedSubject, $body, implode("\r\n", $headers));
    }
}

if (!function_exists('logPortalMail')) {
    function logPortalMail(string $path, string $recipient, string $subject, array $headers, string $body): bool
    {
        $directory = dirname($path);
        if (!is_dir($directory)) {
            if (!@mkdir($directory, 0775, true) && !is_dir($directory)) {
                return false;
            }
        }

        $entry = [
            str_repeat('=', 70),
            'Дата: ' . date('Y-m-d H:i:s'),
            'Получатель: ' . $recipient,
            'Тема: ' . $subject,
            'Заголовки:',
            implode(PHP_EOL, $headers),
            'Содержимое:',
            $body,
            '',
        ];

        return file_put_contents($path, implode(PHP_EOL, $entry), FILE_APPEND) !== false;
    }
}

if (!function_exists('sendSubmissionNotification')) {
    function sendSubmissionNotification(array $application): bool
    {
        $sent = false;

        if (empty($application['applicant_email'])) {
            return false;
        }

        $subject = 'Ваше обращение принято';
        $portalUrl = null;
        if (!empty($application['access_token'])) {
            $portalUrl = getApplicationPortalUrl($application['tracking_code'], $application['access_token']);
        }

        $html = '<p>Здравствуйте, ' . htmlspecialchars($application['applicant_name']) . '!</p>';
        $html .= '<p>Ваше обращение зарегистрировано в портале обращений граждан.</p>';
        $html .= '<p><strong>Код отслеживания:</strong> ' . htmlspecialchars($application['tracking_code']) . '</p>';
        if (!empty($application['service_category'])) {
            $html .= '<p>Категория услуги: ' . htmlspecialchars($application['service_category']) . '</p>';
        }
        $html .= '<p>Вы можете отслеживать статус по ссылке: <a href="' . htmlspecialchars(getPortalTrackingUrl()) . '">портал отслеживания</a>.</p>';
        if ($portalUrl) {
            $html .= '<p>Для отправки документов и переписки со специалистами используйте защищённую страницу обращения: <a href="' . htmlspecialchars($portalUrl) . '">открыть портал</a>.</p>';
        }
        $html .= '<p>С уважением, служба поддержки портала.</p>';

        $text = 'Здравствуйте, ' . $application['applicant_name'] . "!\n";
        $text .= "Ваше обращение зарегистрировано.\n";
        $text .= 'Код отслеживания: ' . $application['tracking_code'] . "\n";
        if (!empty($application['service_category'])) {
            $text .= 'Категория услуги: ' . $application['service_category'] . "\n";
        }
        $text .= 'Следить за статусом: ' . getPortalTrackingUrl() . "\n";
        if ($portalUrl) {
            $text .= 'Портал обращения: ' . $portalUrl . "\n";
        }

        $sent = sendPortalMail($application['applicant_email'], $subject, $html, $text);

        $config = getNotificationConfig();
        if (!empty($config['admin_email'])) {
            $adminHtml = '<p>Новое обращение поступило в систему.</p>';
            $adminHtml .= '<p>Код: <strong>' . htmlspecialchars($application['tracking_code']) . '</strong></p>';
            $adminHtml .= '<p>Заявитель: ' . htmlspecialchars($application['applicant_name']) . '</p>';
            sendPortalMail($config['admin_email'], 'Новое обращение: ' . $application['tracking_code'], $adminHtml);
        }

        return $sent;
    }
}

if (!function_exists('sendStatusUpdateNotification')) {
    function sendStatusUpdateNotification(PDO $db, int $applicationId, string $status, string $comment = ''): bool
    {
        $stmt = $db->prepare('SELECT applicant_name, applicant_email, tracking_code, access_token FROM applications WHERE id = ?');
        $stmt->execute([$applicationId]);
        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application || empty($application['applicant_email'])) {
            return false;
        }

        $subject = 'Обновление по обращению ' . $application['tracking_code'];
        $html = '<p>Здравствуйте, ' . htmlspecialchars($application['applicant_name']) . '.</p>';
        $html .= '<p>Статус вашего обращения обновлён: <strong>' . htmlspecialchars($status) . '</strong>.</p>';
        if ($comment !== '') {
            $html .= '<p>Комментарий специалиста:</p><p>' . nl2br(htmlspecialchars($comment)) . '</p>';
        }
        $trackingUrl = getPortalTrackingUrl();
        $portalUrl = !empty($application['access_token'])
            ? getApplicationPortalUrl($application['tracking_code'], $application['access_token'])
            : null;
        $html .= '<p>Следить за статусом можно на странице отслеживания: <a href="' . htmlspecialchars($trackingUrl) . '">' . htmlspecialchars($trackingUrl) . '</a>.</p>';
        if ($portalUrl) {
            $html .= '<p>Для переписки и обмена документами используйте портал обращения: <a href="' . htmlspecialchars($portalUrl) . '">' . htmlspecialchars($portalUrl) . '</a>.</p>';
        }
        $html .= '<p>Спасибо за обращение.</p>';

        $text = 'Здравствуйте, ' . $application['applicant_name'] . ".\n";
        $text .= 'Статус вашего обращения обновлён: ' . $status . ".\n";
        if ($comment !== '') {
            $text .= "Комментарий специалиста:\n" . $comment . "\n";
        }
        $text .= 'Страница отслеживания: ' . $trackingUrl . "\n";
        if ($portalUrl) {
            $text .= 'Портал обращения: ' . $portalUrl . "\n";
        }

        return sendPortalMail($application['applicant_email'], $subject, $html, $text);
    }
}

if (!function_exists('getPortalBaseUrl')) {
    function getPortalBaseUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $script = $_SERVER['SCRIPT_NAME'] ?? '/';

        $segments = explode('/', trim($script, '/'));
        if (!empty($segments)) {
            $lastSegment = end($segments);
            if (strpos($lastSegment, '.') !== false) {
                array_pop($segments);
            }
        }

        while (!empty($segments) && in_array(end($segments), ['api', 'worker', 'kiosk'], true)) {
            array_pop($segments);
        }

        $basePath = '/' . implode('/', $segments);
        $basePath = rtrim($basePath, '/');

        return $scheme . $host . ($basePath !== '' ? $basePath : '');
    }
}

if (!function_exists('getPortalTrackingUrl')) {
    function getPortalTrackingUrl(): string
    {
        return getPortalBaseUrl() . '/track_application.php';
    }
}

if (!function_exists('getApplicationPortalUrl')) {
    function getApplicationPortalUrl(string $trackingCode, string $token): string
    {
        return getPortalBaseUrl() . '/application_portal.php?code=' . rawurlencode($trackingCode) . '&token=' . rawurlencode($token);
    }
}

if (!function_exists('getQueueStatusUrl')) {
    function getQueueStatusUrl(): string
    {
        return getPortalBaseUrl() . '/queue_status.php';
    }
}

if (!function_exists('sendQueueTicketNotification')) {
    function sendQueueTicketNotification(array $ticket, array $queueMeta, string $email, string $name): bool
    {
        $email = trim($email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $displayName = trim($name) !== '' ? $name : 'уважаемый посетитель';
        $queueName = $queueMeta['name'] ?? 'Направление обслуживания';
        $queueDescription = $queueMeta['description'] ?? null;
        $ticketCode = $ticket['full_code'] ?? '';
        $statusUrl = getQueueStatusUrl();

        $html = '<p>Здравствуйте, ' . htmlspecialchars($displayName) . '.</p>';
        $html .= '<p>Вы записались на направление <strong>' . htmlspecialchars($queueName) . '</strong>.</p>';
        if ($ticketCode !== '') {
            $html .= '<p>Ваш номер в очереди: <strong>' . htmlspecialchars($ticketCode) . '</strong>.</p>';
        }
        if ($queueDescription) {
            $html .= '<p>' . htmlspecialchars($queueDescription) . '</p>';
        }
        $html .= '<p>Следите за электронным табло: <a href="' . htmlspecialchars($statusUrl) . '">' . htmlspecialchars($statusUrl) . '</a>.</p>';
        $html .= '<p>Мы направим отдельное письмо, как только очередь подойдёт.</p>';

        $text = 'Здравствуйте, ' . $displayName . ".\n";
        $text .= 'Вы записались на направление ' . $queueName . ".\n";
        if ($ticketCode !== '') {
            $text .= 'Ваш номер: ' . $ticketCode . ".\n";
        }
        if ($queueDescription) {
            $text .= $queueDescription . "\n";
        }
        $text .= 'Табло очереди: ' . $statusUrl . "\n";
        $text .= "Мы сообщим дополнительно о приглашении к окну.\n";

        $subject = 'Ваш электронный талон' . ($ticketCode !== '' ? ' ' . $ticketCode : '');

        return sendPortalMail($email, $subject, $html, $text);
    }
}

if (!function_exists('sendQueueStatusNotification')) {
    function sendQueueStatusNotification(array $contact, string $event, array $context = []): bool
    {
        $email = trim((string)($contact['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $name = trim((string)($contact['user_name'] ?? ''));
        $displayName = $name !== '' ? $name : 'уважаемый посетитель';
        $queueName = $contact['queue_name'] ?? 'направление обслуживания';
        $ticketCode = $contact['full_code'] ?? '';
        $statusUrl = getQueueStatusUrl();

        $html = '<p>Здравствуйте, ' . htmlspecialchars($displayName) . '.</p>';
        $text = 'Здравствуйте, ' . $displayName . ".\n";

        $subject = 'Обновление по талону' . ($ticketCode !== '' ? ' ' . $ticketCode : '');

        switch ($event) {
            case 'called':
                $subject = 'Вас приглашают к окну — талон' . ($ticketCode !== '' ? ' ' . $ticketCode : '');
                $html .= '<p>Ваш талон ' . htmlspecialchars($ticketCode) . ' приглашён к обслуживанию по направлению ' . htmlspecialchars($queueName) . '.</p>';
                $text .= 'Ваш талон ' . $ticketCode . ' приглашён к обслуживанию по направлению ' . $queueName . ".\n";

                $office = trim((string)($context['office'] ?? ''));
                $desk = trim((string)($context['desk'] ?? ''));
                if ($office !== '' || $desk !== '') {
                    $html .= '<ul style="padding-left:20px; margin-top:8px;">';
                    if ($office !== '') {
                        $html .= '<li><strong>Кабинет:</strong> ' . htmlspecialchars($office) . '</li>';
                        $text .= 'Кабинет: ' . $office . ".\n";
                    }
                    if ($desk !== '') {
                        $html .= '<li><strong>Окно обслуживания:</strong> ' . htmlspecialchars($desk) . '</li>';
                        $text .= 'Окно обслуживания: ' . $desk . ".\n";
                    }
                    $html .= '</ul>';
                }
                $html .= '<p>Просим подойти к зоне обслуживания в ближайшее время.</p>';
                $text .= "Просим подойти к зоне обслуживания в ближайшее время.\n";
                break;

            case 'returned':
                $subject = 'Ваш талон' . ($ticketCode !== '' ? ' ' . $ticketCode : '') . ' возвращён в очередь';
                $html .= '<p>Ваш талон ' . htmlspecialchars($ticketCode) . ' снова ожидает в очереди по направлению ' . htmlspecialchars($queueName) . '.</p>';
                $text .= 'Ваш талон ' . $ticketCode . ' снова ожидает в очереди по направлению ' . $queueName . ".\n";
                if (!empty($context['return_after'])) {
                    $html .= '<p>После приглашения текущих посетителей вы вернётесь к обслуживанию.</p>';
                    $text .= "После приглашения текущих посетителей вы вернётесь к обслуживанию.\n";
                }
                break;

            case 'moved':
                $subject = 'Ваш талон' . ($ticketCode !== '' ? ' ' . $ticketCode : '') . ' перенесён на другое направление';
                $fromQueue = $context['from_queue'] ?? null;
                $html .= '<p>Мы перенесли ваш талон на направление <strong>' . htmlspecialchars($queueName) . '</strong>.</p>';
                $text .= 'Мы перенесли ваш талон на направление ' . $queueName . ".\n";
                if ($fromQueue) {
                    $html .= '<p>Предыдущее направление: ' . htmlspecialchars($fromQueue) . '.</p>';
                    $text .= 'Предыдущее направление: ' . $fromQueue . ".\n";
                }
                $html .= '<p>Номер талона: <strong>' . htmlspecialchars($ticketCode) . '</strong>.</p>';
                $text .= 'Номер талона: ' . $ticketCode . ".\n";
                break;

            case 'served':
                $subject = 'Обслуживание по талону' . ($ticketCode !== '' ? ' ' . $ticketCode : '') . ' завершено';
                $html .= '<p>Обслуживание по вашему талону завершено. Спасибо, что воспользовались нашим центром.</p>';
                $text .= "Обслуживание по вашему талону завершено. Спасибо, что воспользовались нашим центром.\n";
                break;

            default:
                $html .= '<p>Статус вашего талона обновлён.</p>';
                $text .= "Статус вашего талона обновлён.\n";
                break;
        }

        $html .= '<p>Табло очереди: <a href="' . htmlspecialchars($statusUrl) . '">' . htmlspecialchars($statusUrl) . '</a>.</p>';
        $text .= 'Табло очереди: ' . $statusUrl . "\n";

        return sendPortalMail($email, $subject, $html, $text);
    }
}

if (!function_exists('notifySpecialistAssignment')) {
    function notifySpecialistAssignment(PDO $db, int $applicationId, int $userId): void
    {
        $stmt = $db->prepare('SELECT a.tracking_code, a.service_category, a.applicant_name FROM applications a WHERE a.id = ?');
        $stmt->execute([$applicationId]);
        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        $userStmt = $db->prepare('SELECT full_name, email FROM users WHERE id = ?');
        $userStmt->execute([$userId]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if (!$application || !$user || empty($user['email'])) {
            return;
        }

        $subject = 'Новое назначение: ' . $application['tracking_code'];
        $html = '<p>Здравствуйте, ' . htmlspecialchars($user['full_name']) . '.</p>';
        $html .= '<p>Вам назначено обращение ' . htmlspecialchars($application['tracking_code']) . '.</p>';
        if (!empty($application['service_category'])) {
            $html .= '<p>Категория услуги: ' . htmlspecialchars($application['service_category']) . '</p>';
        }
        $html .= '<p>Заявитель: ' . htmlspecialchars($application['applicant_name']) . '</p>';
        $html .= '<p>Перейдите в рабочую область специалиста, чтобы увидеть детали.</p>';

        sendPortalMail($user['email'], $subject, $html);
    }
}

if (!function_exists('notifyStaffAboutCitizenMessage')) {
    function notifyStaffAboutCitizenMessage(PDO $db, int $applicationId, array $message): void
    {
        $applicationStmt = $db->prepare('SELECT tracking_code, service_category, applicant_name, access_token FROM applications WHERE id = ?');
        $applicationStmt->execute([$applicationId]);
        $application = $applicationStmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            return;
        }

        $recipients = fetchApplicationAssignees($db, $applicationId);
        $recipients = array_filter($recipients, static function ($row) {
            return !empty($row['email']);
        });

        if (empty($recipients)) {
            $config = getNotificationConfig();
            if (empty($config['admin_email'])) {
                return;
            }
            $recipients = [[
                'full_name' => 'Администратор портала',
                'email' => $config['admin_email'],
            ]];
        }

        $authorName = trim((string)($message['author_name'] ?? $application['applicant_name'] ?? 'Заявитель'));
        $messageText = trim((string)($message['message'] ?? ''));
        $excerpt = $messageText !== '' ? mb_substr($messageText, 0, 280) : 'Новое сообщение без текста.';
        $attachmentCount = isset($message['attachments']) ? count($message['attachments']) : 0;
        $portalUrl = !empty($application['access_token'])
            ? getApplicationPortalUrl($application['tracking_code'], $application['access_token'])
            : getPortalTrackingUrl();

        foreach ($recipients as $recipient) {
            $email = trim((string)($recipient['email'] ?? ''));
            if ($email === '') {
                continue;
            }

            $subject = 'Новое сообщение от гражданина — ' . $application['tracking_code'];
            $html = '<p>Здравствуйте, ' . htmlspecialchars($recipient['full_name'] ?? 'коллега') . '.</p>';
            $html .= '<p>По обращению <strong>' . htmlspecialchars($application['tracking_code']) . '</strong> появилось новое сообщение от ' . htmlspecialchars($authorName) . '.</p>';
            if (!empty($application['service_category'])) {
                $html .= '<p>Категория услуги: ' . htmlspecialchars($application['service_category']) . '.</p>';
            }
            $html .= '<blockquote style="margin:16px 0; padding:12px 16px; background:#f5f5f5; border-radius:8px;">' . nl2br(htmlspecialchars($excerpt)) . '</blockquote>';
            if ($attachmentCount > 0) {
                $html .= '<p>Прикреплено файлов: ' . (int)$attachmentCount . '.</p>';
            }
            $html .= '<p>Перейдите в рабочую панель, чтобы ответить: <a href="' . htmlspecialchars($portalUrl) . '">' . htmlspecialchars($portalUrl) . '</a>.</p>';

            $text = 'Здравствуйте, ' . ($recipient['full_name'] ?? 'коллега') . ".\n";
            $text .= 'По обращению ' . $application['tracking_code'] . ' получено сообщение от ' . $authorName . ".\n";
            if ($messageText !== '') {
                $text .= 'Текст: ' . $excerpt . "\n";
            }
            if ($attachmentCount > 0) {
                $text .= 'Файлов: ' . $attachmentCount . "\n";
            }
            $text .= 'Портал: ' . $portalUrl . "\n";

            sendPortalMail($email, $subject, $html, $text);
        }
    }
}

if (!function_exists('notifyCitizenAboutStaffMessage')) {
    function notifyCitizenAboutStaffMessage(PDO $db, int $applicationId, array $message): void
    {
        $applicationStmt = $db->prepare('SELECT applicant_name, applicant_email, tracking_code, access_token FROM applications WHERE id = ?');
        $applicationStmt->execute([$applicationId]);
        $application = $applicationStmt->fetch(PDO::FETCH_ASSOC);

        if (!$application || empty($application['applicant_email'])) {
            return;
        }

        $portalUrl = !empty($application['access_token'])
            ? getApplicationPortalUrl($application['tracking_code'], $application['access_token'])
            : getPortalTrackingUrl();

        $authorName = trim((string)($message['full_name'] ?? $message['author_name'] ?? 'Сотрудник центра'));
        $messageText = trim((string)($message['message'] ?? ''));
        $excerpt = $messageText !== '' ? mb_substr($messageText, 0, 280) : 'Специалист направил вам ответ.';
        $attachmentCount = isset($message['attachments']) ? count($message['attachments']) : 0;

        $subject = 'Ответ по обращению ' . $application['tracking_code'];
        $html = '<p>Здравствуйте, ' . htmlspecialchars($application['applicant_name']) . '.</p>';
        $html .= '<p>Сотрудник <strong>' . htmlspecialchars($authorName) . '</strong> оставил сообщение в рамках обращения ' . htmlspecialchars($application['tracking_code']) . '.</p>';
        $html .= '<blockquote style="margin:16px 0; padding:12px 16px; background:#f5f5f5; border-radius:8px;">' . nl2br(htmlspecialchars($excerpt)) . '</blockquote>';
        if ($attachmentCount > 0) {
            $html .= '<p>К сообщению прикреплено файлов: ' . (int)$attachmentCount . '.</p>';
        }
        $html .= '<p>Перейдите на портал обращения, чтобы прочитать полный ответ и при необходимости отправить документы: <a href="' . htmlspecialchars($portalUrl) . '">' . htmlspecialchars($portalUrl) . '</a>.</p>';

        $text = 'Здравствуйте, ' . $application['applicant_name'] . ".\n";
        $text .= 'Сотрудник ' . $authorName . ' оставил сообщение по обращению ' . $application['tracking_code'] . ".\n";
        if ($messageText !== '') {
            $text .= 'Сообщение: ' . $excerpt . "\n";
        }
        if ($attachmentCount > 0) {
            $text .= 'Прикреплено файлов: ' . $attachmentCount . "\n";
        }
        $text .= 'Портал обращения: ' . $portalUrl . "\n";

        sendPortalMail($application['applicant_email'], $subject, $html, $text);
    }
}
