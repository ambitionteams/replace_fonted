<?php

namespace App\Services\Registrars;

/** The domain was bought, only the nameservers were refused afterwards: never report it as a failed purchase. */
class NameserversNotSet extends RegistrarException {}
