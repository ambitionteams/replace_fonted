<?php

namespace App\Mail\Concerns;

use Illuminate\Mail\Mailables\Headers;

/** A headline for the HTML version of a text mail. FormatOutgoingEmail prints it and removes the header before sending. */
trait HasTitle
{
    abstract protected function title(): string;

    public function headers(): Headers
    {
        return new Headers(text: ['X-Mail-Title' => $this->title()]);
    }
}
