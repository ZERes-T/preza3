"use strict";

// === Выбор очереди ===
document.querySelectorAll('.queue-item').forEach(item => {
    item.addEventListener('click', () => {
        document.querySelectorAll('.queue-item').forEach(el => el.classList.remove('selected'));
        item.classList.add('selected');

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
const emailInput = document.getElementById('email');
const submitButton = document.getElementById('submit-button');
const queueItems = document.querySelectorAll('.queue-item');
const warningPopup = document.getElementById('warning-popup');
const countdownText = document.getElementById('countdown-text');

function isValidEmail(value) {
    return /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value.trim());
}

function validateForm() {
    const nameFilled = nameInput.value.trim() !== '';
    const phoneFilled = phoneInput.value.trim().length === 18;
    const emailValid = emailInput.value.trim() !== '' && isValidEmail(emailInput.value);
    const queueSelected = selectedQueueInput.value;

    if (nameFilled && phoneFilled && emailValid && queueSelected) {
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
    const emailValid = emailInput.value.trim() !== '' && isValidEmail(emailInput.value);
    const container = document.getElementById('queue-container');

    if (nameFilled && phoneFilled && emailValid) {
        container.classList.add('visible');
        queueItems.forEach(item => item.classList.remove('disabled'));
    } else {
        container.classList.remove('visible');
        queueItems.forEach(item => {
            item.classList.add('disabled');
            item.classList.remove('selected');
            const checkmark = item.querySelector('.checkmark');
            if (checkmark) checkmark.textContent = '';
        });
        selectedQueueInput.value = '';
        submitButton.disabled = true;
        submitButton.classList.remove('enabled');
    }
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

emailInput.addEventListener('input', () => {
    validateForm();
    updateQueueAvailability();
});

document.getElementById('queue-form').addEventListener('submit', function (event) {
    let phoneInput = document.getElementById('phone').value.trim();
    if (phoneInput.length < 18) {
        alert("📞 Введите полный номер телефона!");
        event.preventDefault();
    }

    if (!isValidEmail(emailInput.value)) {
        alert("📧 Укажите корректный email для уведомлений.");
        event.preventDefault();
    }
});

document.getElementById('phone').addEventListener('input', function (e) {
    let value = e.target.value.replace(/\D/g, '');
    if (value.startsWith('8')) value = '7' + value.slice(1);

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

    if (value.length === 1) {
        e.target.value = '+7';
    }
});

updateQueueAvailability();
validateForm();

// === Таймер простоя ===
var idleTimer = null;
var countdownTimer = null;
var countdown = 10;
var formFilled = false;

function resetIdleTimer() {
    if (idleTimer) clearTimeout(idleTimer);
    if (countdownTimer) clearInterval(countdownTimer);

    var name = document.getElementById('name');
    var phone = document.getElementById('phone');
    var email = document.getElementById('email');
    var queue = document.getElementById('selectedQueue');
    var popup = document.getElementById('warning-popup');

    popup.style.display = 'none';

    if (name && phone && email && queue) {
        if (name.value.trim() !== '' || phone.value.trim() !== '' || email.value.trim() !== '' || queue.value !== '') {
            formFilled = true;

            idleTimer = setTimeout(function () {
                popup.style.display = 'block';
                countdown = 10;
                updateCountdownText();
                startCountdown();

                idleTimer = setTimeout(function () {
                    clearForm();
                }, 10000);
            }, 20000);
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
        countdown--;
        updateCountdownText();
        if (countdown <= 0) {
            clearInterval(countdownTimer);
        }
    }, 2000);
}

function clearForm() {
    var name = document.getElementById('name');
    var phone = document.getElementById('phone');
    var email = document.getElementById('email');
    var queue = document.getElementById('selectedQueue');
    var popup = document.getElementById('warning-popup');
    var submit = document.getElementById('submit-button');
    var items = document.getElementsByClassName('queue-item');
    var container = document.getElementById('queue-container'); // ✅

    if (name) name.value = '';
    if (phone) phone.value = '';
    if (email) email.value = '';
    if (queue) queue.value = '';
    if (popup) popup.style.display = 'none';
    if (submit) {
        submit.disabled = true;
        submit.classList.remove('enabled');
    }

    for (var i = 0; i < items.length; i++) {
        items[i].classList.remove('selected');
        items[i].classList.add('disabled');
        var check = items[i].getElementsByClassName('checkmark')[0];
        if (check) check.innerHTML = '';
    }

    if (container) {
        container.classList.remove('visible'); // ✅ Скрываем панель очередей
    }

    formFilled = false;
}

// запуск после загрузки
window.onload = function () {
    var form = document.getElementById('queue-form');
    var popupBtn = document.querySelector('#warning-popup button');

    if (form) {
        form.addEventListener('input', resetIdleTimer);
    }

    document.addEventListener('click', resetIdleTimer);

    if (popupBtn) {
        popupBtn.addEventListener('click', resetIdleTimer);
    }

    resetIdleTimer();
};

// После загрузки страницы — обновим доступность очередей
window.addEventListener('DOMContentLoaded', () => {
    updateQueueAvailability();
    validateForm();

    // 👇 Если поля были заполнены браузером автоматически
    setTimeout(() => {
        updateQueueAvailability();
        validateForm();
    }, 100); // Немного задержки — нужно для срабатывания автозаполнения
});
