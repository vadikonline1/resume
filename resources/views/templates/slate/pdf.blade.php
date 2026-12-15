{{-- Exportul PDF al șablonului slate. --}}
@include('templates._partials.pdf-document', ['cv' => $cv, 'margin' => '14mm 14mm 14mm 14mm'])
