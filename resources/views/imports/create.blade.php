@extends('layouts.app')
@section('title', 'Import contacts')
@section('content')
@include('audiences._tabs', ['active' => 'import', 'title' => 'Import contacts', 'subtitle' => 'Upload a CSV file exported from Excel, Google Sheets or another platform.'])

<div class="grid grid-3">
    <form method="POST" action="{{ route('imports.upload', $audience) }}" enctype="multipart/form-data" class="card span-2">
        @csrf
        <div class="card-header"><h2>1. Upload your file</h2></div>
        <div class="card-body">
            <div class="form-group">
                <input type="file" name="file" accept=".csv,text/csv" required>
                <div class="help">CSV up to 50 MB. The first row must contain column names. Comma, semicolon or tab separated.</div>
            </div>
            <div class="alert alert-warn small">Only import people who agreed to receive email from you. Bought or scraped lists hurt your sender reputation and break anti-spam laws.</div>
            <button class="btn btn-primary">Continue to column matching →</button>
        </div>
    </form>
    <div class="card">
        <div class="card-header"><h3>Example file</h3></div>
        <div class="card-body">
<pre>email,first_name,last_name,tags,company
sok@example.com,Sok,Dara,"VIP,Phnom Penh",Acme
lina@example.com,Lina,Chan,Siem Reap,</pre>
            <p class="small muted">Tags can be separated by commas, semicolons or |. Extra columns become custom fields.</p>
        </div>
    </div>
</div>

@if ($imports->isNotEmpty())
    <div class="card mt">
        <div class="card-header"><h2>Recent imports</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>File</th><th>Status</th><th class="num">Rows</th><th class="num">Added</th><th class="num">Updated</th><th class="num">Skipped</th><th>Date</th></tr></thead>
                <tbody>
                @foreach ($imports as $i)
                    <tr>
                        <td><a href="{{ route('imports.show', $i) }}">{{ $i->original_name }}</a></td>
                        <td><span class="badge badge-{{ ['completed' => 'green', 'failed' => 'red', 'processing' => 'blue'][$i->status] ?? 'gray' }}">{{ ucfirst($i->status) }}</span></td>
                        <td class="num">{{ number_format($i->total) }}</td>
                        <td class="num">{{ number_format($i->created_count) }}</td>
                        <td class="num">{{ number_format($i->updated_count) }}</td>
                        <td class="num">{{ number_format($i->skipped_count) }}</td>
                        <td class="muted small nowrap">{{ $i->created_at->format('M j, Y g:i A') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
