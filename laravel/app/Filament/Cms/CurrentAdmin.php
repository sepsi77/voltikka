<?php

namespace App\Filament\Cms;

use App\Models\User;
use App\Services\Cms\Actor;
use Filament\Facades\Filament;

/** The signed-in administrator as the author of a CMS change. */
final class CurrentAdmin
{
    public static function actor(): Actor
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->canAccessPanel(Filament::getPanel('admin')), 403);

        return Actor::admin($user->name);
    }
}
