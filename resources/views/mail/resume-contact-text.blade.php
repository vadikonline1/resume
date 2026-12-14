{{-- Text simplu: fără escaping HTML (nu e randat ca HTML). --}}
{!! __(':name sent you a message through your CV page “:title”.', ['name' => $senderName, 'title' => $resume->title]) !!}

{!! __('From') !!}: {!! $senderName !!} <{!! $senderEmail !!}>

{!! $body !!}

{!! __('Reply to this email to answer. Your email address was not shown to the sender.') !!}
{!! __('You can turn off the contact form by showing your email in the privacy settings:') !!} {!! $editUrl !!}
