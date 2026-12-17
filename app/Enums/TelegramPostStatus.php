<?php

namespace App\Enums;

/**
 * Starea publicării unui anunț sau CV în Telegram (tabelul telegram_posts).
 */
enum TelegramPostStatus: string
{
    /** În coadă sau în curs de retrimitere. */
    case Pending = 'pending';

    /** Mesajul a ajuns în grup; nu se mai trimite încă o dată. */
    case Sent = 'sent';

    /** Eșec definitiv (de ex. topic inexistent) sau epuizarea reîncercărilor. */
    case Failed = 'failed';

    /** Obiectul nu mai e eligibil (anunț închis, CV privat) în momentul publicării. */
    case Skipped = 'skipped';
}
