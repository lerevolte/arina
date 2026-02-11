<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Free',
                'slug' => 'free',
                'description' => 'Бесплатный тариф для тестирования',
                'price' => 0,
                'max_bots' => 1,
                'max_messages_per_month' => 100,
                'max_knowledge_bases' => 0,
                'sort_order' => 1,
            ],
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'Для малого бизнеса',
                'price' => 1490,
                'max_bots' => 3,
                'max_messages_per_month' => 5000,
                'max_knowledge_bases' => 2,
                'sort_order' => 2,
            ],
            [
                'name' => 'Business',
                'slug' => 'business',
                'description' => 'Для среднего бизнеса',
                'price' => 4990,
                'max_bots' => 10,
                'max_messages_per_month' => 25000,
                'max_knowledge_bases' => 10,
                'sort_order' => 3,
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'description' => 'Индивидуальные условия',
                'price' => 0,
                'max_bots' => 999,
                'max_messages_per_month' => 999999,
                'max_knowledge_bases' => 999,
                'sort_order' => 4,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}