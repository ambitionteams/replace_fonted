<?php

namespace App\Console\Commands;

use App\Services\Security\Captcha;
use App\Support\Audit;
use Illuminate\Console\Command;

/** Recovery from the shell when nobody can sign in (for example the keys were deleted at Google). */
class CaptchaOff extends Command
{
    protected $signature = 'captcha:off';

    protected $description = 'Switch the login captcha off';

    public function handle(Captcha $captcha): int
    {
        $captcha->switch(false);
        Audit::log('settings.captcha_off', null, ['via' => 'cli']);
        $this->info('The login captcha is off.');

        return self::SUCCESS;
    }
}
