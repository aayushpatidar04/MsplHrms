<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateAdministrator extends Command
{
    protected $signature = 'hrms:admin {email} {--name=System Administrator}';

    protected $description = 'Create the first System Administrator. The password is typed, never passed as an argument.';

    public function handle(): int
    {
        $email = Str::lower($this->argument('email'));
        if (User::query()->where('email', $email)->exists()) {
            $user = User::query()->where('email', $email)->first();
            if ($this->confirm("$email already has a login. Give it the System Administrator role?")) {
                $user->assignRole('system_admin');
                $user->dataScopes()->firstOrCreate(['scope_type' => 'company_all']);
                $this->info('Done.');
            }

            return self::SUCCESS;
        }
        $password = $this->secret('Password (at least 12 characters, letters and numbers)');
        $check = Validator::make(['email' => $email, 'password' => $password, 'password_confirmation' => $this->secret('Repeat the password')], ['email' => 'required|email', 'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()]]);
        if ($check->fails()) {
            collect($check->errors()->all())->each(fn ($e) => $this->error($e));

            return self::FAILURE;
        }
        $user = User::query()->create(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);
        $user->assignRole('system_admin');
        $user->dataScopes()->create(['scope_type' => 'company_all']);
        $this->info('System Administrator created. Two-step sign-in is requested at first login.');

        return self::SUCCESS;
    }
}
