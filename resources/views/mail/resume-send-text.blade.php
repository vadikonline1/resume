{{-- Text simplu: fără escaping HTML (nu e randat ca HTML). --}}
{!! __('Curriculum vitae of :name', ['name' => $name]) !!}

@if (filled($body))
{!! $body !!}

@endif
{!! __('Open the CV') !!}: {!! $openUrl !!}
@if ($attached)

{!! __('The CV is also attached to this email as a PDF file.') !!}
@endif

{!! __('Answer the candidate with one click:') !!}
@foreach ($responses as $response)
{!! $response['label'] !!}: {!! $response['url'] !!}
@endforeach

{!! __('To answer, reply to this email. It goes directly to the person who sent the CV.') !!}

{!! __('Do not want to receive CVs from this platform?') !!} {!! __('Unsubscribe') !!}: {!! $unsubscribeUrl !!}
