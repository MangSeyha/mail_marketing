<?php

namespace App\Http\Controllers;

use App\Models\Audience;
use App\Models\AutomationStep;
use App\Models\Campaign;
use App\Models\Template;
use App\Services\EmailRenderer;
use App\Services\MessageComposer;
use App\Services\PublicUrl;
use App\Services\TestEmailSender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Drag-and-drop email builder shared by campaigns, templates and automation emails.
 */
class BuilderController extends Controller
{
    public function edit(string $type, int $id)
    {
        $model = $this->resolve($type, $id);
        $design = $model->design ?: EmailRenderer::defaultDesign();

        return view('builder.edit', [
            'type' => $type,
            'model' => $model,
            'title' => $this->title($type, $model),
            'backUrl' => $this->backUrl($type, $model),
            'hasSubject' => $type !== 'template',
            'boot' => [
                'design' => EmailRenderer::normalize($design),
                'subject' => $type === 'template' ? null : (string) $model->subject,
                'previewText' => $type === 'template' ? null : (string) $model->preview_text,
                'name' => $type === 'template' ? $model->name : null,
                'audienceId' => $this->audience($type, $model)?->id,
                'urls' => [
                    'save' => route('builder.save', [$type, $id]),
                    'preview' => route('builder.preview'),
                    'test' => route('builder.test', [$type, $id]),
                    'upload' => route('builder.upload'),
                    'loadTemplate' => route('builder.load-template', [$type, $id]),
                ],
                'templates' => Template::orderBy('name')->get(['id', 'name'])->when($type === 'template', fn ($c) => $c->where('id', '!=', $id))->values(),
                'mergeTags' => config('marketing.merge_tags'),
                'testEmail' => auth()->user()->email,
            ],
        ]);
    }

    public function save(Request $request, string $type, int $id)
    {
        $model = $this->resolve($type, $id);

        $data = $request->validate([
            'design' => ['required', 'array'],
            'subject' => ['nullable', 'string', 'max:190'],
            'preview_text' => ['nullable', 'string', 'max:190'],
            'name' => ['nullable', 'string', 'max:150'],
        ]);

        $design = EmailRenderer::normalize($data['design']);
        $attributes = ['design' => $design];

        if ($type === 'template') {
            if (! empty($data['name'])) {
                $attributes['name'] = $data['name'];
            }
            $attributes['html'] = EmailRenderer::render($design);
        } else {
            $attributes['subject'] = $data['subject'] ?? $model->subject;
            $attributes['preview_text'] = $data['preview_text'] ?? null;
            $attributes['html'] = EmailRenderer::render($design, $attributes['preview_text']);
        }

        $model->update($attributes);

        return response()->json(['ok' => true, 'saved_at' => now()->format('g:i A')]);
    }

    public function preview(Request $request, MessageComposer $composer)
    {
        $request->validate(['design' => ['required', 'array'], 'audience_id' => ['nullable', 'integer']]);

        $html = EmailRenderer::render($request->input('design'), $request->input('preview_text'));
        $audience = $request->integer('audience_id') ? Audience::find($request->integer('audience_id')) : null;

        $result = $composer->preview((string) $request->input('subject', ''), $html, $audience);

        return response($result['html'])
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Security-Policy', \App\Http\Middleware\SecurityHeaders::EMAIL_CSP);
    }

