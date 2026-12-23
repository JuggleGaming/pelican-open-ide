<?php

namespace JuggleGaming\OpenInIde\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use JuggleGaming\OpenInIde\Enums\Ide;
use JuggleGaming\OpenInIde\Models\IdePreference;

/**
 * Which IDEs a user may pick, which of them they have installed and which one they always use.
 *
 * A browser cannot tell which programs are installed, so an IDE counts as installed once it has signed in to the
 * panel with a one-time code, or when the user ticks it in their profile.
 */
class PreferenceService
{
    /** @return Ide[] the IDEs the admin offers, in the enum's order */
    public function enabled(): array
    {
        $keys = array_map('trim', explode(',', (string) config('open-in-ide.enabled', '')));

        $enabled = array_values(array_filter(Ide::cases(), fn (Ide $ide) => in_array($ide->value, $keys, true)));

        return $enabled ?: [Ide::VsCode, Ide::Idea];
    }

    public function isEnabled(Ide $ide): bool
    {
        return in_array($ide, $this->enabled(), true);
    }

    /** @return Ide[] the installed IDEs that are enabled */
    public function installed(User $user): array
    {
        $installed = $this->find($user)->installed_ides ?? [];

        return array_values(array_filter($this->enabled(), fn (Ide $ide) => in_array($ide->value, $installed, true)));
    }

    /** @return Ide[] the IDEs the selection offers: the installed ones, or every enabled one while none is known */
    public function choices(User $user, bool $all = false): array
    {
        return $all ? $this->enabled() : ($this->installed($user) ?: $this->enabled());
    }

    /** The IDE the button opens without asking, if the user picked one and it is still enabled. */
    public function default(User $user): ?Ide
    {
        $ide = Ide::tryFrom((string) $this->find($user)->default_ide);

        return $ide && $this->isEnabled($ide) ? $ide : null;
    }

    public function setDefault(User $user, ?Ide $ide): void
    {
        $this->update($user, fn (IdePreference $preference) => $preference->default_ide = $ide?->value);

        if ($ide) {
            $this->markInstalled($user, $ide);
        }
    }

    /** @param Ide[] $ides */
    public function setInstalled(User $user, array $ides): void
    {
        $this->update($user, fn (IdePreference $preference) => $preference->installed_ides = array_values(array_unique(array_map(fn (Ide $ide) => $ide->value, $ides))));
    }

    public function markInstalled(User $user, Ide $ide): void
    {
        $this->update($user, function (IdePreference $preference) use ($ide) {
            $installed = $preference->installed_ides ?? [];
            if (!in_array($ide->value, $installed, true)) {
                $installed[] = $ide->value;
            }
            $preference->installed_ides = $installed;
        });
    }

    private function find(User $user): IdePreference
    {
        return IdePreference::firstWhere('user_id', $user->id) ?? new IdePreference(['user_id' => $user->id]);
    }

    /** @param callable(IdePreference): mixed $change */
    private function update(User $user, callable $change): void
    {
        DB::transaction(function () use ($user, $change) {
            $preference = IdePreference::where('user_id', $user->id)->lockForUpdate()->first() ?? new IdePreference(['user_id' => $user->id]);
            $change($preference);
            $preference->save();
        });
    }
}
