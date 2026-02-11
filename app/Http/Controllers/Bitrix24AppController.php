<?php

namespace App\Http\Controllers;

use App\Models\Bitrix24Connection;
use App\Models\Bot;
use App\Models\Channel;
use App\Services\Bitrix24AppService;
use App\Services\ChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Contracts\Encryption\DecryptException;

class Bitrix24AppController extends Controller
{
    public function __construct(
        private Bitrix24AppService $appService,
        private ChatService $chatService
    ) {}

    /**
     * Установка приложения (первый раз)
     * Битрикс24 шлёт POST с AUTH_ID, DOMAIN и тд
     */
    public function install(Request $request)
    {
        Log::info('Bitrix24 install', $request->all());

        $placement = $request->input('PLACEMENT');

        // Если это активация коннектора — перенаправляем
        if ($placement === 'SETTING_CONNECTOR') {
            return $this->activateConnector($request);
        }

        $domain = $request->input('DOMAIN');
        $authId = $request->input('AUTH_ID');
        $refreshId = $request->input('REFRESH_ID');
        $memberId = $request->input('member_id');

        // Проверяем есть ли уже подключение для этого портала
        $existingConnection = Bitrix24Connection::where('member_id', $memberId)->first();

        if ($existingConnection) {
            $this->appService->updateAuthTokens($existingConnection, $authId, $refreshId);

            return redirect()->route('bitrix24.index', [
                'DOMAIN' => $domain,
                'AUTH_ID' => $authId,
                'member_id' => $memberId,
            ]);
        }

        $installData = Crypt::encrypt([
            'domain' => $domain,
            'auth_id' => $authId,
            'refresh_id' => $refreshId,
            'member_id' => $memberId,
        ]);

        return view('bitrix24.auth', [
            'domain' => $domain,
            'installData' => $installData,
        ]);
    }

