<?php

namespace JuggleGaming\OpenInIde\Services;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use JuggleGaming\OpenInIde\Enums\Ide;

/**
 * One-time codes that let an IDE obtain an API key. Only a hash of each code is stored.
 */
class HandoffService
{
    public const CODE_LENGTH = 64;

    /**
     * The address that opens the server in the IDE and signs the IDE in.
     *
     * @param  string  $path  folder or file inside the server
     */
    public function createLink(User $user, Server $server, Ide $ide, string $path = '/', bool $isFile = false): string
    {
        return $ide->getUrl(
            rtrim((string) config('app.url'), '/'),
            $server->uuid,
            $this->issue($user, $server, $ide),
            $this->normalizePath($path),
            $isFile,
        );
    }

    public function issue(User $user, Server $server, Ide $ide): string
    {
        $code = Str::random(self::CODE_LENGTH);

        Cache::put(self::cacheKey($code), [
            'user_id' => $user->id,
            'server_uuid' => $server->uuid,
            'ide' => $ide->value,
        ], now()->addSeconds(max(10, (int) config('open-in-ide.code_ttl', 120))));

        return $code;
    }

    /**
     * Looks at a code without using it up.
     *
     * @return array{user_id: int, server_uuid: string, ide: string}|null
     */
    public function peek(string $code): ?array
    {
        return $this->isWellFormed($code) ? Cache::get(self::cacheKey($code)) : null;
    }

    /**
     * Uses up a code. The lock makes sure that only one of several simultaneous requests gets it.
     *
     * @return array{user_id: int, server_uuid: string, ide: string}|null
     */
    public function redeem(string $code): ?array
    {
        if (!$this->isWellFormed($code)) {
            return null;
        }

        $key = self::cacheKey($code);

        return Cache::lock("$key:lock", 10)->get(fn () => Cache::pull($key)) ?: null;
    }

    public function isWellFormed(string $code): bool
    {
        return strlen($code) === self::CODE_LENGTH && ctype_alnum($code);
    }

    public static function cacheKey(string $code): string
    {
        return 'open-in-ide:code:' . hash('sha256', $code);
    }

    private function normalizePath(string $path): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);

                continue;
            }
            $parts[] = $part;
        }

        return '/' . implode('/', $parts);
    }
}
