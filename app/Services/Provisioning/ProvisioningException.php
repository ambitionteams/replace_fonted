<?php

namespace App\Services\Provisioning;

use RuntimeException;

/** A control panel refused or failed an action. The message is safe to show staff (no credentials). */
class ProvisioningException extends RuntimeException {}
