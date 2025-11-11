#!/bin/bash

# Папка и файл бота
BOT_DIR="/var/www/html/bot"
BOT_FILE="bot.py"
PYTHON_BIN="python3"  # используем системный Python
LOG_FILE="$BOT_DIR/restart.log"
BOT_LOG="$BOT_DIR/bot.log"

echo "---- $(date '+%Y-%m-%d %H:%M:%S') ----" >> "$LOG_FILE"

# Убиваем старый процесс по имени и пути
PIDS=$(ps aux | grep "$PYTHON_BIN" | grep "$BOT_FILE" | grep -v grep | awk '{print $2}')

if [ -n "$PIDS" ]; then
    echo "🛑 Завершаю старые процессы: $PIDS" >> "$LOG_FILE"
    for pid in $PIDS; do
        kill "$pid"
        echo "  ➤ Убит PID $pid" >> "$LOG_FILE"
    done
    sleep 1
else
    echo "ℹ️  Старый процесс не найден." >> "$LOG_FILE"
fi

# Переходим в папку
cd "$BOT_DIR" || {
    echo "❌ Не удалось перейти в $BOT_DIR" >> "$LOG_FILE"
    exit 1
}

# Запуск нового процесса
echo "🚀 Запуск нового процесса..." >> "$LOG_FILE"
nohup $PYTHON_BIN "$BOT_FILE" >> "$BOT_LOG" 2>&1 &
NEW_PID=$!
echo "✅ Новый PID: $NEW_PID" >> "$LOG_FILE"

