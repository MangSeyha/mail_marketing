<?php

namespace Database\Seeders;

use App\Services\EmailRenderer;

/** Built-in starter layouts offered when creating a template. */
class StarterTemplates
{
    public static function all(): array
    {
        $s = EmailRenderer::defaultSettings();

        return [
            'blank' => [
                'name' => 'Blank',
                'description' => 'Start from an empty canvas.',
                'design' => ['settings' => $s, 'blocks' => []],
            ],
            'newsletter' => [
                'name' => 'Newsletter',
                'description' => 'Header image, intro, two stories and a call to action.',
                'design' => ['settings' => $s, 'blocks' => [
                    ['id' => 'n1', 'type' => 'image', 'src' => 'https://placehold.co/1200x400/1d4ed8/ffffff/png?text=Your+Newsletter', 'alt' => 'Newsletter header', 'width' => 100, 'align' => 'center'],
                    ['id' => 'n2', 'type' => 'heading', 'text' => 'This month at teamitcambodia', 'level' => 1, 'align' => 'left'],
                    ['id' => 'n3', 'type' => 'text', 'html' => '<p>Hi {{first_name}},</p><p>Here is a quick round-up of what we have been working on, plus a few things we think you will like.</p>', 'align' => 'left'],
                    ['id' => 'n4', 'type' => 'divider', 'color' => '#e5e7eb', 'thickness' => 1],
                    ['id' => 'n5', 'type' => 'columns', 'left_html' => '<h3>Story one</h3><p>Share a product update, a tip or a customer story.</p><p><a href="https://example.com">Read more →</a></p>', 'right_html' => '<h3>Story two</h3><p>Highlight an event, a guide or a new service.</p><p><a href="https://example.com">Read more →</a></p>'],
                    ['id' => 'n6', 'type' => 'button', 'text' => 'Visit our website', 'url' => 'https://example.com', 'background' => '#1d4ed8', 'color' => '#ffffff', 'align' => 'center', 'radius' => 6],
                    ['id' => 'n7', 'type' => 'social', 'align' => 'center', 'links' => ['website' => 'https://example.com', 'facebook' => 'https://facebook.com', 'telegram' => 'https://t.me']],
                ]],
            ],
            'promotion' => [
                'name' => 'Promotion',
                'description' => 'Big headline, offer and a bold button.',
                'design' => ['settings' => array_merge($s, ['background' => '#fff7ed']), 'blocks' => [
                    ['id' => 'p1', 'type' => 'spacer', 'height' => 16],
                    ['id' => 'p2', 'type' => 'heading', 'text' => '20% off — this week only', 'level' => 1, 'align' => 'center', 'color' => '#c2410c'],
                    ['id' => 'p3', 'type' => 'text', 'html' => '<p>{{first_name}}, treat yourself. Use code <strong>SAVE20</strong> at checkout.</p>', 'align' => 'center'],
                    ['id' => 'p4', 'type' => 'image', 'src' => 'https://placehold.co/1000x600/fdba74/7c2d12/png?text=Product+photo', 'alt' => 'Product', 'width' => 90, 'align' => 'center'],
                    ['id' => 'p5', 'type' => 'button', 'text' => 'Shop now', 'url' => 'https://example.com', 'background' => '#ea580c', 'color' => '#ffffff', 'align' => 'center', 'radius' => 30],
                    ['id' => 'p6', 'type' => 'text', 'html' => '<p><small>Offer ends Sunday at midnight.</small></p>', 'align' => 'center'],
                ]],
            ],
            'welcome' => [
                'name' => 'Welcome email',
                'description' => 'Warm hello for new subscribers (great for automations).',
                'design' => ['settings' => $s, 'blocks' => [
                    ['id' => 'w1', 'type' => 'heading', 'text' => 'Welcome aboard, {{first_name}}! 🎉', 'level' => 1, 'align' => 'left'],
                    ['id' => 'w2', 'type' => 'text', 'html' => '<p>Thanks for joining {{audience_name}}. Here is what you can expect from us:</p><ul><li>Helpful tips and guides</li><li>Early access to news</li><li>Members-only offers</li></ul>', 'align' => 'left'],
                    ['id' => 'w3', 'type' => 'button', 'text' => 'Get started', 'url' => 'https://example.com', 'background' => '#16a34a', 'color' => '#ffffff', 'align' => 'left', 'radius' => 6],
                    ['id' => 'w4', 'type' => 'text', 'html' => '<p>Just reply to this email if you have any questions — we read every message.</p><p>— The team</p>', 'align' => 'left'],
                ]],
            ],
            'announcement' => [
                'name' => 'Announcement',
                'description' => 'Simple, text-first message.',
                'design' => ['settings' => $s, 'blocks' => [
                    ['id' => 'a1', 'type' => 'heading', 'text' => 'Big news', 'level' => 2, 'align' => 'left'],
                    ['id' => 'a2', 'type' => 'text', 'html' => '<p>Hi {{first_name}},</p><p>We wanted you to be the first to know…</p>', 'align' => 'left'],
                    ['id' => 'a3', 'type' => 'button', 'text' => 'Find out more', 'url' => 'https://example.com', 'background' => '#111827', 'color' => '#ffffff', 'align' => 'left', 'radius' => 4],
                ]],
            ],
        ];
    }
}