    /**
     * Логин через форму в iframe
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'install_data' => 'required|string',
        ]);

        if (!Auth::attempt($request->only('email', 'password'))) {
            return back()->withErrors(['email' => 'Неверный email или пароль']);
        }

        try {
            $data = Crypt::decrypt($request->install_data);
        } catch (DecryptException $e) {
            return back()->withErrors(['error' => 'Ошибка данных установки']);
        }

        $connection = $this->saveConnection(Auth::user(), $data);

        // Регистрируем обработчики событий
        $this->appService->registerEventHandlers($connection);

        return redirect()->route('bitrix24.index', [
            'DOMAIN' => $data['domain'],
            'AUTH_ID' => $data['auth_id'],
            'member_id' => $data['member_id'],
        ]);
    }

    /**
     * Регистрация нового пользователя через форму в iframe
     */
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|min:8|confirmed',
            'install_data' => 'required|string',
        ]);

        try {
            $data = Crypt::decrypt($request->install_data);
        } catch (DecryptException $e) {
            return back()->withErrors(['error' => 'Ошибка данных установки']);
        }

        $user = \App\Models\User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'plan_id' => \App\Models\Plan::where('slug', 'free')->first()?->id,
            'plan_expires_at' => now()->addMonth(),
        ]);

        Auth::login($user);

        $connection = $this->saveConnection($user, $data);
        $this->appService->registerEventHandlers($connection);

        return redirect()->route('bitrix24.index', [
            'DOMAIN' => $data['domain'],
            'AUTH_ID' => $data['auth_id'],
            'member_id' => $data['member_id'],
        ]);
    }

    /**
     * Главная страница приложения (iframe)
     * Битрикс24 открывает это при каждом заходе в приложение
     */
    public function index(Request $request)
    {
        Log::info('Bitrix24 app index', $request->all());

        $placement = $request->input('PLACEMENT');

        // Если это активация коннектора
        if ($placement === 'SETTING_CONNECTOR') {
            return $this->activateConnector($request);
        }

        $domain = $request->input('DOMAIN');
        $authId = $request->input('AUTH_ID');
        $memberId = $request->input('member_id');
        $refreshId = $request->input('REFRESH_ID');

        if (!$domain) {
            return view('bitrix24.error', ['message' => 'Параметр DOMAIN не получен']);
        }

        // Ищем подключение
        $connection = Bitrix24Connection::where('member_id', $memberId)
            ->orWhere('domain', $domain)
            ->first();

        if (!$connection) {
            // Нет подключения — показываем установку
            return $this->install($request);
        }

        // Обновляем токены
        if ($authId) {
            $this->appService->updateAuthTokens($connection, $authId, $refreshId);
        }

        $user = $connection->user;
        $bots = $user->bots()->with(['channels' => function ($q) {
            $q->where('type', 'bitrix24');
        }])->get();

        // Получаем список зарегистрированных коннекторов
        $connectors = [];
        try {
            $connectors = $this->appService->getRegisteredConnectors($connection);
        } catch (\Throwable $e) {
            Log::warning('Failed to get connectors', ['error' => $e->getMessage()]);
        }

        return view('bitrix24.app', [
            'connection' => $connection,
            'user' => $user,
            'bots' => $bots,
            'connectors' => $connectors,
            'domain' => $domain,
            'authId' => $authId,
        ]);
    }

    /**
     * Регистрация коннектора для бота
     */
    public function registerConnector(Request $request)
    {
        $request->validate([
            'bot_id' => 'required',
            'domain' => 'required',
            'auth_id' => 'required',
        ]);

        $connection = Bitrix24Connection::where('domain', $request->domain)->first();
        if (!$connection) {
            return response()->json(['success' => false, 'error' => 'Connection not found'], 404);
        }

        $bot = Bot::find($request->bot_id);
        if (!$bot || $bot->user_id !== $connection->user_id) {
            return response()->json(['success' => false, 'error' => 'Access denied'], 403);
        }

        $this->appService->updateAuthTokens($connection, $request->auth_id);

        $result = $this->appService->registerConnector($connection, $bot);

        return response()->json($result);
    }

    /**
     * Удаление коннектора
     */
    public function unregisterConnector(Request $request)
    {
        $request->validate([
            'bot_id' => 'required',
            'domain' => 'required',
            'auth_id' => 'required',
        ]);

        $connection = Bitrix24Connection::where('domain', $request->domain)->first();
        if (!$connection) {
            return response()->json(['success' => false, 'error' => 'Connection not found'], 404);
        }

        $bot = Bot::find($request->bot_id);
        if (!$bot || $bot->user_id !== $connection->user_id) {
            return response()->json(['success' => false, 'error' => 'Access denied'], 403);
        }

        $this->appService->updateAuthTokens($connection, $request->auth_id);

        // Получаем line_id из канала
        $channel = $bot->channels()->where('type', 'bitrix24')->first();
        $lineId = (int) ($channel->credentials['line_id'] ?? 0);

        $result = $this->appService->unregisterConnector($connection, $bot, $lineId);

        return response()->json($result);
    }

    /**
     * Активация коннектора (PLACEMENT_HANDLER)
     * Битрикс вызывает когда пользователь подключает коннектор к открытой линии
     */
    public function activateConnector(Request $request)
    {
        Log::info('Activate connector', $request->all());

        $placementOptions = json_decode($request->input('PLACEMENT_OPTIONS', '{}'), true);
        $domain = $request->input('DOMAIN');
        $authId = $request->input('AUTH_ID');
        $refreshId = $request->input('REFRESH_ID');

        $lineId = intval($placementOptions['LINE'] ?? 0);
        $connectorId = $placementOptions['CONNECTOR'] ?? '';

        $parts = explode('_', $connectorId);
        $botId = $parts[1] ?? null;

        $bot = Bot::find($botId);
        $connection = Bitrix24Connection::where('domain', $domain)->first();

        if (!$bot || !$connection) {
            return response('
                <!DOCTYPE html>
                <html><head><script src="//api.bitrix24.com/api/v1/"></script></head>
                <body><div style="padding:20px;text-align:center;color:red;">Бот или подключение не найдено</div></body></html>
            ');
        }

        $this->appService->updateAuthTokens($connection, $authId, $refreshId);

        // ВАЖНО: Активируем коннектор для линии
        $result = ['success' => true];
        if ($lineId) {
            $result = $this->appService->activateConnector($connection, $bot, $lineId, true);
        }

        // Сохраняем LINE ID в канал
        if ($lineId) {
            $channel = $bot->channels()->where('type', 'bitrix24')->first();
            if ($channel) {
                $creds = $channel->credentials;
                $creds['line_id'] = $lineId;
                $channel->credentials = $creds;
                $channel->save();

                Log::info('Saved line_id to channel', ['line_id' => $lineId, 'channel_id' => $channel->id]);

                $imbotId = (int) ($creds['imbot_id'] ?? 0);
                if ($imbotId) {
                    $this->appService->assignBotToLine($connection, $imbotId, $lineId);
                }
            }
        }

        $success = $result['success'] ?? false;
        $error = $result['error'] ?? '';

        Log::info('Activate connector response', ['success' => $success, 'error' => $error]);

        return response('
            <!DOCTYPE html>
            <html>
            <head>
                <script src="//api.bitrix24.com/api/v1/"></script>
            </head>
            <body>
                <div style="padding:20px;text-align:center;">
                    ' . ($success
                        ? '<h3 style="color:green;">✅ Коннектор активирован для линии #' . $lineId . '</h3>'
                        : '<h3 style="color:red;">❌ Ошибка: ' . htmlspecialchars($error) . '</h3>')
                    . '
                </div>
                <script>
                    BX24.init(function(){
                        BX24.placement.call("setStatus", {status: true}, function(result){
                            console.log("setStatus result:", result);
                        });
                    });
                </script>
            </body>
            </html>
        ');
    }

    /**
     * Обработчик событий от Битрикс24
     */
    public function eventHandler(Request $request)
    {
        // Логируем ВСЁ что приходит
        Log::info('>>> BITRIX EVENT RAW <<<', [
            'event' => $request->input('event'),
            'connector' => $request->input('data.CONNECTOR'),
            'messages_count' => count($request->input('data.MESSAGES', [])),
            'all_keys' => array_keys($request->input('data', [])),
        ]);

        $event = $request->input('event');
        $data = $request->input('data', []);
        $auth = $request->input('auth', []);

        $domain = $auth['domain'] ?? null;
        if (!$domain) {
            return response('OK');
        }

        $connection = Bitrix24Connection::where('domain', $domain)->first();
        if (!$connection) {
            return response('OK');
        }

        if (!empty($auth['access_token'])) {
            $this->appService->updateAuthTokens($connection, $auth['access_token'], $auth['refresh_token'] ?? null);
        }

        switch ($event) {
            case 'ONIMCONNECTORMESSAGEADD':
                $this->handleConnectorMessage($connection, $data);
                break;
            case 'ONIMBOTMESSAGEADD':
                Log::info('Bot message event received', ['data' => $data]);
                break;
        }

        return response('OK');
    }

    /**
     * Обработка входящего сообщения от клиента через коннектор
     */
    private function handleConnectorMessage(Bitrix24Connection $connection, array $data): void
    {
        $messages = $data['MESSAGES'] ?? [];
        $connectorId = $data['CONNECTOR'] ?? '';
        $lineId = (int) ($data['LINE'] ?? 0);

        $parts = explode('_', $connectorId);
        $botId = $parts[1] ?? null;

        $bot = Bot::find($botId);
        if (!$bot) return;

        $bxChannel = $bot->channels()->where('type', 'bitrix24')->where('is_active', true)->first();
        if (!$bxChannel) return;

        if (!$lineId) {
            $lineId = (int) ($bxChannel->credentials['line_id'] ?? 0);
        }

        foreach ($messages as $messageData) {
            $chatId = (string) ($messageData['chat']['id'] ?? '');
            $text = $messageData['message']['text'] ?? '';
            $userId = (string) ($messageData['message']['user_id'] ?? $messageData['user']['id'] ?? '');

            $text = strip_tags(trim($text));
            $text = preg_replace('/\[br\]/i', "\n", $text);
            $text = preg_replace('/\[\/?b\]/i', '', $text);

            // Обработка файлов
            $files = $messageData['message']['files'] ?? [];
            $fileDescriptions = [];
            foreach ($files as $file) {
                $fileName = $file['name'] ?? 'файл';
                $fileLink = $file['link'] ?? $file['downloadLink'] ?? '';
                $mime = $file['mime'] ?? '';

                if (str_starts_with($mime, 'image/')) {
                    $fileDescriptions[] = "📷 [{$fileName}]" . ($fileLink ? "\n{$fileLink}" : '');
                } elseif (str_starts_with($mime, 'video/')) {
                    $fileDescriptions[] = "🎬 [{$fileName}]" . ($fileLink ? "\n{$fileLink}" : '');
                } else {
                    $fileDescriptions[] = "📎 [{$fileName}]" . ($fileLink ? "\n{$fileLink}" : '');
                }
            }

            if ($fileDescriptions) {
                $text = trim($text . "\n" . implode("\n", $fileDescriptions));
            }

            Log::info('Connector message received', [
                'chat_id' => $chatId,
                'user_id' => $userId,
                'text' => mb_substr($text, 0, 50),
                'has_im' => isset($messageData['im']),
                'message_keys' => array_keys($messageData['message'] ?? []),
                'full_message' => $messageData['message'] ?? [],
                'has_files' => isset($messageData['message']['files']),
            ]);

            if (empty($chatId) || empty($text)) {
                // Подтверждаем доставку даже для пустых
                $this->appService->confirmMessageDelivery($connection, $connectorId, $lineId, $messageData);
                continue;
            }

            // Пропускаем системные сообщения
            if (stripos($text, 'Добро пожаловать в Открытую линию') !== false) {
                $this->appService->confirmMessageDelivery($connection, $connectorId, $lineId, $messageData);
                continue;
            }

            if (stripos($text, 'Меня зовут') !== false && stripos($text, 'консультант') !== false) {
                $this->appService->confirmMessageDelivery($connection, $connectorId, $lineId, $messageData);
                continue;
            }

            // Если chat_id начинается с w — это наш виджет-диалог
            if (str_starts_with($chatId, 'w')) {
                $convId = intval(str_replace('w', '', $chatId));
                $conversation = \App\Models\Conversation::find($convId);

                // Подтверждаем доставку ВСЕГДА
                $this->appService->confirmMessageDelivery($connection, $connectorId, $lineId, $messageData);

                if (!$conversation) continue;

                // Пропускаем эхо наших сообщений (клиента и бота)
                $bxUserId = 'u' . $conversation->id;
                if ($userId === $bxUserId) {
                    Log::info('Skipping echo of client message');
                    continue;
                }

                // Проверяем — не наш ли бот
                $imbotId = $bxChannel->credentials['imbot_id'] ?? null;
                if ($imbotId && $userId == $imbotId) {
                    Log::info('Skipping echo of bot message');
                    continue;
                }

                // Проверяем по имени бота
                $userName = $messageData['user']['name'] ?? '';
                if ($userName === $bot->name) {
                    Log::info('Skipping bot message by name');
                    continue;
                }

                // Это ответ оператора — сохраняем
                $existingMsg = $conversation->messages()
                    ->where('content', $text)
                    ->where('role', 'operator')
                    ->where('created_at', '>=', now()->subMinutes(1))
                    ->first();

                if ($existingMsg) {
                    Log::info('Skipping duplicate operator message');
                    continue;
                }

                // Парсим имя оператора из BB-кода
                $operatorName = $userName;
                if (preg_match('/\[b\](.+?):\[\/b\]/', $messageData['message']['text'] ?? '', $matches)) {
                    $operatorName = $matches[1];
                    // Убираем BB-код из текста
                    $text = preg_replace('/\[b\].+?:\[\/b\]\s*\[br\]\s*/', '', $text);
                    $text = trim($text);
                }

                $opMsg = $conversation->messages()->create([
                    'role' => 'operator',
                    'content' => $text,
                    'meta' => [
                        'from_bitrix24' => true,
                        'operator_name' => $operatorName,
                        'bitrix24_files' => $files,
                    ],
                ]);
                if ($conversation->status !== 'operator') {
                    $conversation->update(['status' => 'operator']);
                }

                Log::info('Operator message saved', ['conversation_id' => $conversation->id]);
                // Доставляем сообщение оператора клиенту
                try {
                    app(ChatService::class)->deliverOperatorMessage($conversation, $opMsg);
                } catch (\Throwable $e) {
                    Log::warning('Failed to deliver operator message', ['error' => $e->getMessage()]);
                }
                continue;
            }

            // Обычное сообщение клиента напрямую из Битрикс
            if (!$bot->is_active) continue;

            $channel = $bxChannel;
            if (!$channel) continue;

            try {
                $conversation = $this->chatService->findOrCreateConversation(
                    bot: $bot,
                    channel: $channel,
                    externalChatId: 'bx24_' . $chatId,
                    clientData: [
                        'name' => $userName,
                        'meta' => [
                            'bitrix24_chat_id' => $chatId,
                            'bitrix24_user_id' => $userId,
                        ],
                    ]
                );

                $response = $this->chatService->handleMessage($conversation, $text);

                if ($response->role === 'assistant') {
                    $this->appService->sendConnectorMessage(
                        $connection,
                        $connectorId,
                        $chatId,
                        $response->content,
                        $bot->name,
                        (int) ($channel->credentials['line_id'] ?? 0)
                    );
                }
            } catch (\Throwable $e) {
                Log::error('Bitrix24 direct message error', [
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Подтвердить доставку сообщения
     */
    private function confirmDelivery(Bitrix24Connection $connection, string $connectorId, $lineId, array $messageData): void
    {
        if (!$lineId) return;

        try {
            $messageId = $messageData['message']['id'] ?? null;
            $chatId = $messageData['chat']['id'] ?? null;

            if (!$messageId || !$chatId) return;

            $this->appService->apiCall($connection, 'imconnector.send.status.delivery', [
                'CONNECTOR' => $connectorId,
                'LINE' => (int) $lineId,
                'MESSAGES' => [
                    [
                        'im' => [
                            'chat_id' => $messageData['im']['chat_id'] ?? null,
                            'message_id' => $messageData['im']['message_id'] ?? null,
                        ],
                        'message' => [
                            'id' => [$messageId],
                        ],
                        'chat' => [
                            'id' => $chatId,
                        ],
                    ],
                ],
            ]);

            Log::info('Delivery confirmed', [
                'message_id' => $messageId,
                'chat_id' => $chatId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to confirm delivery', ['error' => $e->getMessage()]);
        }
    }

    private function saveConnection($user, array $data): Bitrix24Connection
    {
        return Bitrix24Connection::updateOrCreate(
            ['member_id' => $data['member_id']],
            [
                'user_id' => $user->id,
                'domain' => $data['domain'],
                'access_token' => $data['auth_id'],
                'refresh_token' => $data['refresh_id'] ?? '',
                'token_expires_at' => now()->addHour(),
            ]
        );
    }

    /**
     * Обработчик сообщений для imbot
     * Битрикс вызывает когда кто-то пишет в чат где есть наш бот
     */
    public function botHandler(Request $request)
    {
        Log::info('>>> BOT HANDLER <<<', $request->all());

        try {
            $data = $request->input('data', $request->all());

            $botId = $data['BOT']['ID'] ?? $data['data']['BOT']['ID'] ?? null;
            $message = $data['MESSAGE'] ?? $data['data']['MESSAGE'] ?? [];
            $user = $data['USER'] ?? $data['data']['USER'] ?? [];
            $dialogId = $data['DIALOG_ID'] ?? $message['DIALOG_ID'] ?? null;
            $chatId = $message['CHAT_ID'] ?? $dialogId ?? null;

            // Пропускаем сообщения от коннекторов (наши собственные)
            if (($user['IS_CONNECTOR'] ?? 'N') === 'Y') {
                Log::info('Skipping connector message in bot handler');
                return response('OK');
            }

            $text = $message['TEXT'] ?? '';
            $text = strip_tags(trim($text));

            if (empty($botId) || empty($text)) {
                return response('OK');
            }

            Log::info('Bot handler message', [
                'bot_id' => $botId,
                'chat_id' => $chatId,
                'dialog_id' => $dialogId,
                'text' => mb_substr($text, 0, 50),
                'user_id' => $user['ID'] ?? null,
                'user_name' => $user['NAME'] ?? null,
            ]);

            // Ищем канал по imbot_id
            $channel = \App\Models\Channel::where('type', 'bitrix24')
                ->where('is_active', true)
                ->get()
                ->first(function ($ch) use ($botId) {
                    return ($ch->credentials['imbot_id'] ?? null) == $botId;
                });

            if (!$channel) {
                Log::warning('Channel not found for imbot', ['imbot_id' => $botId]);
                return response('OK');
            }

            $bot = $channel->bot;
            $connection = Bitrix24Connection::find($channel->credentials['connection_id']);

            if (!$bot || !$connection) {
                return response('OK');
            }

            // Ищем conversation по bx24_real_chat_id
            $conversation = \App\Models\Conversation::where('client_meta->bx24_real_chat_id', (string) $chatId)
                ->orWhere('client_meta->bx24_real_chat_id', $chatId)
                ->first();

            if (!$conversation) {
                Log::info('No conversation found for chat_id, this may be operator message in new context', [
                    'chat_id' => $chatId,
                ]);
                return response('OK');
            }

            // Это сообщение оператора — сохраняем
            $existingMsg = $conversation->messages()
                ->where('content', $text)
                ->where('created_at', '>=', now()->subMinutes(1))
                ->first();

            if ($existingMsg) {
                Log::info('Duplicate message skipped');
                return response('OK');
            }

            $conversation->messages()->create([
                'role' => 'operator',
                'content' => $text,
                'meta' => [
                    'from_bitrix24' => true,
                    'bitrix24_user_id' => $user['ID'] ?? null,
                    'operator_name' => ($user['NAME'] ?? '') . ' ' . ($user['LAST_NAME'] ?? ''),
                ],
            ]);

            // Переключаем в режим оператора — бот перестаёт отвечать
            if ($conversation->status !== 'operator') {
                $conversation->update(['status' => 'operator']);
            }

            Log::info('Operator message saved from bot handler', [
                'conversation_id' => $conversation->id,
            ]);

            return response('OK');

        } catch (\Throwable $e) {
            Log::error('Bot handler error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response('OK');
        }
    }

    public function botWelcome(Request $request)
    {
        Log::info('Bot welcome event', $request->all());
        return response('OK');
    }

    public function botDelete(Request $request)
    {
        Log::info('Bot delete event', $request->all());
        return response('OK');
    }
}