<?php

return [

    /*
    | Datele operatorului afișate în politica de confidențialitate și în termeni (șabloanele din
    | resources/legal/{limba}/). Completează-le în .env pentru instalarea ta.
    */
    'operator' => env('LEGAL_OPERATOR_NAME', env('APP_NAME', 'Resume')),
    'contact_email' => env('LEGAL_CONTACT_EMAIL', ''),

];
