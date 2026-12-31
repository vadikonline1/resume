<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#18181b;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;padding:24px;">
        <p style="margin:0 0 16px;font-size:16px;line-height:1.5;">{{ $intro }}</p>
        @if (filled($quote))
            <div style="margin:16px 0;padding:16px;border-left:4px solid #2563eb;background:#f8fafc;font-size:15px;line-height:1.5;white-space:pre-wrap;">{{ $quote }}</div>
        @endif
        <p style="margin:24px 0;"><a href="{{ $actionUrl }}" style="display:inline-block;padding:12px 20px;border-radius:6px;background:#18181b;color:#ffffff;font-size:15px;text-decoration:none;">{{ $actionLabel }}</a></p>
        @if (filled($note))
            <p style="margin:0;font-size:13px;color:#52525b;">{{ $note }}</p>
        @endif
    </div>
</body>
</html>
