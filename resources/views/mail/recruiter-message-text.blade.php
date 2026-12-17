{{-- Text simplu: fără escaping HTML (nu e randat ca HTML). --}}
{!! __(':name sent you a message from your recruiter page.', ['name' => $senderName]) !!}

{!! __('From') !!}: {!! $senderName !!} <{!! $senderEmail !!}>

{!! $body !!}

{!! __('Reply to this email to answer. Your email address was not shown to the sender.') !!}
{!! __('Open your recruiter inbox') !!}: {!! $inboxUrl !!}
