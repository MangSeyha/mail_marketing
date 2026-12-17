<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AudienceController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\BuilderController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SegmentController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public endpoints (subscribers, email clients, ESP webhooks)
|--------------------------------------------------------------------------
*/
Route::get('/subscribe/{uuid}', [PublicController::class, 'form'])->name('public.form');
Route::post('/subscribe/{uuid}', [PublicController::class, 'subscribe'])->middleware('throttle:public-forms')->name('public.subscribe');
Route::get('/confirm/{token}', [PublicController::class, 'confirmForm'])->name('public.confirm');
Route::post('/confirm/{token}', [PublicController::class, 'confirm'])->middleware('throttle:public-forms')->name('public.confirm.store');
Route::get('/u/{uuid}', [PublicController::class, 'unsubscribeForm'])->name('public.unsubscribe');
Route::post('/u/{uuid}', [PublicController::class, 'unsubscribe'])->name('public.unsubscribe.store');
Route::get('/v/{uuid}', [PublicController::class, 'webview'])->name('public.webview');

Route::get('/t/o/{uuid}', [TrackingController::class, 'open'])->name('track.open');
Route::get('/t/c/{uuid}', [TrackingController::class, 'click'])->name('track.click');

Route::post('/webhooks/{provider}/{secret}', WebhookController::class)
    ->whereIn('provider', ['ses', 'sendgrid', 'mailgun', 'postmark', 'generic'])
    ->name('webhooks');

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Application
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::redirect('/', '/dashboard');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Audiences, contacts, tags, segments, imports
    Route::resource('audiences', AudienceController::class);
    Route::get('audiences/{audience}/signup-form', [AudienceController::class, 'signupForm'])->name('audiences.signup-form');
    Route::put('audiences/{audience}/signup-form', [AudienceController::class, 'updateSignupForm'])->name('audiences.signup-form.update');

    Route::resource('audiences.contacts', ContactController::class)->shallow();
    Route::post('audiences/{audience}/contacts-bulk', [ContactController::class, 'bulk'])->name('audiences.contacts.bulk');
    Route::get('audiences/{audience}/contacts-export', [ContactController::class, 'export'])->name('audiences.contacts.export');
    Route::post('contacts/{contact}/tags', [ContactController::class, 'updateTags'])->name('contacts.tags');

    Route::get('audiences/{audience}/import', [ImportController::class, 'create'])->name('imports.create');
    Route::post('audiences/{audience}/import', [ImportController::class, 'upload'])->name('imports.upload');
    Route::get('imports/{import}/map', [ImportController::class, 'map'])->name('imports.map');
    Route::post('imports/{import}/map', [ImportController::class, 'start'])->name('imports.start');
    Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');

    Route::get('audiences/{audience}/tags', [TagController::class, 'index'])->name('audiences.tags.index');
    Route::post('audiences/{audience}/tags', [TagController::class, 'store'])->name('audiences.tags.store');
    Route::put('tags/{tag}', [TagController::class, 'update'])->name('tags.update');
    Route::delete('tags/{tag}', [TagController::class, 'destroy'])->name('tags.destroy');

    Route::resource('audiences.segments', SegmentController::class)->shallow();
    Route::post('audiences/{audience}/segments-preview', [SegmentController::class, 'preview'])->name('audiences.segments.preview');

    // Campaigns
    Route::resource('campaigns', CampaignController::class);
    Route::get('campaigns/{campaign}/review', [CampaignController::class, 'review'])->name('campaigns.review');
    Route::post('campaigns/{campaign}/send', [CampaignController::class, 'send'])->name('campaigns.send');
    Route::post('campaigns/{campaign}/test', [CampaignController::class, 'sendTest'])->middleware('throttle:20,1')->name('campaigns.test');
    Route::post('campaigns/{campaign}/schedule', [CampaignController::class, 'schedule'])->name('campaigns.schedule');
    Route::post('campaigns/{campaign}/unschedule', [CampaignController::class, 'unschedule'])->name('campaigns.unschedule');
    Route::post('campaigns/{campaign}/cancel', [CampaignController::class, 'cancel'])->name('campaigns.cancel');
    Route::post('campaigns/{campaign}/retry', [CampaignController::class, 'retry'])->middleware('throttle:10,1')->name('campaigns.retry');
    Route::post('campaigns/{campaign}/duplicate', [CampaignController::class, 'duplicate'])->name('campaigns.duplicate');
    Route::get('campaigns/{campaign}/recipients-count', [CampaignController::class, 'recipientsCount'])->name('campaigns.recipients-count');

    // Templates
    Route::resource('templates', TemplateController::class)->except(['show', 'edit']);
    Route::post('templates/{template}/duplicate', [TemplateController::class, 'duplicate'])->name('templates.duplicate');

    // Drag-and-drop email builder (shared by campaigns, templates, automation emails)
    Route::post('builder/preview', [BuilderController::class, 'preview'])->middleware('throttle:60,1')->name('builder.preview');
    Route::post('builder/upload', [BuilderController::class, 'upload'])->middleware('throttle:30,1')->name('builder.upload');
    Route::get('builder/{type}/{id}', [BuilderController::class, 'edit'])->whereIn('type', ['campaign', 'template', 'step'])->whereNumber('id')->name('builder.edit');
    Route::put('builder/{type}/{id}', [BuilderController::class, 'save'])->whereIn('type', ['campaign', 'template', 'step'])->whereNumber('id')->name('builder.save');
    Route::post('builder/{type}/{id}/test', [BuilderController::class, 'test'])->whereIn('type', ['campaign', 'template', 'step'])->whereNumber('id')->middleware('throttle:20,1')->name('builder.test');
    Route::post('builder/{type}/{id}/load-template', [BuilderController::class, 'loadTemplate'])->whereIn('type', ['campaign', 'template', 'step'])->whereNumber('id')->name('builder.load-template');

    // Automations (customer journeys)
    Route::resource('automations', AutomationController::class)->except(['edit']);
    Route::post('automations/{automation}/status', [AutomationController::class, 'setStatus'])->name('automations.status');
    Route::post('automations/{automation}/enroll', [AutomationController::class, 'enroll'])->name('automations.enroll');
    Route::post('automations/{automation}/steps', [AutomationController::class, 'addStep'])->name('automations.steps.store');
    Route::put('automation-steps/{step}', [AutomationController::class, 'updateStep'])->name('automations.steps.update');
    Route::delete('automation-steps/{step}', [AutomationController::class, 'deleteStep'])->name('automations.steps.destroy');
    Route::post('automation-steps/{step}/move', [AutomationController::class, 'moveStep'])->name('automations.steps.move');

    // Reports
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/campaigns/{campaign}', [ReportController::class, 'campaign'])->name('reports.campaign');
    Route::get('reports/campaigns/{campaign}/recipients', [ReportController::class, 'recipients'])->name('reports.campaign.recipients');
    Route::get('reports/campaigns/{campaign}/export', [ReportController::class, 'export'])->name('reports.campaign.export');
    Route::get('reports/automations/{automation}', [ReportController::class, 'automation'])->name('reports.automation');

    // Team & account
    Route::get('team', [TeamController::class, 'index'])->name('team.index');
    Route::post('team', [TeamController::class, 'store'])->name('team.store');
    Route::delete('team/{user}', [TeamController::class, 'destroy'])->name('team.destroy');
    Route::get('account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('account', [AccountController::class, 'update'])->name('account.update');
});
