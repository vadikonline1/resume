<?php

return [

    /*
    | Conversațiile companie–candidat (docs/PLAN.md §14A). Limitele opresc mesajele în masă.
    */

    // Câți candidați noi poate contacta o companie în 24 de ore (răspunsurile în conversații existente nu se numără).
    'new_conversations_per_day' => (int) env('MESSAGING_NEW_PER_DAY', 30),

    // Câte mesaje poate trimite un utilizator într-o oră.
    'messages_per_hour' => (int) env('MESSAGING_PER_HOUR', 60),

    'max_length' => 3000,

];
