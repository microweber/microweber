<?php
/**
 * Print a phpunit.dusk.xml that contains ONLY the named <testsuite> (all the
 * root attributes + extensions are preserved; every other <testsuite> is
 * removed). run-dusk.sh writes this over phpunit.dusk.xml and runs a bare
 * `php artisan dusk` to execute just that suite in its own process.
 *
 * Why not `php artisan dusk --testsuite="X"` or `php artisan dusk <path>`:
 * in this Laravel 13 / Symfony 7 setup laravel/dusk's ignoreValidationErrors()
 * is not honored, so BOTH an unknown option (--testsuite/--group → "option does
 * not exist") AND a positional path (→ "There is no command '<path>' under
 * 'dusk'") are rejected. Only a bare `php artisan dusk` works, and it reads
 * phpunit.dusk.xml — so suite selection has to happen by trimming that file.
 *
 * Usage: php scripts/dusk-suite-config.php "Browser-01" [source-config-path]
 *
 * The optional second arg is the config to READ from; it defaults to
 * phpunit.dusk.xml. Pass a separate backup path when the caller redirects this
 * script's stdout onto phpunit.dusk.xml — a shell `> phpunit.dusk.xml` truncates
 * that file before PHP runs, so reading the live path would see an empty file.
 */

$suite = $argv[1] ?? '';
if ($suite === '') {
    fwrite(STDERR, "usage: php scripts/dusk-suite-config.php <suite-name> [source-config-path]\n");
    exit(2);
}

$base = $argv[2] ?? (__DIR__ . '/../phpunit.dusk.xml');
if (!is_file($base)) {
    fwrite(STDERR, "source config not found at {$base}\n");
    exit(2);
}

$dom = new DOMDocument();
$dom->preserveWhiteSpace = false;
$dom->formatOutput = true;
if (!@$dom->load($base)) {
    fwrite(STDERR, "could not parse phpunit.dusk.xml\n");
    exit(2);
}

$xpath = new DOMXPath($dom);
$testsuites = $xpath->query('//testsuites/testsuite');
$kept = false;
$toRemove = [];
foreach ($testsuites as $ts) {
    if ($ts->getAttribute('name') === $suite) {
        $kept = true;
    } else {
        $toRemove[] = $ts;
    }
}
if (!$kept) {
    fwrite(STDERR, "unknown Dusk suite: {$suite}\n");
    exit(1);
}
foreach ($toRemove as $ts) {
    $ts->parentNode->removeChild($ts);
}

echo $dom->saveXML();
