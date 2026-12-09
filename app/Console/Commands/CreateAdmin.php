<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('admin:create {email} {--name=Admin} {--password=}')]
#[Description('Create (or promote) an admin user')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        $password = $this->option('password') ?: $this->secret('Password (min 10 characters)');

        $v = Validator::make(['email' => $email, 'password' => $password], [
            'email' => ['required', 'email'], 'password' => ['required', 'string', 'min:10'],
        ]);
        if ($v->fails()) {
            $this->error(implode(' ', $v->errors()->all()));

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => $email]);
        $user->name = $user->name ?: $this->option('name');
        $user->password = $password;
        $user->is_admin = true;
        $user->save();

        $this->info("Admin ready: {$email}");

        return self::SUCCESS;
    }
}
