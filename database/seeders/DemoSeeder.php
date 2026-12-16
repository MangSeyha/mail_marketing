<?php

namespace Database\Seeders;

use App\Models\Audience;
use App\Models\Automation;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\EmailEvent;
use App\Models\Message;
use App\Models\Segment;
use App\Models\Tag;
use App\Services\EmailRenderer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Demo data so you can explore the dashboard and reports:
 *   php artisan db:seed --class=DemoSeeder
 * No emails are sent.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DatabaseSeeder::class);

        $audience = Audience::create([
            'name' => 'teamitcambodia Newsletter (demo)',
            'from_name' => 'teamitcambodia',
            'from_email' => 'hello@example.com',
            'company' => 'teamitcambodia',
            'address' => 'Phnom Penh, Cambodia',
            'form_title' => 'Join the teamitcambodia newsletter',
        ]);

        $tags = collect(['Customer', 'VIP', 'Phnom Penh', 'Siem Reap', 'Webinar 2026'])
            ->map(fn ($name) => Tag::create(['audience_id' => $audience->id, 'name' => $name]));

        $first = ['Sok', 'Dara', 'Sophea', 'Vanna', 'Chantha', 'Rithy', 'Bopha', 'Visal', 'Srey', 'Kosal', 'Lina', 'Piseth', 'Maly', 'Nary', 'Sambath', 'Thida'];
        $last = ['Chan', 'Kim', 'Sok', 'Heng', 'Lim', 'Meas', 'Prak', 'Chea', 'Ouk', 'Keo', 'Ly', 'Seng'];
        $domains = ['gmail.com', 'gmail.com', 'gmail.com', 'yahoo.com', 'outlook.com', 'icloud.com', 'company.com.kh'];

        // Contacts are inserted without model events so no automations fire.
        Contact::withoutEvents(function () use ($audience, $first, $last, $domains, $tags) {
            for ($i = 1; $i <= 250; $i++) {
                $fn = $first[array_rand($first)];
                $ln = $last[array_rand($last)];
                $status = $i % 23 === 0 ? 'unsubscribed' : ($i % 41 === 0 ? 'cleaned' : 'subscribed');
                $created = now()->subDays(random_int(0, 120))->subMinutes(random_int(0, 1440));

                $contact = Contact::create([
                    'audience_id' => $audience->id,
                    'email' => Str::lower($fn.'.'.$ln.$i.'@'.$domains[array_rand($domains)]),
                    'first_name' => $fn,
                    'last_name' => $ln,
                    'status' => $status,
                    'source' => ['form', 'import', 'manual'][random_int(0, 2)],
                    'subscribed_at' => $created,
                    'unsubscribed_at' => $status === 'unsubscribed' ? $created->copy()->addDays(10) : null,
                    'created_at' => $created,
                    'updated_at' => $created,
                ]);

                $contact->tags()->attach($tags->random(random_int(0, 2))->pluck('id')->all(), ['created_at' => $created]);
            }
        });

        Segment::create([
            'audience_id' => $audience->id,
            'name' => 'Gmail users who joined in the last 60 days',
            'match' => 'all',
            'conditions' => [
                ['field' => 'email', 'operator' => 'ends_with', 'value' => 'gmail.com'],
                ['field' => 'created_at', 'operator' => 'within_days', 'value' => '60'],
            ],
        ]);

        $design = StarterTemplates::all()['newsletter']['design'];
        foreach ([['October newsletter', 25, .46, .09], ['Year-end promotion', 6, .38, .12]] as [$name, $daysAgo, $openP, $clickP]) {
            $sentAt = now()->subDays($daysAgo)->setTime(9, 0);
            $campaign = Campaign::create([
                'audience_id' => $audience->id,
                'name' => $name.' (demo)',
                'subject' => $name.' from teamitcambodia',
                'preview_text' => 'News, tips and offers',
                'from_name' => 'teamitcambodia',
                'from_email' => 'hello@example.com',
                'design' => $design,
                'html' => EmailRenderer::render($design),
                'status' => 'sent',
                'sent_at' => $sentAt,
                'sending_started_at' => $sentAt,
            ]);

            $recipients = Contact::where('audience_id', $audience->id)->where('created_at', '<', $sentAt)->get();
            $campaign->update(['recipients_count' => $recipients->count()]);

            foreach ($recipients as $c) {
                $bounced = random_int(1, 100) <= 2;
                $opened = ! $bounced && mt_rand() / mt_getrandmax() < $openP;
                $clicked = $opened && mt_rand() / mt_getrandmax() < ($clickP / $openP);
                $openAt = $sentAt->copy()->addMinutes((int) (random_int(5, 60 * 36) * (random_int(1, 3) === 1 ? 1 : .3)));

                $m = Message::create([
                    'campaign_id' => $campaign->id,
                    'contact_id' => $c->id,
                    'email' => $c->email,
                    'status' => $bounced ? 'bounced' : 'sent',
                    'sent_at' => $sentAt,
                    'opened_at' => $opened ? $openAt : null,
                    'clicked_at' => $clicked ? $openAt->copy()->addMinutes(2) : null,
                    'bounced_at' => $bounced ? $sentAt : null,
                    'opens_count' => $opened ? random_int(1, 4) : 0,
                    'clicks_count' => $clicked ? random_int(1, 2) : 0,
                ]);
                if ($opened) {
                    EmailEvent::create(['message_id' => $m->id, 'type' => 'open', 'created_at' => $openAt]);
                }
                if ($clicked) {
                    EmailEvent::create(['message_id' => $m->id, 'type' => 'click', 'url' => ['https://example.com', 'https://example.com/blog', 'https://facebook.com'][random_int(0, 2)], 'created_at' => $openAt->copy()->addMinutes(2)]);
                }
                if ($bounced) {
                    EmailEvent::create(['message_id' => $m->id, 'type' => 'bounce', 'created_at' => $sentAt]);
                }
            }
        }

        $automation = Automation::create([
            'audience_id' => $audience->id,
            'name' => 'Welcome series (demo)',
            'trigger' => 'subscribed',
            'status' => 'draft',
        ]);
        $welcome = StarterTemplates::all()['welcome']['design'];
        $automation->steps()->createMany([
            ['position' => 0, 'type' => 'email', 'subject' => 'Welcome to teamitcambodia, {{first_name}}!', 'design' => $welcome, 'html' => EmailRenderer::render($welcome)],
            ['position' => 1, 'type' => 'wait', 'config' => ['amount' => 3, 'unit' => 'days']],
            ['position' => 2, 'type' => 'condition', 'config' => ['rule' => 'not_opened_previous']],
            ['position' => 3, 'type' => 'email', 'subject' => 'Did you see our welcome gift?', 'design' => $welcome, 'html' => EmailRenderer::render($welcome)],
        ]);

        $this->command?->info('Demo data created. Log in and open Reports to explore.');
    }
}
