<?php

return [
    // Jurnalul notificărilor expediate (/admin/notification-job)
    'log_enabled' => (bool) env('NOTIFICATION_LOG_ENABLED', true),
    'log_retention_days' => (int) env('NOTIFICATION_LOG_RETENTION_DAYS', 90),
];
