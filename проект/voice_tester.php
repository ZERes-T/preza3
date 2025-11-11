<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Расширенный тест русских голосов</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 600px;
            margin: 20px auto;
            padding: 20px;
            background: #121212;
            color: #fff;
        }
        select, textarea, button, input {
            width: 100%;
            padding: 10px;
            margin: 10px 0;
            font-size: 16px;
        }
        textarea {
            height: 100px;
        }
        button {
            background: #1e88e5;
            color: white;
            border: none;
            cursor: pointer;
        }
        button:hover {
            background: #1565c0;
        }
    </style>
</head>
<body>

    <h1>Выбор и тест русских голосов</h1>

    <label for="voiceSelect">Выберите голос:</label>
    <select id="voiceSelect"></select>

    <label for="textInput">Введите текст:</label>
    <textarea id="textInput">Привет! Это тест озвучки.</textarea>

    <label for="rate">Скорость (1 = нормально):</label>
    <input type="range" id="rate" min="0.5" max="2" step="0.1" value="1">

    <label for="pitch">Высота голоса (1 = стандарт):</label>
    <input type="range" id="pitch" min="0.5" max="2" step="0.1" value="1">

    <label for="volume">Громкость (1 = стандарт):</label>
    <input type="range" id="volume" min="0" max="1" step="0.1" value="1">

    <button onclick="speakText()">Прослушать</button>

    <script>
        const synth = window.speechSynthesis;
        const voiceSelect = document.getElementById('voiceSelect');
        let voices = [];

        function loadVoices() {
            voices = synth.getVoices().filter(voice => 
                voice.lang.startsWith('ru') || voice.name.toLowerCase().includes('russian') || 
                voice.name.toLowerCase().includes('milena') || voice.name.toLowerCase().includes('pavel')
            );

            voiceSelect.innerHTML = '';

            if (voices.length === 0) {
                voiceSelect.innerHTML = '<option disabled>Нет доступных русских голосов</option>';
            } else {
                voices.forEach((voice, index) => {
                    let option = document.createElement('option');
                    option.value = index;
                    option.textContent = `${voice.name} (${voice.lang})`;
                    voiceSelect.appendChild(option);
                });
            }
        }

        function speakText() {
            let text = document.getElementById('textInput').value;
            if (text.trim() === '') return alert("Введите текст для озвучки!");
            if (voices.length === 0) return alert("Нет доступных русских голосов!");

            let utterance = new SpeechSynthesisUtterance(text);
            let selectedVoice = voices[voiceSelect.value];
            if (selectedVoice) utterance.voice = selectedVoice;

            utterance.rate = document.getElementById('rate').value;
            utterance.pitch = document.getElementById('pitch').value;
            utterance.volume = document.getElementById('volume').value;

            synth.speak(utterance);
        }
        
        function logRuVoices() {
            const voices = speechSynthesis.getVoices();
            const ruVoices = voices.filter(v => v.lang.toLowerCase() === 'ru-ru');

            if (ruVoices.length === 0) {
                console.warn("⏳ Голоса ещё не загружены. Пробую снова через 500 мс...");
                setTimeout(logRuVoices, 500); // повторить позже, если голоса ещё не загружены
                return;
            }

            console.log("📢 Найдены голоса ru-RU:");
            ruVoices.forEach((voice, index) => {
                console.log(`${index + 1}. ${voice.name} (${voice.lang})`, voice);
            });
        }

        // Запускаем при загрузке
        if (typeof speechSynthesis !== "undefined") {
            speechSynthesis.onvoiceschanged = logRuVoices;
            logRuVoices(); // на случай, если уже загружены
        }

        window.speechSynthesis.onvoiceschanged = loadVoices;
        loadVoices();
    </script>
    
</body>
</html>
