<?php
session_start(); // ✅ Сессия ДОЛЖНА быть первой строкой
require_once '../../db_connect.php';

$queues = [
    ['id' => 1, 'name' => 'Консультация/Подача документов по записи'],
    ['id' => 2, 'name' => 'Консультация/Подача документов без записи'],
    ['id' => 3, 'name' => 'Подписание документов первично'],
    ['id' => 4, 'name' => 'Донесение документов'],
];

// Если пользователь уже в сессии — перенаправляем на `queue_page.php`
// if (!empty($_SESSION['user_id'])) {
//     header("Location: queue_page.php");
//     exit();
// }

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Электронная очередь</title>
    <link rel="stylesheet" href="../../css/index.css?v=<?= time(); ?>">
</head>
<body>
    <div class="container">
        <div class="form-wrapper">
            <h1>Добро пожаловать!</h1>
            <p>Пожалуйста, введите ваше имя, номер телефона и выберите пункт, чтобы занять очередь.</p>
            <form id="queue-form" action="../../api/kiosk/join_queue_kass.php" method="POST">
                <input type="text" id="name" name="name" placeholder=" Введите ваше имя" required>
                <input type="tel" id="phone" name="phone" placeholder=" +7 (___) ___-__-__" maxlength="18" required>
                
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
            <!-- 🔔 Окно предупреждения через 15 сек -->
            <div id="warning-popup" style="display:none; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%);
            background: white; padding: 20px; box-shadow: 0px 4px 6px rgba(0, 0, 0, 0.1); text-align: center;">
                <p>⏳ Вы ещё здесь?</p>
                <button onclick="resetIdleTimer()" style="background: #6b83ff; cursor: pointer;":>Да</button>
                <!-- 🕒 Текст обратного отсчёта -->
                <p id="countdown-text" style="font-size: 12px; text-align: center; color: gray;"></p>
            </div>
        </div>
    </div>

    <script>
        document.querySelectorAll('.queue-item').forEach(item => {
            item.addEventListener('click', () => {
                // выделение визуально
                document.querySelectorAll('.queue-item').forEach(el => el.classList.remove('selected'));
                item.classList.add('selected');

                // вставка в hidden поле
                let existing = document.getElementById("queue_id");
                if (!existing) {
                    const input = document.createElement("input");
                    input.type = "hidden";
                    input.name = "queue_id";
                    input.id = "queue_id";
                    input.value = item.dataset.id;
                    document.getElementById("queue-form").appendChild(input);
                } else {
                    existing.value = item.dataset.id;
                }
            });
        });

        const form = document.getElementById('queue-form');
        const nameInput = document.getElementById('name');
        const phoneInput = document.getElementById('phone');
        const selectedQueueInput = document.getElementById('selectedQueue');
        const submitButton = document.getElementById('submit-button');
        const queueItems = document.querySelectorAll('.queue-item');
        const warningPopup = document.getElementById('warning-popup');
        const countdownText = document.getElementById('countdown-text');

        function validateForm() {
            const nameFilled = nameInput.value.trim() !== '';
            const phoneFilled = phoneInput.value.trim().length === 18;
            const queueSelected = selectedQueueInput.value;

            if (nameFilled && phoneFilled && queueSelected) {
                submitButton.disabled = false;
                submitButton.classList.add('enabled');
            } else {
                submitButton.disabled = true;
                submitButton.classList.remove('enabled');
            }
        }

        function updateQueueAvailability() {
            const nameFilled = nameInput.value.trim() !== '';
            const phoneFilled = phoneInput.value.trim().length === 18;

            queueItems.forEach(item => {
                if (nameFilled && phoneFilled) {
                    item.classList.remove('disabled');
                } else {
                    item.classList.add('disabled');
                }
            });
        }

        queueItems.forEach(item => {
            item.addEventListener('click', function () {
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

        nameInput.addEventListener('input', () => {
            validateForm();
            updateQueueAvailability();
        });

        phoneInput.addEventListener('input', () => {
            validateForm();
            updateQueueAvailability();
        });

        document.getElementById('queue-form').addEventListener('submit', function (event) {
            let phoneInput = document.getElementById('phone').value.trim();

            // Проверка, что введён номер полностью
            if (phoneInput.length < 18) {
                alert("📞 Введите полный номер телефона!");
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
    <!-- <script>
        let idleTimer;
        let countdownTimer;
        let countdown = 5;
        let formFilled = false;

        function resetIdleTimer() {
            clearTimeout(idleTimer);
            clearTimeout(countdownTimer);
            warningPopup.style.display = 'none';

            formFilled = !!(nameInput.value.trim() || phoneInput.value.trim() || selectedQueueInput.value);

            if (formFilled) {
                // ⏱ Через 15 секунд — показать предупреждение
                idleTimer = setTimeout(() => {
                    warningPopup.style.display = 'block';
                    countdown = 5;
                    updateCountdownText();
                    startCountdown();

                    // 🧼 Через 5 секунд — очищаем форму, если не нажали
                    idleTimer = setTimeout(() => {
                        clearForm();
                    }, 5000);
                }, 15000);
            }
        }

        function updateCountdownText() {
            countdownText.textContent = `Очищение через ${countdown} сек...`;
        }

        function startCountdown() {
            countdownTimer = setInterval(() => {
                countdown--;
                updateCountdownText();
                if (countdown <= 0) {
                    clearInterval(countdownTimer);
                }
            }, 1000);
        }

        function clearForm() {
            nameInput.value = '';
            phoneInput.value = '';
            selectedQueueInput.value = '';
            queueItems.forEach(item => {
                item.classList.remove('selected');
                item.querySelector('.checkmark').textContent = '';
            });
            submitButton.disabled = true;
            submitButton.classList.remove('enabled');
            warningPopup.style.display = 'none';
            formFilled = false;
        }

        document.getElementById('queue-form').addEventListener('input', resetIdleTimer);
        document.addEventListener('click', resetIdleTimer);

        // 🟢 Кнопка "Да" — сбрасывает таймер
        document.querySelector('#warning-popup button')?.addEventListener('click', () => {
            resetIdleTimer();
        });

        // 🔁 Старт
        resetIdleTimer();
    </script> -->
    <script>
    "use strict";

    var idleTimer = null;
    var countdownTimer = null;
    var countdown = 5;
    var formFilled = false;

    function resetIdleTimer() {
        if (idleTimer) clearTimeout(idleTimer);
        if (countdownTimer) clearInterval(countdownTimer);

        var name = document.getElementById('name');
        var phone = document.getElementById('phone');
        var queue = document.getElementById('selectedQueue');
        var popup = document.getElementById('warning-popup');

        popup.style.display = 'none';

        if (name && phone && queue) {
            if (name.value.trim() !== '' || phone.value.trim() !== '' || queue.value !== '') {
                formFilled = true;

                idleTimer = setTimeout(function () {
                    popup.style.display = 'block';
                    countdown = 5;
                    updateCountdownText();
                    startCountdown();

                    idleTimer = setTimeout(function () {
                        clearForm();
                    }, 5000);
                }, 15000);
            } else {
                formFilled = false;
            }
        }
    }

    function updateCountdownText() {
        var text = document.getElementById('countdown-text');
        if (text) {
            text.innerHTML = "Очищение через " + countdown + " сек...";
        }
    }

    function startCountdown() {
        countdownTimer = setInterval(function () {
            countdown = countdown - 1;
            updateCountdownText();
            if (countdown <= 0) {
                clearInterval(countdownTimer);
            }
        }, 1000);
    }

    function clearForm() {
        var name = document.getElementById('name');
        var phone = document.getElementById('phone');
        var queue = document.getElementById('selectedQueue');
        var popup = document.getElementById('warning-popup');
        var submit = document.getElementById('submit-button');
        var items = document.getElementsByClassName('queue-item');

        if (name) name.value = '';
        if (phone) phone.value = '';
        if (queue) queue.value = '';
        if (popup) popup.style.display = 'none';
        if (submit) {
            submit.disabled = true;
            submit.className = submit.className.replace('enabled', '');
        }

        for (var i = 0; i < items.length; i++) {
            items[i].className = items[i].className.replace('selected', '');
            var check = items[i].getElementsByClassName('checkmark')[0];
            if (check) check.innerHTML = '';
        }

        formFilled = false;
    }

    // обработчики
    window.onload = function () {
        var form = document.getElementById('queue-form');
        var popupBtn = document.querySelector('#warning-popup button');

        if (form) {
            form.addEventListener('input', resetIdleTimer);
        }

        document.addEventListener('click', function () {
            resetIdleTimer();
        });

        if (popupBtn) {
            popupBtn.addEventListener('click', function () {
                resetIdleTimer();
            });
        }

        resetIdleTimer();
    };
    </script>

</body>
</html>
