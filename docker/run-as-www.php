<?php

/*
 * Rulează o comandă ca utilizatorul www-data (folosit de entrypoint când pornește ca root
 * ca să repare permisiunile volumelor). Nu există su/setpriv cu opțiuni complete în
 * imaginea Alpine, dar PHP are posix și pcntl.
 *
 * Utilizare: php run-as-www.php comanda argumente...
 */

if (posix_geteuid() !== 0) {
    // deja nu suntem root: executăm direct
} else {
    $user = posix_getpwnam('www-data');
    if ($user === false) {
        fwrite(STDERR, "run-as-www: utilizatorul www-data nu există\n");
        exit(1);
    }

    posix_initgroups('www-data', $user['gid']);
    posix_setgid($user['gid']);
    posix_setuid($user['uid']);

    putenv('HOME='.$user['dir']);
    putenv('USER=www-data');
}

$command = array_slice($argv, 1);

if ($command === []) {
    fwrite(STDERR, "run-as-www: lipsește comanda\n");
    exit(2);
}

$binary = $command[0];

if (! str_contains($binary, '/')) {
    $resolved = trim((string) shell_exec('command -v '.escapeshellarg($binary)));
    if ($resolved === '') {
        fwrite(STDERR, "run-as-www: nu găsesc {$binary}\n");
        exit(127);
    }
    $binary = $resolved;
}

pcntl_exec($binary, array_slice($command, 1));

fwrite(STDERR, "run-as-www: nu pot executa {$binary}\n");
exit(126);
