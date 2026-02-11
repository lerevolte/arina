<?php

namespace App\Http\Controllers;

use App\Models\Bot;
use App\Models\Channel;
use App\Services\Bitrix24Service;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ChannelController extends Controller
{


    public function connectTelegram(Request $request, Bot $bot)
    {
        $this->authorizeBot($bot);

        $request->validate([
            'bot_token' => ['required', 'string'],
        ]);

        try {
            $service = new TelegramService();
            $channel = $service->connect($bot, $request->input('bot_token'));

            return redirect()->route('bots.show', $bot)
                ->with('success', "Telegram-бот @{$channel->credentials['bot_username']} подключён!");
        } catch (\Throwable $e) {
            return redirect()->route('bots.show', $bot)
                ->with('error', 'Ошибка подключения Telegram: ' . $e->getMessage());
        }
    }

    public function disconnectTelegram(Bot $bot)
    {
        $this->authorizeBot($bot);
        $channel = $bot->channels()->where('type', 'telegram')->first();

        if ($channel) {
            (new TelegramService())->disconnect($channel);
        }

        return redirect()->route('bots.show', $bot)->with('success', 'Telegram отключён.');
    }

    // --- Битрикс24 ---

    public function connectBitrix24(Request $request, Bot $bot)
    {
        $this->authorizeBot($bot);

        $request->validate([
            'webhook_url' => ['required', 'url', 'regex:/rest\/\d+\/[a-z0-9]+/i'],
        ]);

        try {
            $service = new Bitrix24Service();
            $channel = $service->connect($bot, $request->input('webhook_url'));

            return redirect()->route('bots.show', $bot)
                ->with('success', "Битрикс24 подключён ({$channel->credentials['domain']})!");
        } catch (\Throwable $e) {
            return redirect()->route('bots.show', $bot)
                ->with('error', 'Ошибка подключения Битрикс24: ' . $e->getMessage());
        }
    }

    public function disconnectBitrix24(Bot $bot)
    {
        $this->authorizeBot($bot);
        $channel = $bot->channels()->where('type', 'bitrix24')->first();

        if ($channel) {
            (new Bitrix24Service())->disconnect($channel);
        }

        return redirect()->route('bots.show', $bot)->with('success', 'Битрикс24 отключён.');
    }

    private function authorizeBot(Bot $bot): void
    {
        if ($bot->user_id !== Auth::id()) {
            abort(403);
        }
    }
}