<?php

namespace JuggleGaming\OpenInIde\Http\Controllers;

use App\Enums\SubuserPermission;
use App\Exceptions\DisplayException;
use App\Facades\Activity;
use App\Models\ApiKey;
use App\Models\Server;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JuggleGaming\OpenInIde\Enums\Ide;
use JuggleGaming\OpenInIde\Services\HandoffService;
use JuggleGaming\OpenInIde\Services\PreferenceService;

/**
 * Exchanges a one-time code for an account API key.
 *
 * POST /open-in-ide/exchange with code, optionally server (the code is then only valid for that server) and device.
 * The same endpoint serves every IDE: the answer carries the fields the JetBrains plugin and the VS Code extension read.
 */
class ExchangeController
{
    public function __invoke(Request $request, HandoffService $handoff, PreferenceService $preferences): JsonResponse
    {
        $code = $request->input('code');
        $uuid = $request->input('server');
        $device = $request->input('device');

        if (!is_string($code) || ($uuid !== null && !is_string($uuid)) || ($device !== null && !is_string($device))) {
            return $this->error('The request is not valid.', 422);
        }

        // Checked before redeeming, so that a full key list does not use up the code.
        $grant = $this->authorize($handoff->peek($code), $uuid);
        if ($grant && $this->atKeyLimit($grant[0])) {
            return $this->limitError();
        }

        // One answer for every failure, so nothing can be learned about codes, users or servers.
        $grant = $this->authorize($handoff->redeem($code), $uuid);
        if (!$grant) {
            return $this->error('This link is no longer valid. Click "Open in IDE" in the panel again.', 403);
        }

        [$user, $server, $ide] = $grant;

        // createToken() checks the key limit once more, for a key created since the check above.
        try {
            $token = $user->createToken($this->memo($ide, $device), []);
        } catch (DisplayException $exception) {
            return $this->error($exception->getMessage(), 400);
        }

        Activity::event('user:api-key.create')
            ->actor($user)
            ->subject($token->accessToken)
            ->property('identifier', $token->accessToken->identifier)
            ->log();

        // The IDE has proven that it is installed on one of the user's computers.
        $preferences->markInstalled($user, $ide);

        return $this->json([
            'api_key' => $token->accessToken->identifier . $token->plainTextToken,
            'identifier' => $token->accessToken->identifier,
            'username' => $user->username,
            'user' => ['username' => $user->username],
            'server' => ['uuid' => $server->uuid, 'name' => $server->name],
        ]);
    }

    /**
     * @param  array{user_id: int, server_uuid: string, ide: string}|null  $grant
     * @return array{User, Server, Ide}|null
     */
    private function authorize(?array $grant, ?string $uuid): ?array
    {
        if (!$grant || ($uuid !== null && !hash_equals($grant['server_uuid'], $uuid))) {
            return null;
        }

        $user = User::find($grant['user_id']);
        $server = Server::where('uuid', $grant['server_uuid'])->first();
        $ide = Ide::tryFrom($grant['ide']);

        return $user && $server && $ide && $user->can(SubuserPermission::FileRead, $server) ? [$user, $server, $ide] : null;
    }

    private function memo(Ide $ide, ?string $device): string
    {
        // The computer's name, so devices can be told apart. Only harmless characters are kept.
        $device = trim(mb_substr(preg_replace('/[^\p{L}\p{N} ._\'’()-]+/u', '', (string) $device) ?? '', 0, 64));

        $memo = strtr((string) config('open-in-ide.key_memo', '{ide} ({device})'), [
            '{ide}' => $ide->getLabel(),
            '{device}' => $device,
        ]);

        // Leftovers of an empty device name, such as "VS Code ()".
        $memo = trim(preg_replace(['/\(\s*\)/u', '/\s+/u'], ['', ' '], $memo) ?? '', " \t-–—:|,");

        return mb_substr($memo !== '' ? $memo : $ide->getLabel(), 0, 100);
    }

    private function atKeyLimit(User $user): bool
    {
        $limit = config('panel.api.key_limit');

        return filled($limit) && $user->tokens()->where('key_type', ApiKey::TYPE_ACCOUNT)->count() >= (int) $limit;
    }

    private function limitError(): JsonResponse
    {
        return $this->error('Your account has reached its API key limit. Delete a key under API Keys in your panel profile, then click "Open in IDE" again.', 400);
    }

    private function error(string $detail, int $status): JsonResponse
    {
        // "error" for the JetBrains plugin, "errors" for the VS Code extension.
        return $this->json(['error' => $detail, 'errors' => [['detail' => $detail]]], $status);
    }

    /** @param array<string, mixed> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store']);
    }
}
