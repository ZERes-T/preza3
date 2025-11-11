import asyncio
import logging
import pymysql
from urllib.parse import unquote
from aiogram import Bot, Dispatcher, types
from aiogram.filters import CommandStart
from aiogram.types import ReplyKeyboardMarkup, KeyboardButton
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

from aiogram.client.default import DefaultBotProperties

bot = Bot(
    token=TOKEN,
    default=DefaultBotProperties(parse_mode="HTML")
)
dp = Dispatcher(bot=bot)

# 🔹 Включаем логирование
logging.basicConfig(level=logging.INFO)

# 🔹 Клавиатура
kb = ReplyKeyboardMarkup(keyboard=[
    [KeyboardButton(text="📋 Моя очередь")],
    [KeyboardButton(text="🔄 Обновить статус"), KeyboardButton(text="🚪 Покинуть очередь")],
    [KeyboardButton(text="ℹ️ Очереди")]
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
            cursor.execute("""
                SELECT q.id,
                       q.full_code,
                       q.status,
                       q.queue_id,
                       q.queue_letter,
                       q.queue_number,
                       TIMESTAMPDIFF(MINUTE, q.joined_at, NOW()) AS wait_minutes,
                       COALESCE(u.office, '—') AS office,
                       COALESCE(qq.name, 'Очередь') AS queue_name,
                       (
                           SELECT COUNT(*)
                           FROM queue_users qu
                           WHERE qu.queue_id = q.queue_id
                             AND qu.status IN ('waiting', 'return')
                             AND (
                                 qu.queue_letter = q.queue_letter
                                 AND CAST(qu.queue_number AS UNSIGNED) < CAST(q.queue_number AS UNSIGNED)
                             )
                       ) AS ahead
                FROM queue_users q
                LEFT JOIN users u ON q.called_by_worker = u.id
                LEFT JOIN queues qq ON qq.id = q.queue_id
                WHERE q.telegram_id = %s
                ORDER BY q.updated_at DESC, q.joined_at DESC
                LIMIT 1
            """, (telegram_id,))
            return cursor.fetchone()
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

def format_wait_estimate(ahead, wait_minutes):
    try:
        ahead = int(ahead)
    except (TypeError, ValueError):
        return None

    if ahead < 0:
        ahead = 0

    base_minutes = max(2, ahead * 4)
    try:
        wait_minutes = int(wait_minutes)
        if wait_minutes > base_minutes:
            base_minutes = wait_minutes
    except (TypeError, ValueError):
        pass

    hours, minutes = divmod(base_minutes, 60)
    if hours:
        return f"{hours} ч {minutes} мин"
    return f"{minutes} мин"

def get_queue_snapshot():
    conn = connect_db()
    if not conn:
        return []

    try:
        with conn.cursor() as cursor:
            cursor.execute("""
                SELECT q.id,
                       COALESCE(q.name, 'Очередь') AS name,
                       q.letter,
                       (
                           SELECT COUNT(*)
                           FROM queue_users qu
                           WHERE qu.queue_id = q.id
                             AND qu.status IN ('waiting', 'return')
                       ) AS waiting,
                       (
                           SELECT COUNT(*)
                           FROM queue_users qu
                           WHERE qu.queue_id = q.id
                             AND qu.status = 'called'
                       ) AS called
                FROM queues q
                ORDER BY q.id ASC
            """)
            return cursor.fetchall()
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
        "ℹ️ <b>Очереди</b> — посмотреть загруженность и буквенные индексы\n"
        "🆔 <b>/me</b> — показать вашу информацию (имя, номер, статус)\n"
        "📌 <b>/code</b> — быстро показать только ваш номер\n"
        "ℹ️ <b>/help</b> — показать это меню\n\n"
        "✅ Вы будете получать уведомления, если:\n"
        "• вас вызвали к окну\n"
        "• вас переместили в другую очередь\n"
        "• вы слишком долго ждёте (30+ мин)\n\n"
        "📲 Чтобы привязаться к очереди — получите талон через киоск и отсканируйте QR-код"
    )

# 📋 Моя очередь
@dp.message(lambda msg: msg.text == "📋 Моя очередь")
async def my_queue(message: types.Message):
    data = await get_user_info(message.chat.id)
    if data:
        lines = [
            f"🎟 Номер: <b>{data['full_code']}</b>",
            f"📌 Статус: <b>{data['status']}</b>"
        ]

        queue_name = data.get('queue_name')
        queue_letter = data.get('queue_letter') or '—'
        if queue_name:
            lines.append(f"🗂 Очередь: <b>{queue_name}</b> ({queue_letter})")

        ahead = data.get('ahead')
        wait_label = format_wait_estimate(ahead, data.get('wait_minutes'))
        try:
            ahead_int = int(ahead)
        except (TypeError, ValueError):
            ahead_int = None

        if ahead_int is not None:
            if ahead_int > 0:
                base = f"Перед вами: {ahead_int} чел."
            else:
                base = "Вы следующий в очереди"
            if wait_label:
                base += f" • ≈ {wait_label}"
            lines.append(f"⏱ {base}")

        office = data.get('office')
        if office and office != '—':
            lines.append(f"🏢 Кабинет: <b>{office}</b>")

        await message.answer("\n".join(lines))
    else:
        await message.answer("😕 Вы не найдены в очереди.")

@dp.message(lambda msg: msg.text in {"ℹ️ Очереди", "/queues"})
async def queue_overview(message: types.Message):
    snapshot = get_queue_snapshot()
    if not snapshot:
        await message.answer("⚠️ Очереди ещё не настроены администратором.")
        return

    lines = ["📊 <b>Загруженность очередей</b>"]
    for row in snapshot:
        letter = row.get('letter') or '—'
        waiting = int(row.get('waiting') or 0)
        called = int(row.get('called') or 0)
        lines.append(
            f"{letter} · <b>{row['name']}</b> — ожидание: {waiting} чел., вызвано: {called}"
        )

    await message.answer("\n".join(lines))

@dp.message(lambda msg: msg.text == "/code")
async def show_code(message: types.Message):
    data = await get_user_info(message.chat.id)
    if data:
        await message.answer(f"📌 Ваш номер: <b>{data['full_code']}</b>")
    else:
        await message.answer("❌ Вы не привязаны к очереди.")

@dp.message(lambda msg: msg.text == "/me")
async def who_am_i(message: types.Message):
    data = await get_user_info(message.chat.id)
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
async def notify_client(user_id, telegram_id, full_code, office):
    msg = (
        f"🔔 <b>{full_code}</b>, вас вызвали!\n"
        f"🏢 Кабинет: <b>{office}</b>\n"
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
                # Уведомления о вызове, перемещении и возврате
                cursor.execute("""
                    SELECT q.id, q.full_code, q.telegram_id, q.status,
                        COALESCE(u.office, 'Не указан') AS office,
                        COALESCE(qq.name, 'Очередь') AS queue_name,
                        COALESCE(q.queue_letter, '—') AS queue_letter
                    FROM queue_users q
                    LEFT JOIN users u ON q.called_by_worker = u.id
                    LEFT JOIN queues qq ON qq.id = q.queue_id
                    WHERE q.status IN ('notified', 'moved', 'returned') AND q.telegram_id IS NOT NULL
                """)
                clients = cursor.fetchall()

                # Уведомление о долгом ожидании — только тем, кому ещё не отправляли
                cursor.execute("""
                    SELECT id, telegram_id, full_code, TIMESTAMPDIFF(MINUTE, joined_at, NOW()) AS wait_time
                    FROM queue_users
                    WHERE status = 'waiting' AND telegram_id IS NOT NULL AND notified_waiting = 0
                """)
                waiting_clients = cursor.fetchall()

                for client in waiting_clients:
                    if client['wait_time'] > 30:
                        try:
                            await bot.send_message(client['telegram_id'],
                                f"⏰ Вы уже {client['wait_time']} минут в очереди.\nПожалуйста, оставайтесь на связи.")
                            logging.info(f"⏰ Уведомление о долгом ожидании отправлено: {client['telegram_id']}")

                            # 💾 Помечаем как уведомлённого
                            cursor.execute("UPDATE queue_users SET notified_waiting = 1 WHERE id = %s", (client['id'],))
                            conn.commit()
                        except Exception as e:
                            logging.warning(f"⚠️ Ошибка отправки уведомления: {e}")

                for client in clients:
                    try:
                        queue_line = ''
                        if client.get('queue_name'):
                            queue_line = f"🗂 Очередь: <b>{client['queue_name']}</b> ({client['queue_letter']})\\n"

                        if client["status"] == "notified":
                            msg = (
                                f"🔔 <b>{client['full_code']}</b>, вас вызвали!\\n"
                                + queue_line +
                                f"🏢 Кабинет: <b>{client['office']}</b>\\n"
                            )
                            new_status = 'called'

                        elif client["status"] == "moved":
                            msg = (
                                f"🔁 Вы были перемещены в другую очередь.\\n"
                                f"Новая очередь: <b>{client['queue_name']}</b> ({client['queue_letter']})\\n"
                                f"Ваш номер: <b>{client['full_code']}</b>\\n"
                                f"Ожидайте вызова."
                            )
                            new_status = 'waiting'

                        elif client["status"] == "returned":
                            msg = (
                                f"↩️ <b>{client['full_code']}</b>, вы были возвращены в очередь.\\n"
                                + queue_line +
                                f"Ожидайте вызова."
                            )
                            new_status = 'waiting'

                        else:
                            continue

                        await bot.send_message(client["telegram_id"], msg)
                        logging.info(f"✅ Уведомление отправлено: {client['telegram_id']}")

                        # Обновляем статус и сбрасываем notified_waiting
                        cursor.execute(
                            "UPDATE queue_users SET status = %s, joined_at = NOW() WHERE id = %s",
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
                       COALESCE(u.office, 'Не указан') AS office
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
