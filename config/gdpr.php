<?php

return [

    /*
    | Ștergerea contului (docs/PLAN.md §12): după câte zile de la cerere contul și toate datele lui
    | (CV-uri, fotografii, trimiteri, statistici) se șterg definitiv. Până atunci contul e dezactivat.
    */
    'account_purge_after_days' => (int) env('ACCOUNT_PURGE_AFTER_DAYS', 30),

];
