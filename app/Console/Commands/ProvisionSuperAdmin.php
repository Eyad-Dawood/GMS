<?php

namespace App\Console\Commands;

use App\Enums\Auth\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class ProvisionSuperAdmin extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'gms:provision-super-admin
        {--name= : Full name of the SuperAdmin}
        {--email= : Email address of the SuperAdmin}
        {--password= : Initial password for the SuperAdmin (min 8 characters)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Privately provision a named SaaS SuperAdmin account.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask('SuperAdmin full name')));
        $email = mb_strtolower(trim((string) ($this->option('email') ?: $this->ask('SuperAdmin email address'))));
        $password = (string) ($this->option('password') ?: $this->secret('SuperAdmin password'));

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->error('An account with that email address already exists. Refusing to overwrite or elevate.');

            return self::FAILURE;
        }

        $superAdmin = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => UserRole::SUPER_ADMIN,
            'gym_id' => null,
        ]);
        $superAdmin->forceFill(['email_verified_at' => now()])->save();

        $this->info("SuperAdmin provisioned (#{$superAdmin->id}) for {$superAdmin->email}.");

        return self::SUCCESS;
    }
}
