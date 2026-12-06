<?php

namespace App\Services\Virtualization;

use RuntimeException;

/** A virtualization panel refused or failed a call. The message is safe to show to staff, not to clients. */
class VirtualizationException extends RuntimeException {}
