{{-- Text simplu: fără escaping HTML (nu e randat ca HTML). --}}
{!! $intro !!}

@if (filled($quote))
{!! $quote !!}

@endif
{!! $actionLabel !!}: {!! $actionUrl !!}

{!! $note !!}
