<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#18181b;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;padding:24px;">
        <p style="margin:0 0 16px;font-size:16px;">{{ __(':name sent you a message through your CV page “:title”.', ['name' => $senderName, 'title' => $resume->title]) }}</p>
        <p style="margin:0 0 4px;font-size:14px;color:#52525b;">{{ __('From') }}: <strong style="color:#18181b;">{{ $senderName }}</strong> &lt;{{ $senderEmail }}&gt;</p>
        <div style="margin:16px 0;padding:16px;border-left:4px solid #2563eb;background:#f8fafc;font-size:15px;line-height:1.5;white-space:pre-wrap;">{{ $body }}</div>
        <p style="margin:0 0 16px;font-size:14px;color:#52525b;">{{ __('Reply to this email to answer. Your email address was not shown to the sender.') }}</p>
        <p style="margin:0;font-size:12px;color:#71717a;">{{ __('You can turn off the contact form by showing your email in the privacy settings:') }} <a href="{{ $editUrl }}" style="color:#2563eb;">{{ $editUrl }}</a></p>
    </div>
</body>
</html>
