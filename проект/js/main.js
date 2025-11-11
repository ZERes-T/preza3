const USER_ID = window.USER_ID ?? null;
let lastStatus = null;

// ⭕ Переключение скрипта canvas
function switchCanvasScript(newScript) {
    const oldScript = document.getElementById("canvasScript");
    if (oldScript) oldScript.remove();

    const script = document.createElement("script");
    script.id = "canvasScript";
    script.src = newScript + "?v=" + Date.now();
    document.body.appendChild(script);
}

// 🎯 UI: вызов клиента
function applyClientCalledUI(data) {
    const statusHeader = document.getElementById("status-header");
    const officeInfo = document.getElementById("office-info");
    const officeElement = document.getElementById("client-office");
    statusHeader.innerHTML = "✅ Вас пригласили!";
    statusHeader.style.color = "green";
    officeElement.innerText = data.office;
    officeInfo.style.display = "block";
    updateClientStatus(true);
    switchCanvasScript("js/greenCanvas.js");
}

// 🎯 UI: ожидание
function applyClientWaitingUI() {
    const statusHeader = document.getElementById("status-header");
    const officeInfo = document.getElementById("office-info");

    statusHeader.innerHTML = "⏳ Ожидайте вызова...";
    statusHeader.style.color = "blue";
    officeInfo.style.display = "none";
    updateClientStatus(false);
    switchCanvasScript("js/script.js");
}

// 🔔 Уведомление один раз
function sendNotificationOnce(data) {
    const alreadyNotified = localStorage.getItem("notified_status") === "true";
    if (!alreadyNotified) {
        sendBrowserNotification("📣 Вас пригласили!", `Кабинет: ${data.office}`);
        localStorage.setItem("notified_status", "true");
    }
}

// 🔄 Проверка статуса клиента
function checkClientStatus() {
    fetch('api/check_client_status.php')
        .then(response => response.json())
        .then(data => {
            if (data.error === "not_found") {
                window.location.href = "index.php";
                return;
            }

            if (data.success) {
                applyClientCalledUI(data);
            }

            const isCalled = data.called === true;

            if (isCalled && lastStatus !== "called") {
                applyClientCalledUI(data);
                sendNotificationOnce(data);
                lastStatus = "called";
            } else if (!isCalled && lastStatus !== "waiting") {
                applyClientWaitingUI();
                localStorage.removeItem("notified_status");
                lastStatus = "waiting";
            }
        })
        .catch(error => console.error("❌ Ошибка запроса:", error));
}

// 🔄 Обновление номера
function refreshFullCode() {
    fetch("api/get_user_info.php")
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const codeElement = document.querySelector(".number-display");
                if (codeElement && codeElement.textContent !== data.full_code) {
                    codeElement.textContent = data.full_code;
                    console.log("🔄 Обновлён номер:", data.full_code);
                }
            }
        });
}

// 📦 Удалить из очереди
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

// ✅ Показать окно подтверждения
function showConfirmModal(queueId, positionNumber) {
    const modal = document.getElementById('confirm-modal');
    modal.classList.add('show');

    const confirmYes = document.getElementById('confirm-yes');
    const confirmNo = document.getElementById('confirm-no');

    confirmYes.onclick = () => {
        modal.classList.remove('show');
        leaveQueue(queueId, positionNumber);
        window.location.href = 'index.php';
    };

    confirmNo.onclick = () => {
        modal.classList.remove('show');
    };
}

// 🧠 Обновить текст “вас пригласили”
function updateClientStatus(isInvited) {
    const waitingText = document.getElementById("waiting-text");
    const invitedText = document.getElementById("invited-text");

    if (isInvited) {
        waitingText?.classList.add("hidden");
        invitedText?.classList.remove("hidden");
    } else {
        waitingText?.classList.remove("hidden");
        invitedText?.classList.add("hidden");
    }
}

// 👥 Склонение слова "человек"
function pluralPeople(n) {
    n = Math.abs(n);
    if (n % 10 === 1 && n % 100 !== 11) return 'человек';
    if (n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 10 || n % 100 >= 20)) return 'человека';
    return 'человек';
}

// 🔔 Всплывающее окно уведомлений
function showNotificationPopup() {
    const popup = document.getElementById('notificationPopup');
    if (!popup) return;
    popup.classList.add('visible');
    popup.style.bottom = '24px';
}

function hideNotificationPopup() {
    const popup = document.getElementById('notificationPopup');
    if (!popup) return;
    popup.classList.remove('visible');
    popup.style.bottom = '-420px';
}

// 🔔 Включение уведомлений
function enableNotification(type) {
    if (type === 'browser') {
        if (!('Notification' in window)) {
            alert('❌ Ваш браузер не поддерживает уведомления.');
            return;
        }

        Notification.requestPermission().then(permission => {
            if (permission === "granted") {
                alert("✅ Уведомления включены!");
                localStorage.setItem("notifications_enabled", "true");
            } else {
                alert("❌ Уведомления не разрешены.");
            }
        });
    }
}

// 📢 Отправка уведомления
function sendBrowserNotification(title, message) {
    if (Notification.permission === "granted" && localStorage.getItem("notifications_enabled") === "true") {
        new Notification(title, {
            body: message,
            icon: "icons/bell.png"
        });
    }
}

// ⏱ Запуск при загрузке
document.addEventListener("DOMContentLoaded", function () {
    checkClientStatus();
    refreshFullCode();

    setInterval(() => {
        checkClientStatus();
        refreshFullCode();
    }, 5000);

    const notifyBtn = document.querySelector('.notify');
    if (notifyBtn) {
        notifyBtn.addEventListener('click', showNotificationPopup);
    }

    // Обновим склонение “человек”
    const countSpan = document.getElementById("people-count");
    if (countSpan) {
        const count = parseInt(countSpan.textContent);
        countSpan.nextSibling.textContent = " " + pluralPeople(count);
    }
});
