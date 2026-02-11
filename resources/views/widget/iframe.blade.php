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

        .input-area { border-top: 1px solid #E5E7EB; padding: 12px; display: flex; gap: 8px; flex-shrink: 0; }
        .input-area input { flex: 1; border: 1px solid #D1D5DB; border-radius: 8px; padding: 10px 12px; font-size: 14px; outline: none; }
        .input-area input:focus { border-color: {{ $bot->settings['widget_color'] ?? '#4F46E5' }}; box-shadow: 0 0 0 2px {{ $bot->settings['widget_color'] ?? '#4F46E5' }}33; }
        .input-area button { background: {{ $bot->settings['widget_color'] ?? '#4F46E5' }}; color: #fff; border: none; border-radius: 8px; padding: 10px 16px; cursor: pointer; font-size: 14px; font-weight: 500; }
        .input-area button:disabled { opacity: 0.5; cursor: not-allowed; }
        .input-area button:hover:not(:disabled) { opacity: 0.9; }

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

    <div class="input-area">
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

        function addMessage(role, content) {
            const div = document.createElement('div');
            div.className = 'msg msg-' + role;
            div.innerHTML = content.replace(/\n/g, '<br>');
            messagesEl.appendChild(div);
            messagesEl.scrollTop = messagesEl.scrollHeight;
            return div;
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
                    data.messages.forEach(function(m) { addMessage(m.role, m.content); });
                }
                return data;
            } catch (e) {
                addMessage('assistant', 'Не удалось подключиться. Попробуйте позже.');
            }
        }

        async function sendMessage() {
            const text = inputEl.value.trim();
            if (!text) return;

            inputEl.value = '';
            sendBtnEl.disabled = true;

            addMessage('user', text);
            const typing = addMessage('typing', '●●●');

            try {
                const res = await fetch(API_BASE + '/message', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ session_id: sessionId, message: text })
                });

                if (typing) typing.remove();

                if (res.ok) {
                    const data = await res.json();
                    if (data.role !== 'user') {
                        addMessage(data.role, data.content);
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
                            addMessage(m.role === 'operator' ? 'operator' : 'assistant', m.content);
                            lastPollTime = m.created_at;
                        });
                    }
                }
            } catch (e) {
                // ignore poll errors
            }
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