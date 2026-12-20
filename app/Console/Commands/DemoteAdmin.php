<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoteAdmin extends Command
{
    /**
     * @var string
     */
    protected $signature = 'user:demote {email : E-mail of an admin}';

    /**
     * @var string
     */
    protected $description = 'Take the back-office (admin) access from a user, at once';

    public function handle(): int
    {
        return DB::transaction(function (): int {
            // Locked together: two commands at once cannot each take away "the other" admin.
            $admins = User::query()->where('role', Role::Admin)->orderBy('id')->lockForUpdate()->get();
            $user = User::findByEmail((string) $this->argument('email'));

            if ($user === null) {
                $this->components->error('No user found with that e-mail.');

                return self::FAILURE;
            }

            if (! $user->isAdmin()) {
                $this->components->info("{$user->email} is not an admin.");

                return self::SUCCESS;
            }

            if ($admins->count() === 1) {
                $this->components->error("{$user->email} is the only admin. Promote someone else first.");

                return self::FAILURE;
            }

            $user->demoteToCustomer();

            $this->components->info("{$user->email} is no longer an admin.");

            return self::SUCCESS;
        });
    }
}
