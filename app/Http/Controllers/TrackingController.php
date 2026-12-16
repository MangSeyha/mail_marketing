<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Services\MessageComposer;
use Illuminate\Http\Request;

class TrackingController extends Controller
{
    private const PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function open(Request $request, string $uuid)
    {
        $message = Message::where('uuid', $uuid)->first();

        if ($message && $message->status !== 'failed') {
            rescue(fn () => $message->recordOpen($request->ip(), $request->userAgent()), report: false);
        }

        return response(base64_decode(self::PIXEL), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function click(Request $request, string $uuid)
    {
        $url = MessageComposer::decodeUrl((string) $request->query('u', ''));
        $signature = (string) $request->query('s', '');

        // Signed links only: prevents the tracker being abused as an open redirect.
        abort_unless(
            $url !== '' && preg_match('~^https?://~i', $url) && hash_equals(MessageComposer::signature($uuid, $url), $signature),
            404
        );

        $message = Message::where('uuid', $uuid)->first();
        if ($message) {
            rescue(fn () => $message->recordClick($url, $request->ip(), $request->userAgent()), report: false);
        }

        return redirect()->away($url);
    }
}
