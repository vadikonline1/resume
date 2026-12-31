<?php

namespace App\Messaging;

use RuntimeException;

/**
 * Mesajul nu poate fi trimis; textul excepției e deja tradus și se arată utilizatorului.
 */
class MessageRefused extends RuntimeException {}
