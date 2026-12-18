<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\User;

abstract class Controller
{
    protected function user(): ?User
    {
        return auth()->user();
    }

    /** Tolak dengan 403 berbahasa Indonesia dan catat percobaan akses. */
    protected function ensure(bool $ok, string $what = 'melakukan tindakan ini'): void
    {
        if (! $ok) {
            AuditEvent::log('akses_ditolak', null, ['what' => $what, 'path' => request()->path()]);
            abort(403, 'Anda tidak berwenang '.$what.'.');
        }
    }
}
