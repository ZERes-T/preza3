const portalConfig = window.portalConfig || {};
const defaultQueueId = portalConfig.selectedQueueId !== undefined && portalConfig.selectedQueueId !== null
    ? String(portalConfig.selectedQueueId)
    : null;
const workerQueueId = portalConfig.workerQueueId !== undefined && portalConfig.workerQueueId !== null
    ? String(portalConfig.workerQueueId)
    : null;

let currentQueueId = null;
let selectedClientId = null;

function loadAdminQueueTable(queueId = null) {
    if (queueId !== null) currentQueueId = queueId;

    const url = '../api/get_queue_status.php' + (currentQueueId ? `?queue_id=${currentQueueId}` : '');

    fetch(url)
    .then(response => response.json())
        .then(data => {
            if (!data.success) {
                console.error("❌ Ошибка при получении данных:", data.error);
                return;
            }

            const tbody = document.querySelector('#admin-queue-table tbody');
            tbody.innerHTML = '';

            if (data.waiting && data.waiting.length > 0) {
                data.waiting.forEach(client => {
                    const row = document.createElement('tr');

                    row.innerHTML = `
                        <td style="width: 50px;">${client.full_code}</td>
                        <td>${client.user_name}</td>
                        <td>${client.phone}</td>
                        <td>
                            <button class="call-btn" onclick="callFromQueue(${client.id})">Вызвать</button>
                            <button class="move-btn" onclick="openMoveClientModal(${client.id})">Переместить</button>
                        </td>
                    `;

                    tbody.appendChild(row);
                });
            } else {
                const row = document.createElement('tr');
                row.innerHTML = `<td colspan="4" style="text-align: center;">Нет ожидающих</td>`;
                tbody.appendChild(row);
            }
        })
        .catch(error => {
            console.error("❌ Ошибка загрузки таблицы:", error);
        });
}

// Функция завершения приёма
function endSession() {
    fetch('../api/end_session.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ client_id: selectedClientId })
    })
    .then(response => response.text())
    .then(text => {
        console.log("Ответ от сервера: ", text); // Логируем текстовый ответ
        return JSON.parse(text); // Преобразуем в JSON
    })
    .then(data => {
        console.log("Ответ сервера:", data);
        if (data.success) {
            // Успешное завершение
        } else {
            console.error("Ошибка:", data.error);
        }
    })
    .catch(error => {
        console.error("Ошибка при запросе:", error);
    })        
    .catch(error => console.error("❌ Ошибка запроса завершения приёма:", error));
}