    public function test(Request $request, string $type, int $id, TestEmailSender $tester)
    {
        $model = $this->resolve($type, $id);
        $data = $request->validate(['emails' => ['required', 'string', 'max:1000']]);

        [$emails, $invalid] = TestEmailSender::parse($data['emails']);
        if ($invalid->isNotEmpty()) {
            return response()->json(['ok' => false, 'message' => 'Invalid email: '.$invalid->implode(', ')], 422);
        }
        if ($emails->isEmpty()) {
            return response()->json(['ok' => false, 'message' => 'Enter at least one email address.'], 422);
        }
        if (! $model->html) {
            return response()->json(['ok' => false, 'message' => 'Save your design first.'], 422);
        }

        $audience = $this->audience($type, $model);
        $subject = $type === 'template' ? $model->name : ($model->subject ?: '(no subject)');
        $fromEmail = $type === 'campaign' ? $model->fromEmail() : ($audience->from_email ?? config('mail.from.address'));
        $fromName = $type === 'campaign' ? $model->fromName() : ($audience->from_name ?? config('mail.from.name'));
        $replyTo = $type === 'campaign' ? $model->replyTo() : $audience?->reply_to;

        try {
            $tester->send($emails, $subject, $model->html, $audience, $fromEmail, $fromName, $replyTo);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => 'Sending failed: '.Str::limit($e->getMessage(), 200)], 500);
        }

        return response()->json(['ok' => true, 'message' => 'Test sent to '.$emails->implode(', ')]);
    }

    public function upload(Request $request)
    {
        // "mimes"/"mimetypes" read the file's real content type (finfo), not the name the browser
        // sent. SVG is not allowed (it can carry scripts). Max 5 MB.
        $request->validate(['image' => [
            'required', 'file', 'image', 'max:5120',
            'extensions:jpg,jpeg,png,gif,webp',              // the file name
            'mimes:jpg,jpeg,png,gif,webp',                   // the real content
            'mimetypes:image/jpeg,image/png,image/gif,image/webp',
        ]]);

        $file = $request->file('image');
        // The file must really decode as an image (rejects scripts with an image header bolted on
        // that are not valid pictures).
        $info = @getimagesize($file->getRealPath());
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            return response()->json(['message' => 'This file is not a valid JPG, PNG, GIF or WebP image.', 'errors' => ['image' => ['Invalid image.']]], 422);
        }

        $disk = (string) config('marketing.image_disk', 'uploads');
        // The "uploads" disk is already public/uploads; other disks get an uploads/ folder.
        $folder = ($disk === 'uploads' ? '' : 'uploads/').now()->format('Y/m');

        try {
            // Random name; the extension comes from the real content type, never the client's name.
            $path = $file->store($folder, $disk);
            if (! $path) {
                throw new \RuntimeException('the storage did not accept the file');
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Image upload failed: '.Str::limit($e->getMessage(), 150)], 500);
        }

        $url = Storage::disk($disk)->url($path);
        $url = preg_match('~^https?://~i', $url) ? $url : url($url);

        return response()->json(['url' => $url, 'public' => ! PublicUrl::isPrivate($url)]);
    }

    public function loadTemplate(Request $request, string $type, int $id)
    {
        $this->resolve($type, $id);
        $template = Template::findOrFail($request->integer('template_id'));

        return response()->json(['design' => EmailRenderer::normalize($template->design ?: EmailRenderer::defaultDesign())]);
    }

    private function resolve(string $type, int $id): Model
    {
        $model = match ($type) {
            'campaign' => Campaign::with('audience')->findOrFail($id),
            'template' => Template::findOrFail($id),
            'step' => AutomationStep::with('automation.audience')->where('type', 'email')->findOrFail($id),
        };

        if ($model instanceof Campaign) {
            abort_unless($model->isEditable(), 403, 'This campaign was already sent and can no longer be edited.');
        }

        return $model;
    }

    private function audience(string $type, Model $model): ?Audience
    {
        return match ($type) {
            'campaign' => $model->audience,
            'step' => $model->automation->audience,
            default => null,
        };
    }

    private function title(string $type, Model $model): string
    {
        return match ($type) {
            'campaign' => $model->name,
            'template' => $model->name,
            'step' => $model->automation->name.' — email',
        };
    }

    private function backUrl(string $type, Model $model): string
    {
        return match ($type) {
            'campaign' => route('campaigns.show', $model),
            'template' => route('templates.index'),
            'step' => route('automations.show', $model->automation_id),
        };
    }
}
