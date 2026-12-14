{{-- Exportul PDF al șablonului Europass. --}}
@include('templates._partials.pdf-document', ['cv' => $cv, 'margin' => '14mm 15mm 14mm 15mm'])
