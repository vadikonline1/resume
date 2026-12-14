{{-- Exportul PDF al șablonului Modern. Fundalul barei laterale îl desenează ResumeRenderer pe fiecare pagină („page_band” din config). --}}
@include('templates._partials.pdf-document', ['cv' => $cv, 'margin' => '12mm 12mm 12mm 12mm'])
