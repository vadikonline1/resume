{{-- Exportul PDF al șablonului Classic. --}}
@include('templates._partials.pdf-document', ['cv' => $cv, 'margin' => '16mm 18mm 16mm 18mm'])
