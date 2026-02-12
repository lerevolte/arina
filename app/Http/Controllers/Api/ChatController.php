<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bot;
use App\Models\Conversation;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function __construct(
        private ChatService $chatService
    ) {}

    /**
     * Начать или продолжить диалог
     * POST /api/chat/{botUuid}/start
     */
    public function start(Request $request, string $botUuid): JsonResponse
    {
        $bot = Bot::where('uuid', $botUuid)->where('is_active', true)->firstOrFail();

        $request->validate([
            'session_id' => ['nullable', 'string', 'max:255'],
            'client_name' => ['nullable', 'string', 'max:255'],
            'client_email' => ['nullable', 'email', 'max:255'],
        ]);

        $sessionId = $request->input('session_id') ?: uniqid('web_', true);

        $conversation = $this->chatService->findOrCreateConversation(
            bot: $bot,
            externalChatId: $sessionId,
            clientData: [
                'name' => $request->input('client_name'),
                'email' => $request->input('client_email'),
            ]
        );

        $messages = $this->chatService->getMessages($conversation);

        return response()->json([
            'conversation_id' => $conversation->uuid,
            'session_id' => $sessionId,
            'bot_name' => $bot->name,
            'messages' => $messages->map(fn($m) => [
                'role' => $m->role,
                'content' => $m->content,
                'files' => $m->meta['bitrix24_files'] ?? [],
                'created_at' => $m->created_at->toISOString(),
            ]),
        ]);
    }

    /**
     * Отправить сообщение
     * POST /api/chat/{botUuid}/message
     */
    public function message(Request $request, string $botUuid): JsonResponse
    {
        $bot = Bot::where('uuid', $botUuid)->where('is_active', true)->firstOrFail();

        $request->validate([
            'session_id' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'file' => ['nullable', 'file', 'max:10240'], // до 10MB
        ]);

        $conversation = $bot->conversations()
            ->where('external_chat_id', $request->input('session_id'))
            ->firstOrFail();

        $text = $request->input('message');
        $fileMeta = null;

        // Обработка файла
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $path = $file->store('chat-files', 'public');
            $url = asset('storage/' . $path);

            $fileMeta = [
                'name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
                'url' => $url,
                'path' => $path,
            ];
        }

        $response = $this->chatService->handleMessage($conversation, $text, $fileMeta);

        return response()->json([
            'role' => $response->role,
            'content' => $response->content,
            'files' => $response->meta['files'] ?? [],
            'created_at' => $response->created_at->toISOString(),
        ]);
    }

    /**
     * Получить историю
     * GET /api/chat/{botUuid}/history?session_id=xxx
     */
    public function history(Request $request, string $botUuid): JsonResponse
    {
        $bot = Bot::where('uuid', $botUuid)->firstOrFail();

        $request->validate([
            'session_id' => ['required', 'string'],
        ]);

        $conversation = $bot->conversations()
            ->where('external_chat_id', $request->input('session_id'))
            ->firstOrFail();

        $messages = $this->chatService->getMessages($conversation);

        return response()->json([
            'messages' => $messages->map(fn($m) => [
                'role' => $m->role,
                'content' => $m->content,
                'created_at' => $m->created_at->toISOString(),
            ]),
        ]);
    }

    /**
     * Получить новые сообщения (polling)
     * GET /api/chat/{botUuid}/poll?session_id=xxx&after=2026-01-01T00:00:00Z
     */
    public function poll(Request $request, string $botUuid): JsonResponse
    {
        $bot = Bot::where('uuid', $botUuid)->where('is_active', true)->firstOrFail();

        $request->validate([
            'session_id' => ['required', 'string'],
            'after' => ['required', 'string'],
        ]);

        $conversation = $bot->conversations()
            ->where('external_chat_id', $request->input('session_id'))
            ->first();

        if (!$conversation) {
            return response()->json(['messages' => []]);
        }

        $after = \Carbon\Carbon::parse($request->input('after'));

        $messages = $conversation->messages()
            ->where('created_at', '>', $after)
            ->whereIn('role', ['operator', 'system'])
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json([
            'messages' => $messages->map(fn($m) => [
                'role' => $m->role,
                'content' => $m->content,
                'files' => $m->meta['bitrix24_files'] ?? [],
                'created_at' => $m->created_at->toISOString(),
            ]),
        ]);
    }
}