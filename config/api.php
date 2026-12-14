<?php

return [

    /*
    | API v1 pentru companii (docs/PLAN.md §4, Faza 10).
    | Limita pe token (jobs:read / jobs:write) și limita pe IP pentru endpoint-ul public.
    */
    'rate_limit' => [
        'company_per_minute' => (int) env('API_RATE_LIMIT_PER_MINUTE', 60),
        'public_per_minute' => (int) env('API_PUBLIC_RATE_LIMIT_PER_MINUTE', 60),
    ],

    /*
    | Jurnalul cererilor API (api_request_logs), șters zilnic prin model:prune.
    */
    'log_retention_days' => (int) env('API_LOG_RETENTION_DAYS', 30),

    'per_page' => 20,
    'max_per_page' => 100,

];
