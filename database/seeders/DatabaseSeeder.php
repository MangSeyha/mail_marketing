<?php

namespace Database\Seeders;

use App\Models\Template;
use App\Services\EmailRenderer;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * php artisan db:seed            -> starter templates
     * php artisan db:seed --class=DemoSeeder  -> demo audience, contacts, campaign stats
     */
    public function run(): void
    {
        foreach (StarterTemplates::all() as $key => $starter) {
            if ($key === 'blank') {
                continue;
            }
            Template::firstOrCreate(['name' => $starter['name']], [
                'design' => $starter['design'],
                'html' => EmailRenderer::render($starter['design']),
            ]);
        }
    }
}
