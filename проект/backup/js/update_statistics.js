function updateOperatorStats() {
    fetch('../api/get_operator_stats.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                let table = document.querySelector("tbody");
                table.innerHTML = "";
                data.operators.forEach(op => {
                    let row = `
                        <tr>
                            <td>${op.user_name}</td>
                            <td>Очередь ${op.queue_id}</td>
                            <td>${op.total_wait_time}</td>
                            <td>${op.total_service_time}</td>
                        </tr>
                    `;
                    table.innerHTML += row;
                });
            }
        })
        .catch(error => console.error("Ошибка обновления статистики:", error));
}

// Обновляем статистику каждые 10 секунд
setInterval(updateOperatorStats, 10000);
