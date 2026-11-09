<?php

namespace App\Domain\Communications;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Casella di anteprima delle email (6.1), consultabile su /dev/mail. Tiene gli ultimi `limit`
 * messaggi e non oltre 30 giorni (categoria G di 09).
 *
 * - In locale (APP_ENV=local): un file JSON per messaggio in storage/app/mail-preview.
 * - Nello staging dimostrativo (APP_ENV=staging e MAIL_PREVIEW_STAGING=true, ADR-0021): stessi
 *   messaggi in uno store della cache (Redis, MAIL_PREVIEW_STORE), condiviso tra il servizio web che
 *   mostra la casella e il worker che invia le email. Le email non escono mai.
 * - Mai in testing (salvo che un test cambi l'ambiente) e mai in produzione.
 */
final class MailPreviewBox
{
    private const MAX_AGE_DAYS = 30;

    private const INDEX_KEY = 'mail-preview:index';

    public function __construct(
        private readonly Application $app,
        private readonly Filesystem $files,
        private readonly string $directory,
        private readonly int $limit = 200,
        private readonly ?Repository $cache = null,
    ) {}

    public function enabled(): bool
    {
        if ($this->app->environment('local')) {
            return (bool) config('mail.preview.enabled', true);
        }

        return $this->app->environment('staging') && (bool) config('mail.preview.staging', false);
    }

    public function store(Email $email, ?string $category): string
    {
        $id = (string) Str::ulid();
        $message = [
            'id' => $id,
            'sent_at' => Carbon::now('UTC')->toIso8601String(),
            'category' => $category,
            'from' => array_values(array_map(fn (Address $a): string => $a->toString(), $email->getFrom())),
            'to' => array_values(array_map(fn (Address $a): string => $a->toString(), $email->getTo())),
            'reply_to' => array_values(array_map(fn (Address $a): string => $a->toString(), $email->getReplyTo())),
            'subject' => (string) $email->getSubject(),
            'text' => (string) $email->getTextBody(),
        ];

        if ($this->cache !== null) {
            $this->cacheStore($message);

            return $id;
        }

        $this->files->ensureDirectoryExists($this->directory);
        $this->files->put($this->path($id), (string) json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        $this->prune();

        return $id;
    }

    /**
     * Messaggi dal più recente.
     *
     * @return list<array{id: string, sent_at: string, category: ?string, from: list<string>, to: list<string>, reply_to: list<string>, subject: string, text: string}>
     */
    public function all(): array
    {
        $messages = [];

        if ($this->cache !== null) {
            foreach ($this->cacheIndex() as $id) {
                $message = $this->cacheFind($id);

                if ($message !== null) {
                    $messages[] = $message;
                }
            }

            return $messages;
        }

        foreach ($this->paths() as $path) {
            $decoded = json_decode((string) $this->files->get($path), true);

            if (is_array($decoded)) {
                /** @var array{id: string, sent_at: string, category: ?string, from: list<string>, to: list<string>, reply_to: list<string>, subject: string, text: string} $decoded */
                $messages[] = $decoded;
            }
        }

        return $messages;
    }

    /**
     * @return array{id: string, sent_at: string, category: ?string, from: list<string>, to: list<string>, reply_to: list<string>, subject: string, text: string}|null
     */
    public function find(string $id): ?array
    {
        if (! Str::isUlid($id)) {
            return null;
        }

        if ($this->cache !== null) {
            return $this->cacheFind($id);
        }

        if (! $this->files->exists($this->path($id))) {
            return null;
        }

        /** @var array{id: string, sent_at: string, category: ?string, from: list<string>, to: list<string>, reply_to: list<string>, subject: string, text: string}|null $decoded */
        $decoded = json_decode((string) $this->files->get($this->path($id)), true);

        return is_array($decoded) ? $decoded : null;
    }

    public function clear(): void
    {
        if ($this->cache !== null) {
            $cache = $this->cache;
            $this->withIndexLock(function () use ($cache): void {
                foreach ($this->cacheIndex() as $id) {
                    $cache->forget($this->cacheKey($id));
                }

                $cache->forget(self::INDEX_KEY);
            });

            return;
        }

        foreach ($this->paths() as $path) {
            $this->files->delete($path);
        }
    }

    /**
     * @param  array{id: string, sent_at: string, category: ?string, from: list<string>, to: list<string>, reply_to: list<string>, subject: string, text: string}  $message
     */
    private function cacheStore(array $message): void
    {
        $cache = $this->cache;

        if ($cache === null) {
            return;
        }

        $ttl = self::MAX_AGE_DAYS * 86400;
        $cache->put($this->cacheKey($message['id']), $message, $ttl);

        $this->withIndexLock(function () use ($cache, $message, $ttl): void {
            $index = [$message['id'], ...$this->cacheIndex()];

            foreach (array_slice($index, $this->limit) as $dropped) {
                $cache->forget($this->cacheKey($dropped));
            }

            $cache->put(self::INDEX_KEY, array_slice($index, 0, $this->limit), $ttl);
        });
    }

    /** @return list<string> */
    private function cacheIndex(): array
    {
        $index = $this->cache?->get(self::INDEX_KEY);

        return is_array($index) ? array_values(array_filter($index, 'is_string')) : [];
    }

    /**
     * @return array{id: string, sent_at: string, category: ?string, from: list<string>, to: list<string>, reply_to: list<string>, subject: string, text: string}|null
     */
    private function cacheFind(string $id): ?array
    {
        $message = $this->cache?->get($this->cacheKey($id));

        /** @var array{id: string, sent_at: string, category: ?string, from: list<string>, to: list<string>, reply_to: list<string>, subject: string, text: string}|null $message */
        return is_array($message) ? $message : null;
    }

    private function cacheKey(string $id): string
    {
        return 'mail-preview:message:'.$id;
    }

    private function withIndexLock(callable $callback): void
    {
        $backend = $this->cache?->getStore();

        if (! $backend instanceof LockProvider) {
            throw new LogicException('Lo store della casella di anteprima deve supportare i lock (Redis).');
        }

        $backend->lock(self::INDEX_KEY.':lock', 10)->block(5, $callback);
    }

    private function prune(): void
    {
        // Orologio di sistema, lo stesso delle date dei file.
        $cutoff = time() - self::MAX_AGE_DAYS * 86400;

        foreach ($this->paths() as $position => $path) {
            if ($position >= $this->limit || $this->files->lastModified($path) < $cutoff) {
                $this->files->delete($path);
            }
        }
    }

    /**
     * File dal più recente: il nome è un ULID, ordinabile nel tempo.
     *
     * @return list<string>
     */
    private function paths(): array
    {
        if (! $this->files->isDirectory($this->directory)) {
            return [];
        }

        $paths = $this->files->glob($this->directory.DIRECTORY_SEPARATOR.'*.json');
        rsort($paths);

        return $paths;
    }

    private function path(string $id): string
    {
        return $this->directory.DIRECTORY_SEPARATOR.$id.'.json';
    }
}
