function createSnowflake() {
    const snowflake = document.createElement('div');
    const size = Math.random() * 5 + 5 + 'px';
    const left = Math.random() * 100 + '%';
    const duration = Math.random() * 5 + 5 + 's';

    snowflake.classList.add('snowflake');
    snowflake.style.width = size;
    snowflake.style.height = size;
    snowflake.style.left = left;
    snowflake.style.animationDuration = duration;

    document.querySelector('.snow').appendChild(snowflake);

    // Удаляем снежинку после анимации
    setTimeout(() => {
        snowflake.remove();
    }, parseFloat(duration) * 1000);
}

function generateSnowflakes() {
    setInterval(createSnowflake, 200); // Создаём снежинку каждые 200 мс
}

// Запускаем анимацию снега
generateSnowflakes();
