<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Bot — Битрикс24</title>
    <script src="//api.bitrix24.com/api/v1/"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f5f5; padding: 16px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
        .header h2 { font-size: 18px; color: #333; }
        .badge { padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 500; }
        .badge-green { background: #D1FAE5; color: #065F46; }
        .badge-gray { background: #F3F4F6; color: #6B7280; }
        .card { background: #fff; border-radius: 10px; padding: 16px; box-shadow: 0 1px 4px rgba(0,0,0,0.06); margin-bottom: 12px; }
        .bot-header { display: flex; justify-content: space-between; align-items: center; }
        .bot-name { font-size: 15px; font-weight: 600; color: #333; }
        .bot-model { font-size: 12px; color: #999; }
        .bot-prompt { font-size: 12px; color: #888; margin-top: 6px; }
        .btn { padding: 8px 16px; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; }
        .btn-primary { background: #4F46E5; color: #fff; }
        .btn-primary:hover { background: #4338CA; }
        .btn-danger { background: #FEE2E2; color: #DC2626; }
        .btn-danger:hover { background: #FECACA; }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .status { margin-top: 8px; padding: 8px; background: #F9FAFB; border-radius: 6px; font-size: 12px; color: #666; }
        .alert { padding: 12px; border-radius: 8px; margin-bottom: 12px; font-size: 13px; }
        .alert-success { background: #D1FAE5; color: #065F46; }
        .alert-error { background: #FEE2E2; color: #DC2626; }
        .empty { text-align: center; padding: 40px; color: #999; }
        .connector-info { margin-top: 8px; padding: 8px 12px; background: #EEF2FF; border-radius: 6px; font-size: 12px; color: #4F46E5; }
    </style>
</head>
<body>
    <div class="header">
        <h2>🤖 AI Bot</h2>
        <span class="badge badge-green">{{ $domain }}</span>
    </div>

    <div id="alerts"></div>

    @if($bots->isEmpty())
        <div class="card empty">
            <p>У вас пока нет ботов.</p>
            <p style="margin-top:8px;">Создайте бота в <a href="{{ route('bots.create') }}" target="_blank">панели управления</a></p>
        </div>
    @else
        @foreach($bots as $bot)
            @php
                $bxChannel = $bot->channels->where('type', 'bitrix24')->first();
                $isRegistered = $bxChannel && $bxChannel->is_active;
            @endphp
            <div class="card" id="bot-{{ $bot->id }}">
                <div class="bot-header">
                    <div>
                        <div class="bot-name">{{ $bot->name }}</div>
                        <div class="bot-model">{{ $bot->model }}</div>
                    </div>
                    <span class="badge {{ $isRegistered ? 'badge-green' : 'badge-gray' }}">
                        {{ $isRegistered ? 'Подключён' : 'Не подключён' }}
                    </span>
                </div>

                @if($bot->system_prompt)
                    <div class="bot-prompt">{{ Str::limit($bot->system_prompt, 100) }}</div>
                @endif

                <div style="margin-top: 12px;">
                    @if($isRegistered)
                        <div class="connector-info">
                            Коннектор: <strong>{{ $bxChannel->credentials['connector_id'] ?? '' }}</strong>
                            <br>Подключите его к открытой линии в Контакт-центре Битрикс24
                        </div>
                        <button class="btn btn-danger" style="margin-top:8px;" onclick="unregisterConnector({{ $bot->id }})" id="unreg-btn-{{ $bot->id }}">
                            Удалить коннектор
                        </button>
                    @else
                        <button class="btn btn-primary" onclick="registerConnector({{ $bot->id }})" id="reg-btn-{{ $bot->id }}">
                            Зарегистрировать коннектор
                        </button>
                    @endif
                </div>
            </div>
        @endforeach
    @endif

    <script>
        const DOMAIN = '{{ $domain }}';
        const AUTH_ID = '{{ $authId }}';
        const BASE_URL = '{{ url("/bitrix24") }}';

        function showAlert(type, message) {
            const div = document.getElementById('alerts');
            div.innerHTML = '<div class="alert alert-' + type + '">' + message + '</div>';
            setTimeout(() => div.innerHTML = '', 5000);
        }

        async function registerConnector(botId) {
            const btn = document.getElementById('reg-btn-' + botId);
            btn.disabled = true;
            btn.textContent = 'Регистрация...';

            try {
                const res = await fetch(BASE_URL + '/register-connector', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({
                        bot_id: botId,
                        domain: DOMAIN,
                        auth_id: AUTH_ID,
                    })
                });

                const data = await res.json();
                console.log('Register result:', data);

                if (data.success) {
                    showAlert('success', 'Коннектор "' + data.connector_id + '" зарегистрирован! Теперь подключите его к открытой линии в Контакт-центре → Битрикс24.');
                    setTimeout(() => location.reload(), 2000);
                } else {
                    showAlert('error', 'Ошибка: ' + (data.error || JSON.stringify(data)));
                    btn.disabled = false;
                    btn.textContent = 'Зарегистрировать коннектор';
                }
            } catch (e) {
                showAlert('error', 'Ошибка сети: ' + e.message);
                btn.disabled = false;
                btn.textContent = 'Зарегистрировать коннектор';
            }
        }

        async function unregisterConnector(botId) {
            if (!confirm('Удалить коннектор?')) return;

            const btn = document.getElementById('unreg-btn-' + botId);
            btn.disabled = true;

            try {
                const res = await fetch(BASE_URL + '/unregister-connector', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({
                        bot_id: botId,
                        domain: DOMAIN,
                        auth_id: AUTH_ID,
                    })
                });

                const data = await res.json();

                if (data.success) {
                    showAlert('success', 'Коннектор удалён');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showAlert('error', 'Ошибка: ' + (data.error || ''));
                    btn.disabled = false;
                }
            } catch (e) {
                showAlert('error', 'Ошибка: ' + e.message);
                btn.disabled = false;
            }
        }

        BX24.init(function() {
            BX24.installFinish();
            BX24.fitWindow();
        });
    </script>
</body>
</html>