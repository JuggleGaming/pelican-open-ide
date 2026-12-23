<?php

namespace JuggleGaming\OpenInIde\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property ?string $default_ide the IDE the button always opens, or null to ask every time
 * @property ?string[] $installed_ides the IDEs the user has, offered in the selection
 */
class IdePreference extends Model
{
    protected $table = 'open_in_ide_preferences';

    protected $fillable = ['user_id', 'default_ide', 'installed_ides'];

    protected function casts(): array
    {
        return [
            'installed_ides' => 'array',
        ];
    }
}
