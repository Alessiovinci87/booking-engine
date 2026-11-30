<?php

use Illuminate\Support\Arr;

/*
 * Ogni regola di validazione usata dall'applicazione ha il suo messaggio in lang/it/validation.php
 * (CLAUDE.md regola 12). La lingua di riserva è `it`: una chiave mancante arriva al pannello come
 * testo grezzo (per esempio "validation.confirmed").
 *
 * Controllo statico su app/: le regole scritte come stringa ('required', 'max:200', 'different:x')
 * e quelle costruite con Rule::enum(), Rule::in(), ecc. Le regole sono riconosciute confrontandole
 * con le chiavi dei messaggi inglesi di Laravel. Per le regole a dimensione (min, max, between,
 * size, gt, gte, lt, lte) servono tutte le varianti (numeric, string, array, file), perché
 * Laravel sceglie la variante in base al tipo del campo.
 */

function laravelValidationMessages(): array
{
    return require dirname(__DIR__, 2).'/vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php';
}

function italianValidationMessages(): array
{
    return require dirname(__DIR__, 2).'/lang/it/validation.php';
}

/** @return array<string, list<string>> regola => file che la usano */
function validationRulesUsedInApp(): array
{
    $known = array_diff(array_keys(laravelValidationMessages()), ['custom', 'attributes']);
    $rules = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $source = (string) file_get_contents($file->getPathname());
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(dirname(__DIR__, 2)) + 1));

        // Stringhe 'regola' o 'regola:parametri' come elementi di un elenco: dopo '[' o ',' e prima di
        // ',' o ']'. Restano fuori le chiavi ('email' => ...), i valori ('status' => 'accepted'), gli
        // accessi ad array ($record['ip']) e gli argomenti ($request->string('password')).
        preg_match_all("/(?:(?<![\\w)\\]])\\[|,)\\s*'([a-z_]+)(?::[^']*)?'\\s*(?=[,\\]])/", $source, $plain);
        // 'password' in Laravel raccoglie i messaggi della regola oggetto Password, controllata sotto.
        $plain[1] = array_diff($plain[1], ['password']);
        // Regole oggetto: Rule::enum(), Rule::in(), Rule::exists(), Rule::unique(), ...
        preg_match_all('/\bRule::([a-z][A-Za-z]*)\(/', $source, $objects);
        $objectRules = array_map(fn (string $m): string => strtolower((string) preg_replace('/([a-z])([A-Z])/', '$1_$2', $m)), $objects[1]);

        foreach (array_unique([...$plain[1], ...$objectRules]) as $rule) {
            if (in_array($rule, $known, true)) {
                $rules[$rule][] = $relative;
            }
        }

        // Password::min(...) usa validation.min.string; ->uncompromised() usa validation.password.uncompromised.
        if (str_contains($source, 'Password::min(')) {
            $rules['min'][] = $relative;
        }
        if (str_contains($source, '->uncompromised(')) {
            $rules['password.uncompromised'][] = $relative;
        }
    }
    ksort($rules);

    return $rules;
}

it('trova le regole di validazione usate in app/', function () {
    $rules = validationRulesUsedInApp();

    // Controllo che la scansione funzioni: queste regole sono certamente usate.
    expect($rules)->toHaveKeys(['required', 'string', 'max', 'confirmed', 'different', 'enum', 'exists', 'password.uncompromised']);
});

it('ogni regola di validazione usata ha il messaggio in italiano', function () {
    $english = laravelValidationMessages();
    $italian = italianValidationMessages();
    $missing = [];

    foreach (validationRulesUsedInApp() as $rule => $files) {
        $expected = data_get($english, $rule);
        $actual = data_get($italian, $rule);

        if (is_array($expected)) {
            foreach (array_keys($expected) as $type) {
                if (! is_string($actual[$type] ?? null) || $actual[$type] === '') {
                    $missing[] = "{$rule}.{$type} (".implode(', ', array_unique($files)).')';
                }
            }
        } elseif (! is_string($actual) || $actual === '') {
            $missing[] = "{$rule} (".implode(', ', array_unique($files)).')';
        }
    }

    expect($missing)->toBe([]);
});

it('i messaggi italiani usano solo i segnaposto previsti da Laravel', function () {
    $english = Arr::dot(laravelValidationMessages());

    foreach (Arr::dot(italianValidationMessages()) as $key => $message) {
        if (str_starts_with($key, 'attributes.') || ! isset($english[$key])) {
            continue;
        }
        preg_match_all('/:[a-z_]+/', $message, $used);
        preg_match_all('/:[a-z_]+/', $english[$key], $allowed);

        expect(array_diff($used[0], $allowed[0]))->toBe([], "segnaposto non previsto in validation.{$key}");
    }
});
