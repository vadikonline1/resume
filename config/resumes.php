<?php

return [

    /*
    | Câte CV-uri poate avea un candidat (CV-urile șterse nu se numără).
    */
    'max_per_user' => (int) env('CV_MAX_PER_USER', 10),

    /*
    | Fotografia din CV: dimensiunea maximă la încărcare (KB) și latura maximă după redimensionare (px).
    | Fotografia se recodează în JPEG, deci metadatele EXIF (inclusiv GPS) se pierd.
    */
    'photo' => [
        'max_upload_kb' => (int) env('CV_PHOTO_MAX_KB', 5120),
        'max_side' => 600,
        'quality' => 85,
    ],

];
