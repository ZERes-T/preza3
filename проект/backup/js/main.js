// Показываем модальное окно подтверждения
function showConfirmModal(queueId, positionNumber) {
    const modal = document.getElementById('confirm-modal');
    modal.classList.add('show'); // Добавляем класс для показа модального окна

    const confirmYes = document.getElementById('confirm-yes');
    const confirmNo = document.getElementById('confirm-no');

    // Обрабатываем нажатие "Да"
    confirmYes.onclick = () => {
        modal.classList.remove('show');
        leaveQueue(queueId, positionNumber); // Удаляем пользователя
        window.location.href = 'index.php'; // Перенаправляем на главную страницу
    };

    // Обрабатываем нажатие "Нет"
    confirmNo.onclick = () => {
        modal.classList.remove('show'); // Закрываем модальное окно
    };
}

//функция для скрытия и показа текста куда пройти когда пригласили
function updateClientStatus(isInvited) {
  const waitingText = document.getElementById("waiting-text");
  const invitedText = document.getElementById("invited-text");

  if (isInvited) {
      waitingText.classList.add("hidden");  // Скрываем "вас скоро вызовут"
      invitedText.classList.remove("hidden");  // Показываем "вас пригласили"
  } else {
      waitingText.classList.remove("hidden");
      invitedText.classList.add("hidden");
  }
}

// Удаляем пользователя из очереди
function leaveQueue() {
    fetch("api/leave_queue.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ user_id: USER_ID })
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === "success") {
            window.location.href = "index.php";
        } else {
            alert("❌ Ошибка: " + data.message);
        }
    })
    .catch(err => {
        alert("❌ Ошибка соединения.");
        console.error(err);
    });
}

function pluralPeople(n) {
    n = Math.abs(n);
    if (n % 10 === 1 && n % 100 !== 11) return 'человек';
    if (n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 10 || n % 100 >= 20)) return 'человека';
    return 'человек';
}

// Обновим правильное склонение сразу
document.addEventListener('DOMContentLoaded', () => {
    const countSpan = document.getElementById("people-count");
    if (countSpan) {
        const count = parseInt(countSpan.textContent);
        countSpan.nextSibling.textContent = " " + pluralPeople(count);
    }
});

// Показываем всплывающее окно для выбора уведомлений
function showNotificationPopup() {
    const popup = document.getElementById('notificationPopup');
    popup.style.bottom = '20px'; // Плавно показываем окно
}

// Закрытие всплывающего окна
function hideNotificationPopup() {
    const popup = document.getElementById('notificationPopup');
    popup.style.bottom = '-100px'; // Прячем окно
}

// Обработка выбора способа уведомлений
function enableNotification(type) {
    alert(`Уведомления через ${type} включены!`);
    hideNotificationPopup();
}

// Добавляем обработчик для кнопки "Включить уведомления"
document.querySelector('.notify').addEventListener('click', showNotificationPopup);

// Функция включения уведомлений в браузере
function enableNotification(type) {
    if (type === 'browser') {
        if (!('Notification' in window)) {
            alert('❌ Ваш браузер не поддерживает уведомления.');
            return;
        }

        Notification.requestPermission().then(function(permission) {
            if (permission === "granted") {
                alert("✅ Уведомления включены!");
                localStorage.setItem("notifications_enabled", "true");
            } else {
                alert("❌ Уведомления не разрешены.");
            }
        });
    }
}

function sendBrowserNotification(title, message) {
    if (Notification.permission === "granted" && localStorage.getItem("notifications_enabled") === "true") {
        new Notification(title, {
            body: message,
            icon: "icons/bell.png" // 💡 можно заменить на свой путь
        });
    }
}

function refreshFullCode() {
    fetch("api/get_user_info.php")
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const codeElement = document.querySelector(".number-display");
                if (codeElement && codeElement.textContent !== data.full_code) {
                    codeElement.textContent = data.full_code;
                    console.log("🔄 Обновлён номер очереди на клиенте:", data.full_code);
                }
            }
        });
}

document.addEventListener("DOMContentLoaded", function () {
    checkClientStatus();                    // первичная проверка
    refreshFullCode();                      // первичная проверка номера
    setInterval(() => {
        checkClientStatus();
        refreshFullCode();
    }, 5000);                                // 🔄 один общий интервал
});
