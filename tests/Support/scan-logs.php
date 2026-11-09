<?php

/*
 * Verifica pre-pilota (8i, regola 11 di CLAUDE.md, 09 riga 136): nessun dato personale dell'ospite nei
 * log prodotti dalla suite. Si lancia dopo `composer test` (in CI il log parte vuoto):
 *
 *     php tests/Support/scan-logs.php [storage/logs/laravel.log]
 *
 * Cerca: indirizzi email non mascherati (il logger delle email scrive "a***@dominio"), numeri di telefono
 * in formato internazionale e i nomi e cognomi degli ospiti usati nei test (letti dai sorgenti di tests/).
 * Esce con 1 e l'elenco delle righe se trova qualcosa; non stampa mai la riga intera, solo l'indizio.
 */

$log = $argv[1] ?? __DIR__.'/../../storage/logs/laravel.log';

if (! is_file($log)) {
    fwrite(STDOUT, "Nessun log da controllare ({$log}).".PHP_EOL);
    exit(0);
}

// Nomi degli ospiti dei test: valori letterali di first_name / last_name nei sorgenti, abbastanza
// lunghi da non comparire per caso in un messaggio ("Ospite" è una parola dei testi, non un nome).
$names = [];
$sources = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/..', FilesystemIterator::SKIP_DOTS));

foreach ($sources as $file) {
    if (! in_array($file->getExtension(), ['php', 'ts'], true)) {
        continue;
    }

    preg_match_all("/['\"]?(?:first_name|last_name|firstName|lastName)['\"]?\s*(?:=>|:)\s*['\"]([A-Za-zÀ-ÿ' ]{4,})['\"]/u", (string) file_get_contents($file->getPathname()), $matches);

    foreach ($matches[1] as $name) {
        $names[$name] = true;
    }
}

unset($names['Ospite'], $names['rimosso'], $names['[rimosso]']);
$names = array_keys($names);

$patterns = [
    'email non mascherata' => '/(?<![\w.*+-])(?![0-9a-f]{32}@example\.com)(?![a-z0-9]\*\*\*@)[a-z0-9._%+-]+@[a-z0-9-]+(?:\.[a-z0-9-]+)+/i',
    'telefono' => '/\+\d{2}[\s\d]{8,}\d/',
];

if ($names !== []) {
    $patterns['nome di un ospite dei test'] = '/\b(?:'.implode('|', array_map(fn (string $n): string => preg_quote($n, '/'), $names)).')\b/u';
}

$found = [];
$handle = fopen($log, 'rb');
$number = 0;

while (($line = fgets($handle)) !== false) {
    $number++;

    foreach ($patterns as $label => $pattern) {
        if (preg_match($pattern, $line, $hit) === 1) {
            // Solo l'indizio mascherato: il log stesso potrebbe contenere il dato da non ripetere.
            $found[] = sprintf('riga %d: %s (%s…)', $number, $label, mb_substr($hit[0], 0, 2));
        }
    }
}

fclose($handle);

if ($found !== []) {
    fwrite(STDERR, 'Dati personali nei log della suite:'.PHP_EOL.implode(PHP_EOL, array_slice($found, 0, 50)).PHP_EOL);
    exit(1);
}

fwrite(STDOUT, sprintf('Log controllato: %d righe, %d nomi degli ospiti dei test, nessun dato personale.', $number, count($names)).PHP_EOL);
