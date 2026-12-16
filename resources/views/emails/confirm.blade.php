<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Confirm your subscription</title></head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;">
    <tr><td align="center" style="padding:32px 12px;">
        <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:560px;max-width:100%;background:#ffffff;border-radius:10px;">
            <tr><td style="padding:32px;">
                <h1 style="margin:0 0 12px;font-size:24px;color:#0f172a;">Confirm your subscription</h1>
                <p style="margin:0 0 20px;font-size:16px;line-height:1.6;">Hi{{ $contact->first_name ? ' '.$contact->first_name : '' }}, please confirm that you want to receive emails from <strong>{{ $audience->name }}</strong>.</p>
                <table role="presentation" cellpadding="0" cellspacing="0"><tr><td bgcolor="#2447d6" style="border-radius:6px;">
                    <a href="{{ $url }}" style="display:inline-block;padding:13px 26px;color:#ffffff;font-weight:bold;text-decoration:none;font-size:16px;">Yes, subscribe me</a>
                </td></tr></table>
                <p style="margin:20px 0 0;font-size:13px;color:#6b7280;">If you didn't sign up, you can ignore this email — you won't be subscribed.</p>
            </td></tr>
        </table>
        <p style="font-size:12px;color:#6b7280;">{{ $audience->footerLine() }}</p>
    </td></tr>
</table>
</body>
</html>
