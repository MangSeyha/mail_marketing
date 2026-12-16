@extends('layouts.app')
@section('title', 'Signup form')
@section('content')
@include('audiences._tabs', ['active' => 'form', 'title' => 'Signup form', 'subtitle' => 'Collect subscribers with a hosted page or by embedding the form on your website.'])

<div class="grid grid-2">
    <form method="POST" action="{{ route('audiences.signup-form.update', $audience) }}" class="card">
        @csrf @method('PUT')
        <div class="card-header"><h2>Form settings</h2></div>
        <div class="card-body">
            <div class="form-group">
                <label>Title</label>
                <input type="text" name="form_title" value="{{ old('form_title', $audience->form_title ?? 'Join our newsletter') }}">
            </div>
            <div class="form-group">
                <label>Description</label>
                <textarea name="form_description" rows="3">{{ old('form_description', $audience->form_description ?? 'Get news, tips and offers from '.$audience->name.' straight to your inbox.') }}</textarea>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Button text</label>
                    <input type="text" name="form_button" value="{{ old('form_button', $audience->form_button) }}" required>
                </div>
                <div class="form-group">
                    <label>Thank-you message</label>
                    <input type="text" name="form_success_message" value="{{ old('form_success_message', $audience->form_success_message) }}" placeholder="Thanks for subscribing!">
                </div>
            </div>
            <div class="form-group">
                <label>Redirect after signup <span class="muted">(optional)</span></label>
                <input type="url" name="form_redirect_url" value="{{ old('form_redirect_url', $audience->form_redirect_url) }}" placeholder="https://your-site.com/thank-you">
            </div>
            <div class="form-group">
                <label class="checkbox"><input type="hidden" name="form_ask_name" value="0"><input type="checkbox" name="form_ask_name" value="1" @checked($audience->form_ask_name)> Ask for first and last name</label>
            </div>
            <div class="form-group">
                <label class="checkbox"><input type="hidden" name="double_opt_in" value="0"><input type="checkbox" name="double_opt_in" value="1" @checked($audience->double_opt_in)> Double opt-in (send a confirmation email first)</label>
            </div>
            <button class="btn btn-primary">Save form</button>
        </div>
    </form>

    <div>
        <div class="card">
            <div class="card-header"><h2>Hosted form link</h2><a href="{{ route('public.form', $audience->uuid) }}" target="_blank" class="btn btn-secondary btn-sm">Open ↗</a></div>
            <div class="card-body">
                <input type="text" id="hosted" readonly value="{{ route('public.form', $audience->uuid) }}" onclick="this.select()">
                <button type="button" class="btn btn-secondary btn-sm mt-sm" data-copy="#hosted">Copy link</button>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2>Embed on your website</h2><button type="button" class="btn btn-secondary btn-sm" data-copy="#embed">Copy code</button></div>
            <div class="card-body">
                <p class="small muted">Paste this HTML where you want the form to appear. Style it to match your site.</p>
<textarea id="embed" readonly rows="14" style="font-family:ui-monospace,monospace;font-size:12px">&lt;form action="{{ route('public.subscribe', $audience->uuid) }}" method="post" style="max-width:420px;font-family:sans-serif"&gt;
  &lt;h3&gt;{{ $audience->form_title ?? 'Join our newsletter' }}&lt;/h3&gt;
  &lt;input type="email" name="email" placeholder="Email address" required style="width:100%;padding:10px;margin-bottom:8px"&gt;
@if ($audience->form_ask_name)  &lt;input type="text" name="first_name" placeholder="First name" style="width:100%;padding:10px;margin-bottom:8px"&gt;
  &lt;input type="text" name="last_name" placeholder="Last name" style="width:100%;padding:10px;margin-bottom:8px"&gt;
@endif
  &lt;!-- anti-bot field, keep hidden --&gt;
  &lt;div style="position:absolute;left:-5000px" aria-hidden="true"&gt;&lt;input type="text" name="website_url" tabindex="-1" autocomplete="off"&gt;&lt;/div&gt;
  &lt;button type="submit" style="padding:10px 18px"&gt;{{ $audience->form_button }}&lt;/button&gt;
&lt;/form&gt;</textarea>
            </div>
        </div>
    </div>
</div>
@endsection
