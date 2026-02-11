<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Тест чата: {{ $bot->name }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
                <!-- Чат -->
                <div id="chat-messages" class="h-96 overflow-y-auto p-6 space-y-4">
                    <p class="text-gray-400 text-center text-sm">Загрузка...</p>
                </div>

                <!-- Ввод -->
                <div class="border-t p-4">
                    <form id="chat-form" class="flex space-x-3">
                        <input type="text" id="message-input" placeholder="Введите сообщение..." class="flex-1 border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500" autocomplete="off">
                        <button type="submit" id="send-btn" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 transition disabled:opacity-50">
                            Отправить
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        const BOT_UUID = '{{ $bot->uuid }}';
        const API_BASE = '/api/chat/' + BOT_UUID;
        let sessionId = localStorage.getItem('chat_session_' + BOT_UUID);
        const messagesDiv = document.getElementById('chat-messages');
        const form = document.getElementById('chat-form');
        const input = document.getElementById('message-input');
        const sendBtn = document.getElementById('send-btn');

        function renderMessage(msg) {
            const div = document.createElement('div');
            div.className = msg.role === 'user' ? 'flex justify-end' : 'flex justify-start';

            const bubble = document.createElement('div');
            bubble.className = msg.role === 'user'
                ? 'bg-indigo-600 text-white rounded-lg px-4 py-2 max-w-xs lg:max-w-md'
                : 'bg-gray-100 text-gray-900 rounded-lg px-4 py-2 max-w-xs lg:max-w-md';

            bubble.innerHTML = msg.content.replace(/\n/g, '<br>');
            div.appendChild(bubble);
            messagesDiv.appendChild(div);
            messagesDiv.scrollTop = messagesDiv.scrollHeight;
        }

        async function startChat() {
            try {
                const body = {};
                if (sessionId) {
                    body.session_id = sessionId;
                }

                const res = await fetch(API_BASE + '/start', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                    body: JSON.stringify(body),
                });
                const data = await res.json();
                sessionId = data.session_id;
                localStorage.setItem('chat_session_' + BOT_UUID, sessionId);

                messagesDiv.innerHTML = '';
                if (data.messages && data.messages.length) {
                    data.messages.forEach(renderMessage);
                } else {
                    messagesDiv.innerHTML = '<p class="text-gray-400 text-center text-sm">Начните диалог!</p>';
                }
            } catch (e) {
                messagesDiv.innerHTML = '<p class="text-red-500 text-center text-sm">Ошибка подключения</p>';
            }
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const text = input.value.trim();
            if (!text) return;

            input.value = '';
            sendBtn.disabled = true;

            renderMessage({ role: 'user', content: text });

            const typing = document.createElement('div');
            typing.className = 'flex justify-start';
            typing.id = 'typing';
            typing.innerHTML = '<div class="bg-gray-100 text-gray-500 rounded-lg px-4 py-2 animate-pulse">Печатает...</div>';
            messagesDiv.appendChild(typing);
            messagesDiv.scrollTop = messagesDiv.scrollHeight;

            try {
                const res = await fetch(API_BASE + '/message', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                    body: JSON.stringify({ session_id: sessionId, message: text }),
                });

                document.getElementById('typing')?.remove();

                if (!res.ok) {
                    const err = await res.json();
                    renderMessage({ role: 'assistant', content: 'Ошибка: ' + (err.message || res.status) });
                } else {
                    const data = await res.json();
                    renderMessage(data);
                }
            } catch (e) {
                document.getElementById('typing')?.remove();
                renderMessage({ role: 'assistant', content: 'Ошибка соединения.' });
            }

            sendBtn.disabled = false;
            input.focus();
        });

        startChat();
    </script>
</x-app-layout>