import asyncio
import logging
import pymysql
from urllib.parse import unquote
from aiogram import Bot, Dispatcher, types
from aiogram.filters import CommandStart
from aiogram.types import ReplyKeyboardMarkup, KeyboardButton
from aiogram import Bot, Dispatcher
from dotenv import load_dotenv
import os

# 🔹 Конфиг бота
load_dotenv()
TOKEN = os.getenv("BOT_TOKEN")
MYSQL_CONFIG = {
    "host": os.getenv("MYSQL_HOST"),
    "user": os.getenv("MYSQL_USER"),
    "password": os.getenv("MYSQL_PASSWORD"),
    "database": os.getenv("MYSQL_DATABASE"),
    "cursorclass": pymysql.cursors.DictCursor
}

bot = Bot(token=TOKEN, parse_mode="HTML")
dp = Dispatcher(bot=bot)

# 🔹 Включаем логирование
logging.basicConfig(level=logging.INFO)

# 🔹 Клавиатура
kb = ReplyKeyboardMarkup(keyboard=[
    [KeyboardButton(text="📋 Моя очередь")],
    [KeyboardButton(text="🔄 Обновить статус"), KeyboardButton(text="🚪 Покинуть очередь")]
], resize_keyboard=True)

# 🔹 Функция подключения к БД
def connect_db():
    try:
        return pymysql.connect(**MYSQL_CONFIG)
    except pymysql.MySQLError as e:
        logging.error(f"Ошибка подключения к БД: {e}")
        return None

# 🔹 Привязка Telegram ID к user_id
def link_user(telegram_id, user_id, full_code):
    conn = connect_db()
    if not conn:
        return False

    # Приводим full_code к БД-формату: A → А, B → Б и т.д.
    latin_to_cyrillic = {
        "A": "А", "B": "Б", "G": "Г", "D": "Д"
    }
    for latin, cyr in latin_to_cyrillic.items():
        full_code = full_code.replace(latin, cyr)

    try:
        with conn.cursor() as cursor:
            cursor.execute("SELECT id FROM queue_users WHERE id = %s AND full_code = %s", (user_id, full_code))
            if cursor.fetchone():
                cursor.execute("UPDATE queue_users SET telegram_id = %s WHERE id = %s", (telegram_id, user_id))
                conn.commit()
                return True
            return False
    finally:
        conn.close()

# 🔹 Получение информации о пользователе в очереди
async def get_user_info(telegram_id):
    conn = connect_db()
    if not conn:
        return None

    try:
        with conn.cursor() as cursor:
            # пример: если клиент в очереди более 30 минут
            cursor.execute("""
                SELECT id, full_code, telegram_id, TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS wait_time
                FROM queue_users
                WHERE status = 'waiting' AND telegram_id IS NOT NULL
            """)
    finally:
        conn.close()

# 🔹 Удаление пользователя из очереди
def leave_queue(telegram_id):
    conn = connect_db()
    if not conn:
        return False
    try:
        with conn.cursor() as cursor:
            cursor.execute("DELETE FROM queue_users WHERE telegram_id = %s", (telegram_id,))
            conn.commit()
            return True
    finally:
        conn.close()

# 🟢 /start
@dp.message(CommandStart(deep_link=True))
async def start(message: types.Message, command: CommandStart):
    if command.args:
        decoded = unquote(command.args)
        try:
            user_id, full_code = decoded.split("_")

            # Преобразуем для отображения (A → А, B → Б и т.д.)
            display_code = full_code
            latin_to_cyrillic = {
                "A": "А", "B": "Б", "G": "Г", "D": "Д"
            }
            for latin, cyr in latin_to_cyrillic.items():
                display_code = display_code.replace(latin, cyr)

            if link_user(message.chat.id, user_id, full_code):
                await message.answer(
                    f"✅ Вы подписаны на уведомления!\n📌 Ваш номер: <b>{display_code}</b>",
                    reply_markup=kb
                )
            else:
                await message.answer("❌ Пользователь не найден.")
        except:
            await message.answer("❌ Неверный формат данных.")
    else:
        await message.answer("👋 Привет! Нажмите кнопку на сайте для подписки.", reply_markup=kb)

