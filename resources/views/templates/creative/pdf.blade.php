{{-- Exportul PDF al șablonului Creative (antetul colorat ocupă toată lățimea paginii). --}}
@include('templates._partials.pdf-document', ['cv' => $cv, 'margin' => '10mm 10mm 10mm 10mm'])
