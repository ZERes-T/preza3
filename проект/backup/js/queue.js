function loadCalledClients() {
    fetch('api/queue_status.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const calledList = document.getElementById("called-clients");
                calledList.innerHTML = "";
                data.clients.forEach(client => {
                    let li = document.createElement("li");
                    li.textContent = `#${client.position_number} - ${client.user_name}`;
                    calledList.appendChild(li);
                });
            } else {
                console.error("Ошибка загрузки списка вызванных клиентов");
            }
        })
        .catch(error => console.error("Ошибка запроса:", error));
}

// Обновляем список вызванных клиентов каждые 5 секунд
setInterval(loadCalledClients, 5000);
