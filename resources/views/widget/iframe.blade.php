<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $bot->name }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; height: 100vh; display: flex; flex-direction: column; background: #fff; }

        .header { background: {{ $bot->settings['widget_color'] ?? '#4F46E5' }}; color: #fff; padding: 16px; display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
        .header-dot { width: 10px; height: 10px; background: #34D399; border-radius: 50%; }
        .header-name { font-size: 15px; font-weight: 600; }
        .header-status { font-size: 12px; opacity: 0.8; }

        .messages { flex: 1; overflow-y: auto; padding: 16px; display: flex; flex-direction: column; gap: 8px; }
        .msg { max-width: 80%; padding: 10px 14px; border-radius: 12px; font-size: 14px; line-height: 1.5; word-wrap: break-word; }
        .msg-user { background: {{ $bot->settings['widget_color'] ?? '#4F46E5' }}; color: #fff; align-self: flex-end; border-bottom-right-radius: 4px; }
        .msg-assistant, .msg-operator { background: #F3F4F6; color: #1F2937; align-self: flex-start; border-bottom-left-radius: 4px; }
        .msg-typing { background: #F3F4F6; color: #9CA3AF; align-self: flex-start; border-bottom-left-radius: 4px; }

        .msg-file { margin-top: 6px; }
        .msg-file a { color: inherit; text-decoration: underline; font-size: 13px; }
        .msg-file img { max-width: 100%; border-radius: 8px; margin-top: 4px; cursor: pointer; }
        .msg-file-doc { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; background: rgba(0,0,0,0.05); border-radius: 8px; font-size: 13px; margin-top: 4px; }
        .msg-file-doc a { color: inherit; }

        .input-area { border-top: 1px solid #E5E7EB; padding: 12px; display: flex; gap: 8px; flex-shrink: 0; align-items: center; }
        .input-area input[type="text"] { flex: 1; border: 1px solid #D1D5DB; border-radius: 8px; padding: 10px 12px; font-size: 14px; outline: none; }
        .input-area input[type="text"]:focus { border-color: {{ $bot->settings['widget_color'] ?? '#4F46E5' }}; box-shadow: 0 0 0 2px {{ $bot->settings['widget_color'] ?? '#4F46E5' }}33; }
        .input-area button { background: {{ $bot->settings['widget_color'] ?? '#4F46E5' }}; color: #fff; border: none; border-radius: 8px; padding: 10px 16px; cursor: pointer; font-size: 14px; font-weight: 500; }
        .input-area button:disabled { opacity: 0.5; cursor: not-allowed; }
        .input-area button:hover:not(:disabled) { opacity: 0.9; }
        .attach-btn { background: none; border: none; cursor: pointer; font-size: 20px; padding: 4px 8px; color: #6B7280; }
        .attach-btn:hover { color: #374151; }

        .file-preview { padding: 4px 12px; font-size: 12px; color: #6B7280; display: flex; align-items: center; gap: 6px; }
        .file-preview .remove { cursor: pointer; color: #EF4444; font-weight: bold; }

        .powered { text-align: center; padding: 6px; font-size: 11px; color: #9CA3AF; flex-shrink: 0; }
        .powered a { color: #9CA3AF; text-decoration: none; }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-dot"></div>
        <div>
            <div class="header-name">{{ $bot->name }}</div>
            <div class="header-status">Онлайн</div>
        </div>
    </div>

    <div class="messages" id="messages"></div>

    <div class="file-preview" id="file-preview" style="display:none;">
        📎 <span id="file-name"></span>
        <span class="remove" onclick="clearFile()">✕</span>
    </div>

    <div class="input-area">
        <label class="attach-btn" title="Прикрепить файл">
            📎
            <input type="file" id="file-input" style="display:none;" onchange="onFileSelected()">
        </label>
        <input type="text" id="input" placeholder="Введите сообщение..." autocomplete="off">
        <button id="send-btn" onclick="sendMessage()">→</button>
    </div>

    <div class="powered">Работает на <a href="#">AI Bot</a></div>

    <script>
        const API_BASE = '{{ url("/api/chat/" . $bot->uuid) }}';
        const STORAGE_KEY = 'cbot_session_{{ $bot->uuid }}';
        let sessionId = localStorage.getItem(STORAGE_KEY);
        const messagesEl = document.getElementById('messages');
        const inputEl = document.getElementById('input');
        const sendBtnEl = document.getElementById('send-btn');
        const fileInputEl = document.getElementById('file-input');
        const filePreviewEl = document.getElementById('file-preview');
        const fileNameEl = document.getElementById('file-name');
        let selectedFile = null;

        function addMessage(role, content, files, fromPoll) {
            if (fromPoll && role === 'user') return null;

            const div = document.createElement('div');
            div.className = 'msg msg-' + role;

            let html = content ? content.replace(/\n/g, '<br>') : '';

            // Отображение файлов
            if (files && files.length > 0) {
                files.forEach(function(f) {
                    const name = f.name || 'файл';
                    const link = f.link || f.downloadLink || f.url || '';
                    const mime = f.mime || '';

                    if (mime.startsWith('image/') && link) {
                        html += '<div class="msg-file"><a href="' + link + '" target="_blank"><img src="' + link + '" alt="' + name + '"></a></div>';
                    } else if (link) {
                        html += '<div class="msg-file"><div class="msg-file-doc">📎 <a href="' + link + '" target="_blank">' + name + '</a></div></div>';
                    }
                });
            }

            // Проверяем ссылки на файлы в тексте (из Битрикс)
            if (content && !files?.length) {
                html = html.replace(/(https?:\/\/[^\s<]+\.(jpg|jpeg|png|gif|webp)(\?[^\s<]*)?)/gi, function(url) {
                    return '<div class="msg-file"><a href="' + url + '" target="_blank"><img src="' + url + '"></a></div>';
                });
            }

            div.innerHTML = html || '(пустое сообщение)';
            messagesEl.appendChild(div);
            messagesEl.scrollTop = messagesEl.scrollHeight;
            return div;
        }

        function onFileSelected() {
            selectedFile = fileInputEl.files[0];
            if (selectedFile) {
                fileNameEl.textContent = selectedFile.name;
                filePreviewEl.style.display = 'flex';
            }
        }

        function clearFile() {
            selectedFile = null;
            fileInputEl.value = '';
            filePreviewEl.style.display = 'none';
        }

        async function initChat() {
            try {
                const res = await fetch(API_BASE + '/start', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ session_id: sessionId })
                });
                const data = await res.json();
                sessionId = data.session_id;
                localStorage.setItem(STORAGE_KEY, sessionId);

                if (data.messages) {
                    data.messages.forEach(function(m) { addMessage(m.role, m.content, m.files); });
                }
                return data;
            } catch (e) {
                addMessage('assistant', 'Не удалось подключиться. Попробуйте позже.');
            }
        }

        async function sendMessage() {
            const text = inputEl.value.trim();
            const file = selectedFile;

            if (!text && !file) return;

            inputEl.value = '';
            sendBtnEl.disabled = true;

            if (text) addMessage('user', text);
            if (file && !text) addMessage('user', '📎 ' + file.name);
            clearFile();

            const typing = addMessage('typing', '●●●');

            try {
                let res;

                if (file) {
                    // Отправка с файлом через FormData
                    const formData = new FormData();
                    formData.append('session_id', sessionId);
                    formData.append('message', text || '📎 ' + file.name);
                    formData.append('file', file);

                    res = await fetch(API_BASE + '/message', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json' },
                        body: formData
                    });
                } else {
                    res = await fetch(API_BASE + '/message', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                        body: JSON.stringify({ session_id: sessionId, message: text })
                    });
                }

                if (typing) typing.remove();

                if (res.ok) {
                    const data = await res.json();
                    if (data.role !== 'user') {
                        addMessage(data.role, data.content, data.files);
                    }
                } else {
                    addMessage('assistant', 'Произошла ошибка. Попробуйте ещё раз.');
                }
            } catch (e) {
                if (typing) typing.remove();
                addMessage('assistant', 'Ошибка соединения.');
            }

            sendBtnEl.disabled = false;
            inputEl.focus();
        }

        inputEl.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });

        let lastPollTime = new Date().toISOString();
        let pollInterval = null;

        async function pollMessages() {
            if (!sessionId) return;
            try {
                const res = await fetch(API_BASE + '/poll?session_id=' + encodeURIComponent(sessionId) + '&after=' + encodeURIComponent(lastPollTime));
                if (res.ok) {
                    const data = await res.json();
                    if (data.messages && data.messages.length > 0) {
                        data.messages.forEach(function(m) {
                            addMessage(m.role === 'operator' ? 'operator' : 'assistant', m.content, m.files, true);
                            lastPollTime = m.created_at;
                        });
                    }
                }
            } catch (e) {}
        }

        function startPolling() {
            if (pollInterval) clearInterval(pollInterval);
            pollInterval = setInterval(pollMessages, 3000);
        }

        initChat().then(function() {
            lastPollTime = new Date().toISOString();
            startPolling();
        });
    </script>
</body>
</html>