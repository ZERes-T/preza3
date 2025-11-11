document.addEventListener("DOMContentLoaded", function () {
    updateQueue();
    setInterval(updateQueue, 5000); // Обновлять раз в 5 секунд
});

function updateQueue() {
    fetch("api/get_queue_status.php")
        .then(response => response.json())
        .then(data => {
            console.log("📩 Обновление данных очереди:", data);

            const waitingList = document.getElementById("waiting-list");
            const calledList = document.getElementById("called-list");

            waitingList.innerHTML = "";
            calledList.innerHTML = "";

            data.waiting.forEach(client => {
                const li = document.createElement("li");
                li.innerText = `№${client.position_number} - ${client.user_name}`;
                waitingList.appendChild(li);
            });

            data.called.forEach(client => {
                const li = document.createElement("li");
                li.innerText = `№${client.position_number} - ${client.user_name} (Оператор: ${client.worker_id})`;
                calledList.appendChild(li);
            });
        })
        .catch(error => console.error("❌ Ошибка обновления очереди:", error));
}