document.addEventListener('DOMContentLoaded', function () {
    const addClientModal = document.getElementById('add-client-modal');
    const addClientBtn = document.getElementById('add-client-btn'); // Кнопка открытия окна
    const confirmAddClientBtn = document.getElementById('confirm-add-client'); // Кнопка "Добавить клиента"
    const closeAddClientBtn = document.querySelector('#add-client-modal button[onclick]'); // Кнопка "Закрыть"
    const changeLocationBtn = document.getElementById('change-location-btn');
    const saveLocationBtn = document.getElementById('save-location-btn');
    const endSessionBtn = document.getElementById('end-session-btn');
    const moveBtn = document.getElementById("confirm-move-client");
    const callBtn = document.getElementById('call-btn');
    const select = document.getElementById("queue-select");
    const queueList = document.getElementById('queue-list');
    const newQueueSelect = document.getElementById('new-queue');
    const currentClientContainer = document.getElementById('current-client-container');
    let idleTimeout;
    let initialQueueId = defaultQueueId || null;

    if (select) {
        if (defaultQueueId && select.querySelector(`option[value="${defaultQueueId}"]`)) {
            select.value = defaultQueueId;
        }

        if (!initialQueueId && select.value) {
            initialQueueId = select.value;
        }

        select.addEventListener("change", function () {
            currentQueueId = select.value;
            console.log("🌀 Очередь переключена:", currentQueueId);
            loadAdminQueueTable(currentQueueId);
        });
    }

    if (!initialQueueId && workerQueueId) {
        initialQueueId = workerQueueId;
    }

    currentQueueId = initialQueueId || null;
    loadAdminQueueTable(currentQueueId);

    const preferredQueue = currentQueueId || workerQueueId || defaultQueueId;
    if (queueList && preferredQueue && queueList.querySelector(`option[value="${preferredQueue}"]`)) {
        queueList.value = preferredQueue;
    }

    if (newQueueSelect && preferredQueue && newQueueSelect.querySelector(`option[value="${preferredQueue}"]`)) {
        newQueueSelect.value = preferredQueue;
    }

    if (portalConfig.stats) {
        const stats = portalConfig.stats;
        const calledValue = stats.called !== undefined ? stats.called : document.getElementById('stat-called').innerText;
        const servedValue = stats.served !== undefined ? stats.served : document.getElementById('stat-done').innerText;
        const waitValue = stats.avg_wait !== undefined ? stats.avg_wait : document.getElementById('stat-wait').innerText;
        applyStats(calledValue, servedValue, waitValue);
    }

    if (changeLocationBtn) {
        changeLocationBtn.addEventListener('click', () => openModal('location-modal'));
    } else {
        console.error("❌ Ошибка: кнопка 'Изменить местоположение' не найдена!");
    }

    if (saveLocationBtn) {
        saveLocationBtn.addEventListener('click', saveLocation);
    } else {
        console.error("❌ Ошибка: кнопка 'Сохранить местоположение' не найдена!");
    }

    /** ✅ 1. При загрузке страницы сразу скрываем кнопку "Закончить приём" */
    endSessionBtn.style.display = 'none';

    /** ⏳ Таймер бездействия */
    function resetIdleTimer() {
        clearTimeout(idleTimeout);
        lastCallTime = Date.now();
        idleTimeout = setTimeout(() => {
            setWorkerState('break');
        }, 5 * 60 * 1000);
    }

    /** ✅ Переключение состояния (working/break) */
    function toggleWorkerStatus() {
        const statusText = document.getElementById('worker-status');
        const newState = statusText.innerText.toLowerCase() === 'break' ? 'working' : 'break';

        setWorkerState(newState);
    }

    /** 🔄 Функция смены состояния работника */
    function setWorkerState(state) {
        fetch('../api/update_worker_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ status: state })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById("worker-status").innerText = state.toUpperCase();
                document.getElementById('toggle-status').innerText = state === 'break' ? 'Приступить к работе' : 'Перерыв';
                document.getElementById('call-btn').disabled = (state === 'break');
            }
        })
        .catch(error => console.error("❌ Ошибка смены статуса:", error));
    }

    /** 🏁 При загрузке страницы */
    window.onload = function() {
        if (document.getElementById("worker-status").innerText.toLowerCase() === "break") {
            document.getElementById("call-btn").disabled = true;
        }
        document.getElementById("current-client-container").style.display = "none";
    };

    fetch('../api/get_called_client.php')
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const client = data.client;
            selectedClientId = client.id;
            document.getElementById("client-info").innerHTML = `
                <div class="visitor-info" data-client-id="${client.id}">
                    <div class="visitor-number">🔢 Номер в очереди: ${client.position_number}</div>
                    <div class="visitor-name">Имя: ${client.user_name}</div>
                    <div class="visitor-phone">📞 Телефон: ${client.phone}</div>
                    <div class="client-actions">
                        <button id="return-btn">Вернуть в очередь</button>
                        <button id="move-btn">Переместить в другую очередь</button>
                        <button id="remove-btn" class="btn-red">Удалить клиента</button>
                    </div>
                </div>`;

            currentClientContainer.style.display = 'block';
            endSessionBtn.style.display = 'block';
            callBtn.style.display = 'none';

            // обработчики кнопок
            document.getElementById('return-btn').addEventListener('click', function () {
                returnToQueue(data.client.queue_id, data.client.queue_number, data.client.id);
            });

            document.getElementById('move-btn').addEventListener('click', function () {
                openMoveClientModal(client.id);
            });

            document.getElementById('remove-btn').addEventListener('click', function () {
                removeClient(client.id);
            });
        } else {
            console.log("ℹ️ Нет вызванного клиента");
        }
    })
    .catch(err => console.error("❌ Ошибка загрузки вызванного клиента:", err));

    /** 🔘 Обработчик кнопки смены статуса */
    document.getElementById('toggle-status').addEventListener('click', function () {
        toggleWorkerStatus();
    });

    /** 📢 Вызов клиента */
    function callClient() {
        fetch('../api/call_client.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({})
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                selectedClientId = data.client.id; // ✅ ВАЖНО
                console.log("✅ Клиент вызван:", data.client);
    
                document.getElementById("client-info").innerHTML = `
                    <div class="visitor-info" data-client-id="${data.client.id}">
                        <div class="visitor-number">🔢 Номер в очереди: ${data.client.position_number}</div>
                        <div class="visitor-name">Имя: ${data.client.user_name}</div>
                        <div class="visitor-phone">📞 Телефон: ${data.client.phone}</div>
                        <div class="client-actions">
                            <button id="return-btn">Вернуть в очередь</button>
                            <button id="move-btn">Переместить в другую очередь</button>
                            <button id="remove-btn" class="btn-red">Удалить клиента</button>
                        </div>
                    </div>`;
    
                currentClientContainer.style.display = 'block';
                endSessionBtn.style.display = 'block';
                callBtn.style.display = 'none';
    
                document.getElementById('return-btn').addEventListener('click', function () {
                    returnToQueue(data.client.queue_id, data.client.queue_number, data.client.id);
                });
                document.getElementById('move-btn').addEventListener('click', function () {
                    openMoveClientModal(data.client.id);
                });
                document.getElementById('remove-btn').addEventListener('click', function () {
                    removeClient(data.client.id);
                });
            } else {
                console.error("❌ Ошибка вызова клиента:", data.error);
            }
        })
        .catch(error => console.error("❌ Ошибка запроса:", error));
    }
    
    /** 🔄 Вернуть клиента в очередь */
    function returnToQueue(queueId, positionNumber, clientId) {
        if (!queueId || !positionNumber || !clientId) {
            console.error("❌ Ошибка: отсутствуют параметры queueId, positionNumber или clientId", { queueId, positionNumber, clientId });
            return;
        }
        else {
            // ✅ Скрываем блок клиента
            document.getElementById('current-client-container').style.display = 'none';
    
            // ✅ Скрываем кнопку "Закончить приём"
            document.getElementById('end-session-btn').style.display = 'none';

            // ✅ Показываем кнопку "Пригласить следующего"
            document.getElementById('call-btn').style.display = 'block';

            // 🔄 Обновляем страницу работника
            updateQueueStatus();
        }

        console.log(`🔄 Отправка клиента #${positionNumber} обратно в очередь`);

        fetch('../api/return_client.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ client_id: clientId, queue_id: queueId, position_number: positionNumber })
        })
        .then(response => response.json())
        .then(data => {
            console.log("📩 Ответ сервера на возврат клиента:", data);
            if (data.success) {
                console.log(`✅ Клиент #${positionNumber} успешно возвращён в очередь`);
                alert("✅ Клиент возвращён в очередь");
                // Скрываем блок с клиентом
                document.getElementById('current-client-container').style.display = 'none';

                // Показываем кнопку "Пригласить следующего"
                showCallButton();
            } else {
                console.error("❌ Ошибка возврата клиента:", data.error);
            }
        })
        .catch(error => console.error("❌ Ошибка запроса возврата:", error));
    }
    
    /** ✅ Функция изменения местоположения */
    function saveLocation() {
        const office = document.getElementById("office").value;


        if (!office) {
            alert("❌ Укажите офис!");
            return;
        }

        fetch("../api/update_worker_location.php", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ office: office})
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert("✅ Местоположение сохранено!");
                closeModal("location-modal");
            } else {
                alert("❌ Ошибка сохранения местоположения!");
            }
        })
        .catch(error => console.error("❌ Ошибка сохранения местоположения:", error));
    }

    function applyStats(called, done, wait) {
        document.getElementById('stat-called').innerText = called;
        document.getElementById('stat-done').innerText = done;
        document.getElementById('stat-wait').innerText = wait;
    }

    function addLog(message) {
        const log = document.getElementById('activity-list');
    	const li = document.createElement('li');
    	li.textContent = message;
    	log.prepend(li);
    }


    /** ✅ 4. Обработчик кнопки "Пригласить следующего" */
    if (callBtn) {
        callBtn.addEventListener('click', callClient);
    }

    /** 🔄 Функция для показа кнопки "Пригласить следующего" */
    function showCallButton() {
        callBtn.style.display = 'block';
    }

    /** 🗄 Функция для записи клиента в статистику */
    function saveClientToStatistics(client) {
        fetch('../api/save_client_statistics.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                client_id: client.id,
                worker_id: client.worker_id,
                queue_id: client.queue_id,
                wait_time: client.wait_time,  // Время ожидания
                service_time: Date.now() - client.called_time  // Время обслуживания
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                console.log("✅ Клиент успешно добавлен в статистику");
            } else {
                console.error("❌ Ошибка записи в статистику:", data);
            }
        })
        .catch(error => console.error("❌ Ошибка отправки статистики:", error));
    }
    
    /** ⏳ Функция обновления времени ожидания */
    function updateAverageWaitTime() {
        fetch('../api/get_average_wait_time.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const waitTimeElement = document.getElementById('average-wait-time');
                if (waitTimeElement) {
                    waitTimeElement.innerText = `Среднее время ожидания: ${data.average_time} минут`;
                }
            }
        })
        .catch(error => console.error("❌ Ошибка обновления времени ожидания:", error));
    }

    /** 🔄 Функция для показа кнопки "Пригласить следующего" */
    function showCallButton() {
        const callBtn = document.getElementById("call-btn");
        if (callBtn) {
            callBtn.style.display = "block";
        } else {
            console.error("❌ Ошибка: кнопка 'call-btn' не найдена!");
        }
    }

    /** ✅ Функция открытия модального окна */
    function openAddClientModal() {
        addClientModal.style.display = 'flex';
        console.log("🟢 Открыто окно добавления клиента");
    }

    /** ✅ Функция добавления клиента */
    function addClient() {
        const clientName = document.getElementById("client-name").value.trim();
        const selectedQueue = document.getElementById("queue-list").value;

        if (!clientName) {
            alert("❌ Введите имя клиента!");
            return;
        }

        console.log("📤 Отправка данных:", { name: clientName, queue_id: selectedQueue });

        fetch('../api/add_client.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name: clientName, queue_id: selectedQueue })
        })
        .then(response => response.json())
        .then(data => {
            console.log("✅ Ответ сервера:", data);
            if (data.success) {
                alert("✅ Клиент успешно добавлен!");
                closeModal('add-client-modal'); // Закрываем окно после успешного добавления
                loadAdminQueueTable(currentQueueId);
                updateStats();
            } else {
                alert("❌ Ошибка добавления клиента!");
            }
        })
        .catch(error => console.error("❌ Ошибка добавления клиента:", error));
    }

    /** 🔗 Привязываем обработчики событий */
    if (addClientBtn) {
        addClientBtn.addEventListener('click', openAddClientModal);
    } else {
        console.error("❌ Ошибка: кнопка 'Добавить клиента' не найдена!");
    }

    if (confirmAddClientBtn) {
        confirmAddClientBtn.addEventListener('click', addClient);
    } else {
        console.error("❌ Ошибка: кнопка 'Подтвердить добавление клиента' не найдена!");
    }    

    /** ✅ Открытие модального окна перемещения */
    function openMoveClientModal(clientId) {
        selectedClientId = clientId;
        const modal = document.getElementById("move-client-modal");
        if (modal) {
            modal.style.display = "flex";
            console.log(`🔄 Открыто окно перемещения для клиента ID: ${selectedClientId}`);
        } else {
            console.error("❌ Ошибка: модальное окно 'move-client-modal' не найдено!");
        }
    }    
    
    document.getElementById("confirm-move-client").addEventListener("click", function () {
        const selectEl = document.getElementById("new-queue");
        const newQueueId = selectEl.value;
        console.log("📦 Значение выбранной очереди:", newQueueId);
    
        fetch("../api/move_client.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: `client_id=${selectedClientId}&new_queue_id=${newQueueId}`
        })        
        .then(response => {
            if (!response.ok) {
                throw new Error(`Ошибка HTTP: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                console.log(`✅ Клиент перемещён в очередь ${data.new_queue_id}`);
                console.log("📤 Перемещение клиента:", { selectedClientId, newQueueId });
                alert("✅ Клиент перемещён в другую очередь");
                closeModal("move-client-modal");
                
                document.getElementById('current-client-container').style.display = 'none';
                document.getElementById('end-session-btn').style.display = 'none';
                document.getElementById('call-btn').style.display = 'block';
        
                updateQueueStatus();
                loadAdminQueueTable(currentQueueId);
                updateStats();

                // 🔄 Если на клиентской странице отображается full_code, обновим через fetch
                fetch("../api/get_user_info.php")
                    .then(res => res.json())
                    .then(info => {
                        if (info.success) {
                            // если клиентская страница открыта — обновляем номер
                            const el = document.querySelector(".number-display");
                            if (el) el.textContent = info.full_code;
                        }
                    });
            } else {
                alert(`❌ Ошибка: ${data.error}`);
            }
        })
        .catch(error => console.error("❌ Ошибка при перемещении:", error));
    });
        
    // if (moveBtn) {
    //     moveBtn.addEventListener("click", function () {
    //         const selectEl = document.getElementById("new-queue");
    //         const newQueueId = selectEl.value;
    //         console.log("📦 Значение выбранной очереди:", newQueueId);

    //         fetch("../api/move_client.php", {
    //             method: "POST",
    //             headers: { "Content-Type": "application/x-www-form-urlencoded" },
    //             body: `client_id=${selectedClientId}&new_queue_id=${newQueueId}`
    //         })
    //         .then(response => response.json())
    //         .then(data => {
    //             if (data.success) {
    //                 console.log("✅ Клиент перемещён в очередь:", data.new_queue_id);
    //                 closeModal("move-client-modal");
    //                 updateQueueStatus();
    //                 loadAdminQueueTable(currentQueueId);
    //             } else {
    //                 alert("❌ Ошибка: " + data.error);
    //             }
    //         })
    //         .catch(error => console.error("❌ Ошибка при перемещении:", error));
    //     });
    // } else {
    //     console.error("❌ Кнопка confirm-move-client не найдена");
    // }

    function updateClientPage(newQueueId, newPosition) {
        fetch(`/queue_page.php?queue_id=${newQueueId}&number=${newPosition}`)
            .then(response => response.text())
            .then(html => {
                document.open();
                document.write(html);
                document.close();
            })
            .catch(error => console.error("❌ Ошибка обновления страницы клиента:", error));
    }
        
    function closeModal(modalId) {
        document.getElementById(modalId).style.display = "none";
    }
    
    
    window.closeModal = function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.style.display = "none";
            console.log(`🔴 Закрыто модальное окно: ${modalId}`);
        } else {
            console.error(`❌ Ошибка: модальное окно '${modalId}' не найдено!`);
        }
    };   /////////////////////////////////////////////////////
    
    // function removeClient(clientId) {
    //     if (!clientId) {
    //         console.error("❌ Ошибка: clientId отсутствует!");
    //         return;
    //     }
    
    //     console.log(`🗑 Удаление клиента ID ${clientId}...`);
    
    //     fetch('../api/remove_client.php', {
    //         method: 'POST',
    //         headers: { 'Content-Type': 'application/json' },
    //         body: JSON.stringify({ client_id: clientId })
    //     })
    //     .then(response => response.json())
    //     .then(data => {
    //         console.log("📩 Ответ сервера (Удаление клиента):", data);
    
    //         if (data.success) {
    //             console.log(`✅ Клиент ID ${clientId} успешно удалён!`);
    
    //             // ✅ Скрываем блок клиента
    //             document.getElementById('current-client-container').style.display = 'none';
    
    //             // ✅ Скрываем кнопку "Закончить приём"
    //             document.getElementById('end-session-btn').style.display = 'none';
    
    //             // ✅ Показываем кнопку "Пригласить следующего"
    //             document.getElementById('call-btn').style.display = 'block';
    
    //             // ✅ Обновляем очередь
    //             updateQueueStatus();
    //         } else {
    //             console.error("❌ Ошибка удаления клиента:", data.error);
    //         }
    //     })
    //     .catch(error => console.error("❌ Ошибка запроса удаления:", error));
    // }
    
    
    // 🔗 Привязываем обработчик к кнопке "Удалить клиента"// 
    document.addEventListener('click', function (event) {
        if (event.target && event.target.id === 'remove-btn') {
            const clientInfo = document.getElementById("client-info");
            if (clientInfo) {
                const clientId = clientInfo.getAttribute("data-client-id");
                removeClient(clientId);
            }
        }
    });    
            
    /** ❌ Очистка поля `called_by_worker` в БД */
    function clearCalledByWorker(clientId) {
        fetch('../api/clear_called_by_worker.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ client_id: clientId })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                console.log(`✅ Удалён called_by_worker для клиента ${clientId}`);
            } else {
                console.error("❌ Ошибка очистки called_by_worker:", data.error);
            }
        })
        .catch(error => console.error("❌ Ошибка очистки поля called_by_worker:", error));
    }

    /** 🖱 Привязываем обработчики событий */
    document.addEventListener('click', function (event) {
        if (event.target && event.target.id === "move-btn") {
            const clientInfo = event.target.closest(".visitor-info");
            if (clientInfo) {
                const clientId = clientInfo.getAttribute("data-client-id");
                if (clientId) {
                    openMoveClientModal(clientId);
                } else {
                    console.error("❌ Ошибка: clientId не найден в 'visitor-info'");
                }
            } else {
                console.error("❌ Ошибка: блок 'visitor-info' не найден!");
            }
        }
    });
    
    /** ❌ Закрытие модального окна перемещения клиента */
    function closeMoveClientModal() {
        const moveClientModal = document.getElementById("move-client-modal");
        if (moveClientModal) {
            moveClientModal.style.display = "none";
            console.log("🔴 Закрыто окно перемещения клиента");
        } else {
            console.error("❌ Ошибка: модальное окно 'move-client-modal' не найдено!");
        }
    }

    /** 🔗 Привязка обработчиков событий для кнопок закрытия окон */

    const closeMoveClientBtn = document.getElementById('close-move-client');
        if (closeMoveClientBtn) {
            closeMoveClientBtn.addEventListener('click', closeMoveClientModal);
        } else {
            console.error("❌ Ошибка: кнопка 'Закрыть' для модального окна перемещения не найдена!");
        }

        if (closeAddClientBtn) {
            closeAddClientBtn.addEventListener('click', closeAddClientModal);
        } else {
            console.error("❌ Ошибка: кнопка 'Закрыть' для модального окна добавления не найдена!");
        }

    /** ✅ Функция добавления клиента */
    function addClient() {
        const clientName = document.getElementById("client-name").value.trim();
        const selectedQueue = document.getElementById("queue-list").value;

        if (!clientName) {
            alert("❌ Введите имя клиента!");
            return;
        }

        console.log("📤 Отправка данных:", { name: clientName, queue_id: selectedQueue });

        fetch('../api/add_client.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name: clientName, queue_id: selectedQueue })
        })
        .then(response => response.json())
        .then(data => {
            console.log("✅ Ответ сервера:", data);
            if (data.success) {
                alert("✅ Клиент успешно добавлен!");
                closeModal('add-client-modal'); // Закрываем окно после успешного добавления
                loadAdminQueueTable(currentQueueId);
                updateStats();
            } else {
                alert("❌ Ошибка добавления клиента!");
            }
        })
        .catch(error => console.error("❌ Ошибка добавления клиента:", error));
    }

    /** 🔗 Привязка обработчиков событий */
    const openAddClientBtn = document.getElementById('add-client-btn');
    if (openAddClientBtn) {
        openAddClientBtn.addEventListener('click', openAddClientModal);
    } else {
        console.error("❌ Ошибка: кнопка 'Добавить клиента' не найдена!");
    }
    
    if (closeAddClientBtn) {
        closeAddClientBtn.addEventListener('click', closeAddClientModal);
    } else {
        console.error("❌ Ошибка: кнопка 'Закрыть' не найдена!");
    }
    
    resetIdleTimer();

    function closeAddClientModal() {
        const modal = document.getElementById("add-client-modal");
        if (modal) {
            modal.style.display = "none";
            console.log("🔴 Закрыто окно добавления клиента");
        } else {
            console.error("❌ Ошибка: модальное окно 'add-client-modal' не найдено!");
        }
    }    

    if (endSessionBtn) {
        endSessionBtn.addEventListener('click', function () {
            if (!selectedClientId) {
                console.error("❌ Нет выбранного клиента для завершения приёма");
                return;
            }

            fetch('../api/end_session.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ client_id: selectedClientId })
            })
            .then(response => {
                return response.text().then(text => {
                    console.log("Ответ от сервера: ", text);
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        throw new Error("❌ Ошибка JSON.parse: " + e.message);
                    }
                });
            })
            .then(data => {
                if (data.success) {
                    console.log("✅ Приём завершён");
                    
                    // Сброс clientId после удаления
                    selectedClientId = null;

                    // Скрываем блок клиента
                    document.getElementById('current-client-container').style.display = 'none';

                    // Скрываем кнопку "Закончить приём"
                    document.getElementById('end-session-btn').style.display = 'none';

                    // Показываем кнопку "Пригласить следующего"
                    document.getElementById('call-btn').style.display = 'block';

                    // Обновляем таблицу и статистику
                    loadAdminQueueTable(currentQueueId);
                    updateQueueStatus();
                    updateStats();

                    // Уведомление
                    alert("✅ Приём завершён");
                    selectedClientId = null;
                } else {
                    console.error("❌ Сервер вернул ошибку:", data.error);
                    alert("❌ Ошибка: " + data.error);
                }
            })
            .catch(error => {
                console.error("❌ Ошибка завершения приёма:", error);
                alert("❌ Ошибка завершения приёма: " + error.message);
            });
        });
    } else {
        console.error("❌ Кнопка 'Закончить приём' не найдена");
    }

    if (select) {
        currentQueueId = select.value; // 🟢 Установить начальное значение
        loadAdminQueueTable(currentQueueId); // 🟢 Загрузить при старте
    
        select.addEventListener("change", function () {
            currentQueueId = select.value; // 🔁 Обновить переменную!
            console.log("🌀 Очередь переключена:", currentQueueId);
            loadAdminQueueTable(currentQueueId); // 💡 Моментальная смена
        });
    }

    if (typeof loadAdminQueueTable === "function") {
        loadAdminQueueTable();
    } else {
        console.error("❌ Функция loadAdminQueueTable не определена");
    }
            
    window.openMoveClientModal = function (clientId) {
        const modal = document.getElementById("move-client-modal");
        if (modal) {
            selectedClientId = clientId;
            modal.style.display = "flex";
            console.log(`🔄 Открыто окно перемещения для клиента ID: ${clientId}`);
        } else {
            console.error("❌ Ошибка: модальное окно 'move-client-modal' не найдено!");
        }
    };


    
    




















});


// 🔁 Автоматическое обновление очереди каждые 5 секунд
// Стало: каждые 8 секунд (достаточно)
setInterval(() => {
    loadAdminQueueTable();
}, 8000);

function updateStats() {
    fetch("../api/get_worker_stats.php")
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                applyStats(data.called ?? '0', data.done ?? '0', data.avg_wait ?? '—');
            }
        })
        .catch(error => console.error("❌ Не удалось обновить статистику:", error));
}


updateStats();
setInterval(updateStats, 30000);

// ✅ Глобально доступная функция
function returnToQueue2(queueId, positionNumber, clientId) {
    console.log("🔄 returnToQueue вызвана с:", { queueId, positionNumber, clientId });

    fetch('../api/return_client.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ client_id: clientId, queue_id: queueId, position_number: positionNumber })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById('current-client-container').style.display = 'none';
            document.getElementById('end-session-btn').style.display = 'none';
            document.getElementById('call-btn').style.display = 'block';
            updateQueueStatus();
            loadAdminQueueTable(currentQueueId);
            updateStats();
        } else {
            console.error("❌ Ошибка возврата клиента:", data.error);
            console.log("returnToQueue параметры:", {
                id: data.client.id,
                queue_id: data.client.queue_id,
                queue_number: data.client.queue_number,
            });
            
        }
    })
    .catch(error => {
        console.error("❌ Ошибка запроса:", error);
    });
}

function callFromQueue(clientId) {
    fetch('../api/admin_call_client.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ client_id: clientId })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const client = data.client;
            selectedClientId = client.id;
            console.log("✅ Клиент вызван из панели:", data.client);

            document.getElementById("client-info").innerHTML = `
                <div class="visitor-info" data-client-id="${data.client.id}">
                    <div class="visitor-number">🔢 Номер в очереди: ${data.client.full_code}</div>
                    <div class="visitor-name">Имя: ${data.client.user_name}</div>
                    <div class="visitor-phone">📞 Телефон: ${data.client.phone ?? '—'}</div>
                    <div class="client-actions">
                        <button id="return-btn">Вернуть в очередь</button>
                        <button id="move-btn">Переместить в другую очередь</button>
                        <button id="remove-btn" class="btn-red">Удалить клиента</button>
                    </div>
                </div>
            `;

            // 👇 Показываем панель клиента и скрываем кнопку вызова
            document.getElementById("current-client-container").style.display = "block";
            document.getElementById("end-session-btn").style.display = "block";
            document.getElementById("call-btn").style.display = "none";

            // ✅ Используем full_code → получаем номер
            const positionNumber = data.client.full_code?.slice(1);
            const queueId = data.client.queue_id;
            const clientId = data.client.id;

            if (!positionNumber || !queueId || !clientId) {
                console.error("❌ Не хватает данных для returnToQueue:", { positionNumber, queueId, clientId });
            } else {
                document.getElementById('return-btn').addEventListener('click', function () {
                    returnToQueue2(queueId, positionNumber, clientId);
                });
            }

            document.getElementById('move-btn').addEventListener('click', function () {
                openMoveClientModal(data.client.id);
            });
            document.getElementById('remove-btn').addEventListener('click', function () {
                removeClient(data.client.id);
            });

            updateStats();

        } else {
            alert("❌ Ошибка: " + data.error);
        }
    })
    .catch(error => {
        console.error("❌ Ошибка при вызове из панели:", error);
    });
}

// document.getElementById('remove-btn').addEventListener('click', function () {
//     const clientId = this.closest(".visitor-info").getAttribute("data-client-id");
//     removeClient(clientId);
// });

function removeClient(clientId) {
    if (!clientId) {
        console.error("❌ Ошибка: clientId отсутствует!");
        return;
    }

    console.log(`🗑 Удаление клиента ID ${clientId}...`);

    fetch('../api/remove_client.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ client_id: clientId })
    })
    .then(response => response.json())
    .then(data => {
        console.log("📩 Ответ сервера (Удаление клиента):", data);

        if (data.success) {
            console.log(`✅ Клиент ID ${clientId} успешно удалён!`);

            // ✅ Скрываем блок клиента
            document.getElementById('current-client-container').style.display = 'none';

            // ✅ Скрываем кнопку "Закончить приём"
            document.getElementById('end-session-btn').style.display = 'none';

            // ✅ Показываем кнопку "Пригласить следующего"
            document.getElementById('call-btn').style.display = 'block';

            // ✅ Обновляем очередь
            updateQueueStatus();
            loadAdminQueueTable(currentQueueId);
            updateStats();
        } else {
            console.error("❌ Ошибка удаления клиента:", data.error);
        }
    })
    .catch(error => console.error("❌ Ошибка запроса удаления:", error));
}

function openModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
        modal.style.display = 'flex';
    }
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
        modal.style.display = 'none';
    }
}

function updateQueueStatus() {
    console.log("🔄 Запрос к `get_queue_status.php`...");

    fetch('../api/get_queue_status.php')
        .then(response => response.json())
        .then(data => {
            console.log("📊 JSON-ответ:", data);

            if (data.success) {
                const queueCountElement = document.getElementById("queue-count");
                if (Array.isArray(data.waiting)) {
                    queueCountElement.innerText = `В очереди: ${data.waiting.length} человек`;
                }                    
                
                const calledList = document.getElementById("called-list");
                if (calledList) {
                    calledList.innerHTML = "";

                    if (Array.isArray(data.called) && data.called.length > 0) {
                        data.called.forEach(client => {
                            let item = document.createElement("li");
                            item.innerText = `#${client.full_code} - ${client.user_name}`;
                            calledList.appendChild(item);
                        });
                    } else {
                        calledList.innerHTML = "<li>Нет вызванных клиентов</li>";
                    }
                }
            } else {
                console.error("❌ Ошибка API:", data.error);
            }
        })
        .catch(error => console.error("❌ Ошибка запроса:", error));
}

setInterval(updateQueueStatus, 5000);
updateQueueStatus();
