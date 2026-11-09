<?php

namespace App\Domain\Privacy;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use LogicException;

/**
 * Collegamento tra le risposte salvate dall'Idempotency-Key (ADR-0011) e i dati dell'ospite che
 * contengono (ADR-0020, issue #102). Quando il middleware salva una risposta, la collega a ogni ospite
 * (`guest.id`, `guest_id`) e a ogni preventivo con dati dell'ospite (oggetto con `id` e `guest_email`).
 * L'anonimizzazione (I22) e la conservazione dei preventivi cancellano le voci collegate: un replay
 * successivo non restituisce più i dati originali.
 *
 * L'indice vive nello stesso store delle risposte e scade con loro (24 ore).
 */
final class IdempotencyCacheIndex
{
    public const SUBJECT_GUEST = 'guest';

    public const SUBJECT_QUOTE = 'quote';

    public const TTL_SECONDS = 24 * 3600;

    private const LOCK_SECONDS = 10;

    private const WAIT_SECONDS = 5;

    public function store(): Repository
    {
        $name = config('security.idempotency_store');

        return Cache::store(is_string($name) && $name !== '' ? $name : null);
    }

    /**
     * Ospiti e preventivi presenti nel corpo JSON di una risposta.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function subjectsOf(string $content): array
    {
        $decoded = json_decode($content, true);

        if (! is_array($decoded)) {
            return [];
        }

        $subjects = [];
        $walk = function (array $node) use (&$walk, &$subjects): void {
            if (isset($node['guest_id']) && is_string($node['guest_id'])) {
                $subjects[] = [self::SUBJECT_GUEST, $node['guest_id']];
            }

            if (isset($node['guest']) && is_array($node['guest']) && isset($node['guest']['id']) && is_string($node['guest']['id'])) {
                $subjects[] = [self::SUBJECT_GUEST, $node['guest']['id']];
            }

            if (array_key_exists('guest_email', $node) && isset($node['id']) && is_string($node['id'])) {
                $subjects[] = [self::SUBJECT_QUOTE, $node['id']];
            }

            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($decoded);

        return array_values(array_unique($subjects, SORT_REGULAR));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $subjects
     */
    public function link(string $cacheKey, array $subjects): void
    {
        foreach ($subjects as [$type, $id]) {
            $this->withLock($type, $id, function (Repository $store, string $indexKey) use ($cacheKey): void {
                $keys = $store->get($indexKey);
                $keys = is_array($keys) ? $keys : [];

                if (! in_array($cacheKey, $keys, true)) {
                    $keys[] = $cacheKey;
                }

                $store->put($indexKey, $keys, self::TTL_SECONDS);
            });
        }
    }

    /**
     * Cancella le risposte salvate collegate agli ospiti o ai preventivi indicati.
     *
     * @param  iterable<string>  $ids
     * @return int voci di risposta cancellate
     */
    public function purge(string $type, iterable $ids): int
    {
        $removed = 0;

        foreach ($ids as $id) {
            $this->withLock($type, (string) $id, function (Repository $store, string $indexKey) use (&$removed): void {
                $keys = $store->get($indexKey);

                foreach (is_array($keys) ? $keys : [] as $cacheKey) {
                    if (is_string($cacheKey) && $store->forget($cacheKey)) {
                        $removed++;
                    }
                }

                $store->forget($indexKey);
            });
        }

        return $removed;
    }

    /**
     * @param  callable(Repository, string): void  $callback
     */
    private function withLock(string $type, string $id, callable $callback): void
    {
        $store = $this->store();
        $backend = $store->getStore();

        if (! $backend instanceof LockProvider) {
            throw new LogicException('Lo store dell\'Idempotency-Key deve supportare i lock (Redis).');
        }

        $indexKey = 'idempotency-subject:'.$type.':'.$id;
        $backend->lock($indexKey.':lock', self::LOCK_SECONDS)->block(self::WAIT_SECONDS, fn () => $callback($store, $indexKey));
    }
}
