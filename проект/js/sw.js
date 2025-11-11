self.addEventListener("push", function(event) {
    let data = event.data ? event.data.json() : {};

    event.waitUntil(
        self.registration.showNotification(data.title, {
            body: data.body,
            icon: "img/notification_icon.png",
            vibrate: [200, 100, 200],
            tag: "client-call",
            actions: [
                { action: "open", title: "Перейти" },
                { action: "close", title: "Закрыть" }
            ]
        })
    );
});

self.addEventListener("notificationclick", function(event) {
    event.notification.close();
    if (event.action === "open") {
        clients.openWindow("queue_page.php");
    }
});
