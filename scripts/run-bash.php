<?php

declare(strict_types=1);

/**
 * Runs a Bash script with the Bash that belongs to Git. On Windows a plain `bash` is usually
 * WSL, which has none of this machine's PHP, Composer, Node, or installed packages.
 */
$arguments = array_slice($argv, 1);

if ($arguments === []) {
    fwrite(STDERR, "Usage: php scripts/run-bash.php <script> [arguments]\n");
    exit(2);
}

$bash = 'bash';

if (PHP_OS_FAMILY === 'Windows') {
    // Git answers with <git>/mingw64/libexec/git-core, wherever it is installed.
    $gitPrograms = mb_trim((string) shell_exec('git --exec-path'));
    $bash = dirname($gitPrograms, 3).'/bin/bash.exe';

    if ($gitPrograms === '' || ! is_file($bash)) {
        fwrite(STDERR, "Could not find Git Bash. Install Git for Windows and put git on PATH.\n");
        exit(1);
    }
}

$process = proc_open([$bash, ...$arguments], [STDIN, STDOUT, STDERR], $pipes);

exit(is_resource($process) ? proc_close($process) : 1);
