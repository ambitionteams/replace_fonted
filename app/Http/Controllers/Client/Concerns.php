<?php

namespace App\Http\Controllers\Client;

use Illuminate\Database\Eloquent\Model;

/** Client-area records are private: another account's id answers 404, never 403, so ids can't be probed. */
trait Concerns
{
    protected function own(Model $record): void
    {
        abort_unless((int) $record->getAttribute('user_id') === (int) auth()->id(), 404);
    }
}
