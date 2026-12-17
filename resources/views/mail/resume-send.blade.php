<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $name }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#18181b;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;padding:24px;">
        <p style="margin:0 0 16px;font-size:16px;">{{ __('Curriculum vitae of :name', ['name' => $name]) }}</p>
        @if (filled($body))
            <div style="margin:16px 0;padding:16px;border-left:4px solid #2563eb;background:#f8fafc;font-size:15px;line-height:1.5;white-space:pre-wrap;">{{ $body }}</div>
        @endif
        <p style="margin:24px 0;">
            <a href="{{ $openUrl }}" style="display:inline-block;padding:12px 20px;border-radius:6px;background:#2563eb;color:#ffffff;text-decoration:none;font-size:15px;">{{ __('Open the CV') }}</a>
        </p>
        @if ($attached)
            <p style="margin:0 0 16px;font-size:14px;color:#52525b;">{{ __('The CV is also attached to this email as a PDF file.') }}</p>
        @endif
        <p style="margin:0 0 8px;font-size:14px;color:#52525b;">{{ __('Answer the candidate with one click:') }}</p>
        <p style="margin:0 0 16px;">
            @foreach ($responses as $response)
                <a href="{{ $response['url'] }}" style="display:inline-block;margin:0 8px 8px 0;padding:10px 16px;border-radius:6px;background:{{ $response['color'] }};color:#ffffff;text-decoration:none;font-size:14px;">{{ $response['label'] }}</a>
            @endforeach
        </p>
        <p style="margin:0 0 16px;font-size:14px;color:#52525b;">{{ __('To answer, reply to this email. It goes directly to the person who sent the CV.') }}</p>
        <p style="margin:0;font-size:12px;color:#71717a;">{{ __('Do not want to receive CVs from this platform?') }} <a href="{{ $unsubscribeUrl }}" style="color:#2563eb;">{{ __('Unsubscribe') }}</a></p>
    </div>
</body>
</html>
