{{-- Exportul PDF al șablonului Minimal. --}}
@include('templates._partials.pdf-document', ['cv' => $cv, 'margin' => '20mm 22mm 20mm 22mm'])
