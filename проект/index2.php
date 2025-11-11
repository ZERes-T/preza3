<?php
session_start(); // ✅ Сессия ДОЛЖНА быть первой строкой
require_once 'db_connect.php';

$queues = [
    ['id' => 1, 'name' => 'Консультация/Подача документов по записи'],
    ['id' => 2, 'name' => 'Консультация/Подача документов без записи'],
    ['id' => 3, 'name' => 'Подписание документов первично'],
    ['id' => 4, 'name' => 'Донесение документов'],
];

// Если пользователь уже в сессии — перенаправляем на `queue_page.php`
if (!empty($_SESSION['user_id'])) {
    header("Location: queue_page.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Электронная очередь</title>
    <link rel="stylesheet" href="css/index.css?v=<?= time(); ?>">
</head>
<body>
    <div class="container">
        <div class="form-wrapper">
            <h1>Добро пожаловать!</h1>
            <p>Пожалуйста, введите ваше имя, номер телефона, почту и выберите пункт, чтобы занять очередь.</p>
            <form id="queue-form" action="api/join_queue.php" method="POST">
                <input type="text" id="name" name="name" placeholder=" Имя" required>
                <input type="tel" id="phone" name="phone" placeholder=" Номер телефона" maxlength="18">
                <input type="email" id="email" name="email" placeholder=" Электронная почта" required>
                
                <ul class="queue-list" id="queueList">
                    <?php foreach ($queues as $queue): ?>
                        <li class="queue-item" data-id="<?= $queue['id']; ?>">
                            <span class="checkmark"></span>
                            <?= $queue['name']; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <input type="hidden" name="queue_id" id="selectedQueue" required>
                <button type="submit" disabled id="submit-button">Занять очередь</button>
            </form>
        </div>
    </div>
</body>
    <script>
        const form = document.getElementById('queue-form');
        const nameInput = document.getElementById('name');
        const phoneInput = document.getElementById('phone');
        const emailInput = document.getElementById('email');
        const selectedQueueInput = document.getElementById('selectedQueue');
        const submitButton = document.getElementById('submit-button');
        const queueItems = document.querySelectorAll('.queue-item');

        function isValidEmail(value) {
            return /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value.trim());
        }

        function updateQueueAvailability() {
            const nameFilled = nameInput.value.trim() !== '';
            const phoneFilled = phoneInput.value.trim().length === 18;
            const emailValid = isValidEmail(emailInput.value);

            queueItems.forEach(item => {
                if (nameFilled && phoneFilled && emailValid) {
                    item.classList.remove('disabled');
                } else {
                    item.classList.add('disabled');
                }
            });
        }

        nameInput.addEventListener('input', () => {
            validateForm();
            updateQueueAvailability();
        });

        phoneInput.addEventListener('input', () => {
            validateForm();
            updateQueueAvailability();
        });

        emailInput.addEventListener('input', () => {
            validateForm();
            updateQueueAvailability();
        });

        queueItems.forEach(item => {
            item.addEventListener('click', function () {
                if (item.classList.contains('disabled')) return;

                queueItems.forEach(el => {
                    el.classList.remove('selected');
                    el.querySelector('.checkmark').textContent = '';
                });

                this.classList.add('selected');
                this.querySelector('.checkmark').textContent = '✅';
                selectedQueueInput.value = this.dataset.id;

                validateForm();
            });
        });
        
        function validateForm() {
            const nameFilled = nameInput.value.trim() !== '';
            const phoneFilled = phoneInput.value.trim().length === 18;
            const emailValid = isValidEmail(emailInput.value);
            const queueSelected = selectedQueueInput.value;

            if (nameFilled && phoneFilled && emailValid && queueSelected) {
                submitButton.disabled = false;
                submitButton.classList.add('enabled');
            } else {
                submitButton.disabled = true;
                submitButton.classList.remove('enabled');
            }
        }

        document.getElementById('queue-form').addEventListener('submit', function (event) {
            let phoneInput = document.getElementById('phone').value.trim();

            // Проверка, что введён номер полностью
            if (phoneInput.length < 18) {
                alert("📞 Введите полный номер телефона!");
                event.preventDefault();
            }

            if (!isValidEmail(emailInput.value)) {
                alert("📧 Укажите корректный email для уведомлений!");
                event.preventDefault();
            }
        });

        document.getElementById('phone').addEventListener('input', function (e) {
            let value = e.target.value.replace(/\D/g, ''); // Удаляем все символы, кроме цифр

            if (value.startsWith('8')) value = '7' + value.slice(1); // Если начинается с 8, заменяем на +7

            let formattedValue = '+7';
            if (value.length > 1) formattedValue += ' (' + value.substring(1, 4);
            if (value.length >= 4) formattedValue += ') ' + value.substring(4, 7);
            if (value.length >= 7) formattedValue += '-' + value.substring(7, 9);
            if (value.length >= 9) formattedValue += '-' + value.substring(9, 11);

            if (e.inputType === 'deleteContentBackward') {
                let cursorPos = e.target.selectionStart;
                e.target.value = formattedValue;
                e.target.setSelectionRange(cursorPos, cursorPos);
            } else {
                e.target.value = formattedValue;
            }

            // Если всё стёрли, оставляем только "+7"
            if (value.length === 1) {
                e.target.value = '+7';
            }
        });
        updateQueueAvailability();
        validateForm();
    </script>
</html>