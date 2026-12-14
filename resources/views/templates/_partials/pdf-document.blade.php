{{--
    Documentul complet pentru dompdf, comun tuturor șabloanelor: pagina A4, marginile și fontul cu chirilice.
    Parametri: $cv, $margin (marginile paginii, CSS).
--}}
<!DOCTYPE html>
<html lang="{{ $cv->locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $cv->name }}</title>
    <style>
        @page { margin: {{ $margin ?? '14mm 14mm 14mm 14mm' }}; }
        body { margin: 0; padding: 0; }
        body { font-family: 'DejaVu Sans', sans-serif; }
    </style>
</head>
<body>
    @include("templates.{$cv->template}.show", ['cv' => $cv, 'pdf' => true])
</body>
</html>
