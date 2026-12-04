<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Flags (or unflags) existing users as their company's system admin. */
class SetSystemAdmin extends Command
{
    protected $signature = 'users:system-admin
                            {email? : The user to change}
                            {--all : Every user holding their company Admin role}
                            {--apply : With --all, save the changes instead of only listing them}
                            {--remove : With an email, remove the protection instead}';

    protected $description = 'Protect company admins from being changed by other users in their company';

    public function handle(): int
    {
        if ($this->option('all')) {
            if ($this->argument('email') || $this->option('remove')) {
                $this->error('--all cannot be combined with an email or --remove.');

                return self::FAILURE;
            }

            return $this->protectAll();
        }

        $user = User::where('email', (string) $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user with that email. Give an email, or use --all.');

            return self::FAILURE;
        }

        $protect = ! $this->option('remove');

        if ($protect && ! $user->holdsAdminRole()) {
            $this->error('That user does not hold their company\'s Admin role.');

            return self::FAILURE;
        }

        $user->forceFill(['is_system' => $protect])->save();

        $this->info($user->email.($protect ? ' is now a system admin.' : ' is no longer a system admin.'));

        return self::SUCCESS;
    }

    protected function protectAll(): int
    {
        $users = User::with(['roles', 'company'])
            ->where('is_super_admin', false)
            ->where('is_deleted', false)
            ->where('is_system', false)
            ->orderBy('company_id')
            ->orderBy('id')
            ->get()
            ->filter(fn (User $user) => $user->holdsAdminRole());

        if ($users->isEmpty()) {
            $this->info('No unprotected company admins found.');

            return self::SUCCESS;
        }

        $this->table(
            ['Company', 'Name', 'Email'],
            $users->map(fn (User $user) => [$user->company?->name, $user->name, $user->email])->all()
        );

        if (! $this->option('apply')) {
            $this->info("Preview only: {$users->count()} would be protected. Run again with --all --apply to save.");

            return self::SUCCESS;
        }

        $users->each(fn (User $user) => $user->forceFill(['is_system' => true])->save());

        $this->info("{$users->count()} admins are now system admins.");

        return self::SUCCESS;
    }
}
