<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Creates a staff account or changes a user's role (the first administrator is made here). */
class AdminUser extends Command
{
    protected $signature = 'admin:user {email} {--role=admin : client, support, billing or admin} {--name= : Name for a new account}';

    protected $description = 'Create a staff account or change a user\'s role';

    public function handle(): int
    {
        $role = (string) $this->option('role');
        if (! array_key_exists($role, User::ROLES)) {
            $this->error('Role must be one of: '.implode(', ', array_keys(User::ROLES)));

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::where('email', $email)->first();
        $password = null;
        if (! $user) {
            $password = Str::password(20);
            $user = User::create(['email' => $email, 'name' => $this->option('name') ?: Str::before($email, '@'), 'password' => $password]);
        }
        $user->forceFill(['role' => $role, 'status' => 'active', 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        Audit::log('user.role_changed', $user, ['role' => $role, 'via' => 'console']);

        $this->info("{$email} is now ".User::ROLES[$role].'.');
        if ($password) {
            $this->line("Temporary password: {$password}");
            $this->line('Log in, change it under Account, and turn on two-factor under Security (required for /admin).');
        }

        return self::SUCCESS;
    }
}
