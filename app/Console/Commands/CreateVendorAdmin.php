<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateVendorAdmin extends Command
{
    protected $signature = 'vendor-admin:create
                            {--name= : Display name}
                            {--email= : Login email}
                            {--password= : Password; omit it to enter securely}
                            {--role=super_admin : admin or super_admin}
                            {--force : Update an existing account with the same email}';

    protected $description = 'Create or update a secure Vendor Portal administrator';

    public function handle(): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask('Name')));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email'))));
        $password = (string) ($this->option('password') ?: $this->secret('Password'));
        $role = strtolower(trim((string) $this->option('role')));

        $validator = Validator::make(
            compact('name', 'email', 'password', 'role'),
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'password' => [
                    'required',
                    'string',
                    Password::min(12)->mixedCase()->numbers()->symbols(),
                ],
                'role' => ['required', 'in:admin,super_admin'],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user !== null && ! $this->option('force')) {
            $this->error('A user with this email already exists. Use --force to update it.');

            return self::FAILURE;
        }

        $attributes = [
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => $role,
            'is_active' => true,
        ];

        if ($user === null) {
            $user = User::query()->create($attributes);
            $action = 'created';
        } else {
            $user->forceFill($attributes)->save();
            $action = 'updated';
        }

        $this->info("Vendor administrator {$action}: {$user->email} ({$user->role})");

        return self::SUCCESS;
    }
}
