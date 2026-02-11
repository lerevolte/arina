<?php

namespace App\Http\Controllers;

use App\Models\Bot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BotController extends Controller
{
    public function index()
    {
        $bots = Auth::user()->bots()->latest()->get();
        return view('bots.index', compact('bots'));
    }

    public function create()
    {
        $user = Auth::user();
        $plan = $user->plan;

        if ($plan && $user->bots()->count() >= $plan->max_bots) {
            return redirect()->route('bots.index')
                ->with('error', "Лимит ботов на тарифе «{$plan->name}» — {$plan->max_bots}. Обновите тариф.");
        }

        $models = $this->availableModels();
        return view('bots.create', compact('models'));
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $plan = $user->plan;

        if ($plan && $user->bots()->count() >= $plan->max_bots) {
            return redirect()->route('bots.index')->with('error', 'Лимит ботов достигнут.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'system_prompt' => ['nullable', 'string', 'max:5000'],
            'welcome_message' => ['nullable', 'string', 'max:1000'],
            'model' => ['required', 'string', 'in:' . implode(',', array_keys($this->availableModels()))],
            'temperature' => ['required', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['required', 'integer', 'min:100', 'max:16000'],
        ]);

        $bot = $user->bots()->create($validated);

        return redirect()->route('bots.show', $bot)->with('success', 'Бот создан!');
    }

    public function show(Bot $bot)
    {
        $this->authorizeBot($bot);
        $bot->load('channels', 'conversations');
        return view('bots.show', compact('bot'));
    }

    public function edit(Bot $bot)
    {
        $this->authorizeBot($bot);
        $models = $this->availableModels();
        return view('bots.edit', compact('bot', 'models'));
    }

    public function update(Request $request, Bot $bot)
    {
        $this->authorizeBot($bot);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'system_prompt' => ['nullable', 'string', 'max:5000'],
            'welcome_message' => ['nullable', 'string', 'max:1000'],
            'model' => ['required', 'string', 'in:' . implode(',', array_keys($this->availableModels()))],
            'temperature' => ['required', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['required', 'integer', 'min:100', 'max:16000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $validated['is_active'] = $request->has('is_active');
        $bot->update($validated);

        return redirect()->route('bots.show', $bot)->with('success', 'Бот обновлён!');
    }

    public function destroy(Bot $bot)
    {
        $this->authorizeBot($bot);
        $bot->delete();
        return redirect()->route('bots.index')->with('success', 'Бот удалён.');
    }

    private function authorizeBot(Bot $bot): void
    {
        if ($bot->user_id !== Auth::id()) {
            abort(403);
        }
    }

    private function availableModels(): array
    {
        return [
            'gpt-4.1-mini' => 'GPT-4.1 Mini (быстрый, дешёвый)',
            'gpt-4.1' => 'GPT-4.1 (баланс цена/качество)',
            'gpt-4.1-nano' => 'GPT-4.1 Nano (самый дешёвый)',
            'gpt-4o' => 'GPT-4o (мультимодальный)',
            'gpt-4o-mini' => 'GPT-4o Mini',
            'o4-mini' => 'o4-mini (reasoning)',
        ];
    }
}