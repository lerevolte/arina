<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Подключение к AI Bot</title>
    <script src="//api.bitrix24.com/api/v1/"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f5f5; padding: 20px; }
        .container { max-width: 420px; margin: 0 auto; }
        .card { background: #fff; border-radius: 12px; padding: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); margin-bottom: 16px; }
        h2 { font-size: 20px; margin-bottom: 8px; color: #333; }
        p { font-size: 14px; color: #666; margin-bottom: 16px; }
        .tabs { display: flex; border-bottom: 2px solid #eee; margin-bottom: 16px; }
        .tab { flex: 1; padding: 10px; text-align: center; cursor: pointer; font-size: 14px; font-weight: 500; color: #999; border-bottom: 2px solid transparent; margin-bottom: -2px; }
        .tab.active { color: #4F46E5; border-bottom-color: #4F46E5; }
        .form-group { margin-bottom: 12px; }
        label { display: block; font-size: 13px; font-weight: 500; color: #555; margin-bottom: 4px; }
        input[type="text"], input[type="email"], input[type="password"] { width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px; }
        input:focus { outline: none; border-color: #4F46E5; box-shadow: 0 0 0 2px rgba(79,70,229,0.15); }
        .btn { width: 100%; padding: 12px; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; }
        .btn-primary { background: #4F46E5; color: #fff; }
        .btn-primary:hover { background: #4338CA; }
        .error { background: #FEF2F2; color: #DC2626; padding: 10px; border-radius: 8px; font-size: 13px; margin-bottom: 12px; }
        .domain-badge { background: #EEF2FF; color: #4F46E5; padding: 4px 10px; border-radius: 6px; font-size: 12px; display: inline-block; margin-bottom: 12px; }
        .panel { display: none; }
        .panel.active { display: block; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <h2>🤖 AI Bot</h2>
            <p>Подключите AI-ботов к вашему Битрикс24</p>
            <div class="domain-badge">{{ $domain }}</div>

            @if($errors->any())
                <div class="error">
                    @foreach($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <div class="tabs">
                <div class="tab active" onclick="showTab('login')">Вход</div>
                <div class="tab" onclick="showTab('register')">Регистрация</div>
            </div>

            <!-- Логин -->
            <div class="panel active" id="panel-login">
                <form method="POST" action="{{ route('bitrix24.login') }}">
                    <input type="hidden" name="_token" value="{{ csrf_token() }}">
                    <input type="hidden" name="install_data" value="{{ $installData }}">

                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="{{ old('email') }}" required>
                    </div>
                    <div class="form-group">
                        <label>Пароль</label>
                        <input type="password" name="password" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Войти</button>
                </form>
            </div>

            <!-- Регистрация -->
            <div class="panel" id="panel-register">
                <form method="POST" action="{{ route('bitrix24.register') }}">
                    <input type="hidden" name="_token" value="{{ csrf_token() }}">
                    <input type="hidden" name="install_data" value="{{ $installData }}">

                    <div class="form-group">
                        <label>Имя</label>
                        <input type="text" name="name" value="{{ old('name') }}" required>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="{{ old('email') }}" required>
                    </div>
                    <div class="form-group">
                        <label>Пароль</label>
                        <input type="password" name="password" required>
                    </div>
                    <div class="form-group">
                        <label>Подтвердите пароль</label>
                        <input type="password" name="password_confirmation" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Зарегистрироваться</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function showTab(tab) {
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.panel').forEach(p => p.classList.remove('active'));
            document.querySelector('#panel-' + tab).classList.add('active');
            event.target.classList.add('active');
        }
    </script>
</body>
</html>