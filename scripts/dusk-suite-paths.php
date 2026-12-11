<?php
/**
 * Print the test paths (files and/or directories) that make up a Dusk testsuite
 * defined in phpunit.dusk.xml, one per line.
 *
 * Why: `php artisan dusk --testsuite="X"` does NOT work in this Laravel 13 /
 * Symfony 7 setup — laravel/dusk's ignoreValidationErrors() is not honored for
 * unknown options, so `--testsuite` (like `--group`) errors with
 * "The --testsuite option does not exist." PHPUnit DOES accept positional
 * file/dir paths though, and `php artisan dusk <path> [<path> …]` forwards them,
 * so run-dusk.sh resolves a suite to its paths with this script and passes them
 * positionally instead.
 *
 * Usage: php scripts/dusk-suite-paths.php "Browser-01"
 */

$suite = $argv[1] ?? '';
if ($suite === '') {
    fwrite(STDERR, "usage: php scripts/dusk-suite-paths.php <suite-name>\n");
    exit(2);
}

$configPath = __DIR__ . '/../phpunit.dusk.xml';
if (!is_file($configPath)) {
    fwrite(STDERR, "phpunit.dusk.xml not found at {$configPath}\n");
    exit(2);
}

$xml = @simplexml_load_file($configPath);
if ($xml === false || !isset($xml->testsuites)) {
    fwrite(STDERR, "could not parse phpunit.dusk.xml\n");
    exit(2);
}

$found = false;
foreach ($xml->testsuites->testsuite as $ts) {
    if ((string) $ts['name'] !== $suite) {
        continue;
    }
    $found = true;
    foreach ($ts->file as $f) {
        $p = trim((string) $f);
        if ($p !== '') {
            echo $p . "\n";
        }
    }
    foreach ($ts->directory as $d) {
        $p = trim((string) $d);
        if ($p !== '') {
            echo $p . "\n";
        }
    }
}

if (!$found) {
    fwrite(STDERR, "unknown Dusk suite: {$suite}\n");
    exit(1);
}
