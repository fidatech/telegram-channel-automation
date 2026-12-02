<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MakeAdmin extends Command
{
    protected $signature = 'app:admin {email} {--name=MASTAAN} {--password= : Leave empty to generate one} {--telegram=}';

    protected $description = 'Create or update a super administrator';

    public function handle(): int
    {
        $password = $this->option('password') ?: Str::password(20, symbols: false);
        $user = User::updateOrCreate(['email' => strtolower($this->argument('email'))], [
            'name' => $this->option('name'),
            'password' => $password,
            'is_active' => true,
            'telegram_username' => $this->option('telegram') ? ltrim($this->option('telegram'), '@') : null,
            'telegram_alerts' => (bool) $this->option('telegram'),
        ]);
        $user->syncRoles(['super_admin']);
        $this->info("Super administrator {$user->email} is ready.");
        if (! $this->option('password')) {
            $this->line("Password: $password");
        }

        return self::SUCCESS;
    }
}
