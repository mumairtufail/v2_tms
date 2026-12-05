<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\RolePermissionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fixes data left by old faults: companies without their default Admin or driver
 * role, and users linked to another company's role.
 *
 * Only reports by default; nothing is written without --apply.
 */
class RepairCompanyRoles extends Command
{
    protected $signature = 'roles:repair {--apply : Write the changes. Without it, only report them}';

    protected $description = 'Create missing company Admin and driver roles and move users off other companies\' roles';

    public function handle(RolePermissionService $roles): int
    {
        $apply = (bool) $this->option('apply');
        $manual = [];

        DB::transaction(function () use ($roles, $apply, &$manual) {
            $this->createMissingAdminRoles($roles, $apply);
            $this->createMissingDriverRoles($roles, $apply);
            $this->moveMisassignedUsers($roles, $apply, $manual);
        });

        if ($manual !== []) {
            $this->warn('Left unchanged, no matching role in their company (check by hand):');
            foreach ($manual as $line) {
                $this->line($line);
            }
        }

        $this->newLine();
        $this->info($apply ? 'Changes saved.' : 'Preview only, nothing was changed. Run again with --apply to save.');

        return self::SUCCESS;
    }

    protected function createMissingAdminRoles(RolePermissionService $roles, bool $apply): void
    {
        $this->info('Companies without an Admin role:');

        $missing = $this->companies()->reject(fn (Company $company) => $roles->findAdminRole($company->id));

        foreach ($missing as $company) {
            $this->line("  #{$company->id} {$company->name}");

            if ($apply) {
                $roles->ensureAdminRole($company->id);
            }
        }

        if ($missing->isEmpty()) {
            $this->line('  none');
        }
    }

    protected function createMissingDriverRoles(RolePermissionService $roles, bool $apply): void
    {
        $this->info('Companies without a driver role:');

        $missing = $this->companies()
            ->reject(fn (Company $company) => Role::where('company_id', $company->id)->where('name', 'driver')->exists());

        foreach ($missing as $company) {
            $this->line("  #{$company->id} {$company->name}");

            if ($apply) {
                $roles->ensureDriverRole($company->id);
            }
        }

        if ($missing->isEmpty()) {
            $this->line('  none');
        }
    }

    /** Every live company except the system one, which only holds the super admin role. */
    protected function companies()
    {
        return Company::where('is_deleted', false)
            ->whereNotIn('id', Role::where('name', 'super_admin')->select('company_id'))
            ->orderBy('id')
            ->get();
    }

    protected function moveMisassignedUsers(RolePermissionService $roles, bool $apply, array &$manual): void
    {
        $this->info('Users linked to another company\'s role:');
        $found = 0;

        foreach (User::where('is_super_admin', false)->with('roles')->orderBy('id')->get() as $user) {
            foreach ($user->roles->where('company_id', '!=', $user->company_id) as $wrong) {
                $found++;
                $label = "  user #{$user->id} {$user->email} (company {$user->company_id}): "
                    ."{$wrong->name} #{$wrong->id} of company {$wrong->company_id}";

                $name = Role::normaliseName($wrong->name);

                if (! $user->company_id || $name === 'super_admin') {
                    $manual[] = $label;

                    continue;
                }

                // In a preview, a role that --apply would create is still null.
                if ($wrong->is_system || in_array($name, ['admin', 'company_admin'], true)) {
                    $target = $apply ? $roles->ensureAdminRole($user->company_id) : $roles->findAdminRole($user->company_id);
                    $targetName = $target?->name ?? 'company_admin (new)';
                } else {
                    $target = Role::where('company_id', $user->company_id)->where('name', $wrong->name)->first();

                    if (! $target && $name !== 'driver') {
                        $manual[] = $label;

                        continue;
                    }

                    if (! $target && $apply) {
                        $target = $roles->ensureDriverRole($user->company_id);
                    }

                    $targetName = $target?->name ?? 'driver (new)';
                }

                $this->line("{$label} -> {$targetName}".($target ? " #{$target->id}" : ''));

                if ($apply) {
                    $user->roles()->detach($wrong->id);
                    $user->roles()->syncWithoutDetaching([$target->id]);
                }
            }
        }

        if ($found === 0) {
            $this->line('  none');
        }
    }
}