@dp.message(lambda msg: msg.text == "/help")
async def help_command(message: types.Message):
    await message.answer(
        "🤖 <b>Помощь по боту очереди</b>\n\n"
        "📋 <b>Моя очередь</b> — показать ваш номер, статус, кабинет и стол\n"
        "🚪 <b>Покинуть очередь</b> — удалить себя из текущей очереди\n"
        "🔄 <b>Обновить статус</b> — ещё раз посмотреть свой статус\n"
        "🆔 <b>/me</b> — показать вашу информацию (имя, номер, статус)\n"
        "📌 <b>/code</b> — быстро показать только ваш номер\n"
        "ℹ️ <b>/help</b> — показать это меню\n\n"
        "✅ Вы будете получать уведомления, если:\n"
        "• вас вызвали к окну\n"
        "• вас переместили в другую очередь\n"
        "• вы слишком долго ждёте (30+ мин)\n\n"
        "📲 Чтобы привязаться к очереди — Водйтиде в очередь через Киоск и отсканируйте QR-код"
    )

# 📋 Моя очередь
@dp.message(lambda msg: msg.text == "📋 Моя очередь")
async def my_queue(message: types.Message):
    data = get_user_info(message.chat.id)
    if data:
        await message.answer(
            f"🎟 Номер: <b>{data['full_code']}</b>\n"
            f"📌 Статус: <b>{data['status']}</b>\n"
            f"🏢 Кабинет: <b>{data['office']}</b>\n"
            f"💺 Стол: <b>{data['desk']}</b>"
        )
    else:
        await message.answer("😕 Вы не найдены в очереди.")

@dp.message(lambda msg: msg.text == "/code")
async def show_code(message: types.Message):
    data = get_user_info(message.chat.id)
    if data:
        await message.answer(f"📌 Ваш номер: <b>{data['full_code']}</b>")
    else:
        await message.answer("❌ Вы не привязаны к очереди.")

@dp.message(lambda msg: msg.text == "/me")
async def who_am_i(message: types.Message):
    data = get_user_info(message.chat.id)
    if data:
        await message.answer(
            f"🙋 Вы: <b>{message.from_user.full_name}</b>\n"
            f"📌 Номер: <b>{data['full_code']}</b>\n"
            f"📍 Статус: <b>{data['status']}</b>"
        )
    else:
        await message.answer("❌ Вы ещё не в очереди.")

# 🚪 Покинуть очередь
@dp.message(lambda msg: msg.text == "🚪 Покинуть очередь")
async def leave(message: types.Message):
    if leave_queue(message.chat.id):
        await message.answer("❌ Вы покинули очередь.")
    else:
        await message.answer("⚠️ Вы не в очереди.")

# 📩 **Функция отправки уведомлений**
async def notify_client(user_id, telegram_id, full_code, office, desk):
    msg = (
        f"🔔 <b>{full_code}</b>, вас вызвали!\n"
        f"🏢 Кабинет: <b>{office}</b>\n"
        f"💺 Стол: <b>{desk}</b>"
    )
    try:
        await bot.send_message(telegram_id, msg)
        logging.info(f"✅ Уведомление отправлено: {telegram_id}")
    except Exception as e:
        logging.warning(f"⚠️ Ошибка отправки: {e}")

@dp.message(lambda msg: msg.text == "🔄 Обновить статус")
async def refresh_status(message: types.Message):
    await my_queue(message)

