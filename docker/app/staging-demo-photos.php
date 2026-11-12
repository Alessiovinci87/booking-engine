<?php

/*
 * Foto dimostrative dello staging (docs/dev/STAGING.md, "Foto demo dopo un deploy"). Il disco dello staging
 * non è permanente: dopo un deploy le righe di unit_photos restano ma i file spariscono. Per le unità demo
 * le foto con file mancanti si tolgono dal servizio e si ricaricano; le unità con foto integre si saltano.
 *
 * Si esegue nel servizio web:
 *   railway ssh --service web -- php artisan tinker --execute='require "docker/app/staging-demo-photos.php";'
 *
 * `railway ssh` entra come root, mentre il server web gira come www-data: alla fine file e cartelle delle
 * foto passano al proprietario della cartella del disco, altrimenti le foto rispondono 404.
 *
 * Immagini di Pexels (licenza d'uso gratuito). Mai in produzione.
 */

use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Models\UnitPhoto;
use App\Domain\Inventory\Photos\UnitPhotoService;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

if (app()->environment('production')) {
    throw new RuntimeException('Le foto demo non si caricano in produzione.');
}

$sets = [
    'Bilocale Vista Mare' => [19084160, 6775268, 8583859],
    'Trilocale Giardino' => [32573453, 4451407, 15404863],
];

$files = [];

foreach ($sets as $ids) {
    foreach ($ids as $id) {
        $path = sys_get_temp_dir()."/demo-photo-{$id}.jpg";

        if (! is_file($path) || filesize($path) < 10000) {
            $response = Http::timeout(30)->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                ->get("https://images.pexels.com/photos/{$id}/pexels-photo-{$id}.jpeg", ['auto' => 'compress', 'cs' => 'tinysrgb', 'w' => 1600]);
            file_put_contents($path, $response->throw()->body());
        }

        $files[$id] = $path;
    }
}

$service = app(UnitPhotoService::class);
$report = [];
$disks = [];

foreach (DB::select('select tenant_id, name from app_platform_clients(?)', [now()->toIso8601ZuluString()]) as $tenant) {
    app(TenantContext::class)->run($tenant->tenant_id, function () use ($tenant, $sets, $files, $service, &$report, &$disks): void {
        foreach (Unit::query()->get() as $unit) {
            $ids = $sets[$unit->name] ?? null;

            if ($ids === null) {
                continue;
            }

            $photos = UnitPhoto::where('unit_id', $unit->id)->get();
            $missing = $photos->filter(fn (UnitPhoto $photo): bool => ! Storage::disk($photo->disk)->exists($photo->path));

            if ($photos->isNotEmpty() && $missing->isEmpty()) {
                $report[] = "{$tenant->name} / {$unit->name}: integre ({$photos->count()} foto)";

                continue;
            }

            foreach ($photos as $photo) {
                $service->delete($photo);
            }

            foreach ($ids as $id) {
                $disks[$service->upload($unit, $files[$id])->disk] = true;
            }

            $report[] = "{$tenant->name} / {$unit->name}: tolte {$photos->count()}, caricate ".count($ids);
        }
    });
}

// File e cartelle leggibili dal server web: stesso proprietario della cartella del disco (www-data).
foreach (array_keys($disks) as $name) {
    $root = Storage::disk($name)->path('');
    $units = Storage::disk($name)->path('units');
    $owner = fileowner($root);
    $group = filegroup($root);

    if (! is_dir($units) || $owner === false || $group === false || fileowner($units) === $owner && $owner === getmyuid()) {
        continue;
    }

    $changed = 0;
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($units, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);

    foreach ([$units, ...array_map('strval', iterator_to_array($entries, false))] as $entry) {
        if (fileowner($entry) !== $owner) {
            $changed += (int) (chown($entry, $owner) && chgrp($entry, $group));
        }
    }

    $report[] = "Permessi ({$name}): {$changed} file e cartelle passati al proprietario del disco";
}

echo implode("\n", $report), "\n";
