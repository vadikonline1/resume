<?php

namespace App\Ai;

use RuntimeException;

/**
 * Furnizorul AI a răspuns cu eroare, a expirat sau a trimis un răspuns invalid. Mesajul nu conține conținutul trimis.
 */
final class AiRequestFailed extends RuntimeException {}