# 🔄 **Фоновая задача проверки вызова**
async def check_invites():
    while True:
        conn = connect_db()
        if not conn:
            await asyncio.sleep(5)
            continue

        try:
            with conn.cursor() as cursor:
                cursor.execute("""
                    SELECT q.id, q.full_code, q.telegram_id, q.status,
                        COALESCE(u.office, 'Не указан') AS office,
                        COALESCE(u.desk, 'Не указан') AS desk
                    FROM queue_users q
                    LEFT JOIN users u ON q.called_by_worker = u.id
                    WHERE q.status IN ('notified', 'moved', 'returned') AND q.telegram_id IS NOT NULL
                """)
                clients = cursor.fetchall()
                waiting_clients = cursor.fetchall()
                for client in waiting_clients:
                    if client['wait_time'] > 30:
                        try:
                            await bot.send_message(client['telegram_id'],
                                f"⏰ Вы уже {client['wait_time']} минут в очереди.\nПожалуйста, оставайтесь на связи."
                            )
                            logging.info(f"⏰ Уведомление о долгом ожидании отправлено: {client['telegram_id']}")
                        except Exception as e:
                            logging.warning(f"⚠️ Ошибка отправки уведомления: {e}")
                            
                if clients:
                    print(f"[DEBUG] Найдено клиентов: {len(clients)}")
                    print(f"[DEBUG] Первый клиент: {clients[0]}")
                    print(f"DEBUG type = {type(clients[0])}")
                else:
                    print("[DEBUG] Нет клиентов для уведомления")

                for client in clients:
                    try:
                        if client["status"] == "notified":
                            msg = (
                                f"🔔 <b>{client['full_code']}</b>, вас вызвали!\n"
                                f"🏢 Кабинет: <b>{client['office']}</b>\n"
                                f"💺 Стол: <b>{client['desk']}</b>"
                            )
                            new_status = 'called'

                        elif client["status"] == "moved":
                            msg = (
                                f"🔁 Вы были перемещены в другую очередь.\n"
                                f"Ваш новый ноер в очереди: <b>{client['full_code']}.</b>\n"
                                f"Ожидайте вызова."
                            )
                            new_status = 'waiting'  # 👈 Возврат в ожидание
                        
                        elif client["status"] == "returned":
                            msg = (
                                f"↩️ <b>{client['full_code']}</b>, вы были возвращены в очередь.\n"
                                f"🆕 Ваш новый номер: <b>{client['full_code']}</b>\n"
                                f"Ожидайте вызова."
                            )
                            new_status = 'waiting'  # Возвращаем обратно в ожидание

                        else:
                            continue  # неизвестный статус, пропускаем

                        await bot.send_message(client["telegram_id"], msg)
                        logging.info(f"✅ Уведомление отправлено: {client['telegram_id']}")

                        # Обновляем статус
                        cursor.execute(
                            "UPDATE queue_users SET status = %s WHERE id = %s",
                            (new_status, client["id"])
                        )
                        conn.commit()

                    except Exception as e:
                        logging.warning(f"❌ Не удалось уведомить {client['id']}: {e}")
        finally:
            conn.close()
            await asyncio.sleep(5)

def get_user_info_by_telegram(telegram_id):
    conn = connect_db()
    if conn is None:
        return None

    try:
        with conn.cursor() as cursor:
            cursor.execute("""
                SELECT q.full_code, q.queue_number, q.queue_letter, 
                       COALESCE(u.office, 'Не указан') AS office, 
                       COALESCE(u.desk, 'Не указан') AS desk 
                FROM queue_users q
                LEFT JOIN users u ON q.called_by_worker = u.id
                WHERE q.telegram_id = %s
            """, (telegram_id,))
            return cursor.fetchone()
    except pymysql.MySQLError as e:
        logging.error(f"Ошибка БД: {e}")
        return None
    finally:
        conn.close()

async def session_end_notify(telegram_id, full_code):
    try:
        await bot.send_message(telegram_id, f"✅ <b>{full_code}</b>, вы завершили приём. Спасибо!")
        logging.info(f"📤 Уведомление о завершении отправлено: {telegram_id}")
    except Exception as e:
        logging.warning(f"⚠️ Ошибка отправки завершения: {e}")

# 🚀 **Запуск бота**
async def main():
    asyncio.create_task(check_invites())  # Запускаем фоновую задачу
    await dp.start_polling(bot)

if __name__ == '__main__':
    asyncio.run(main())
