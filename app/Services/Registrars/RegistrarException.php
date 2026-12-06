<?php

namespace App\Services\Registrars;

use RuntimeException;

/** A registrar refused or failed an action. The message is safe to show staff (no credentials). */
class RegistrarException extends RuntimeException {}
