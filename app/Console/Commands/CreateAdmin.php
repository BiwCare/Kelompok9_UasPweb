<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create';

    protected $description = 'Create or promote an administrator account';

    public function handle(): int
    {
        $name = $this->ask('Nama admin');
        $email = $this->ask('Email admin');

        $validator = Validator::make(
            compact('name', 'email'),
            [
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'email', 'max:255'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $admin = User::firstOrNew(['email' => $validator->validated()['email']]);
        $isNew = ! $admin->exists;
        $updatePassword = $isNew || $this->confirm('Perbarui kata sandi admin?', false);

        if ($updatePassword) {
            $password = $this->secret('Kata sandi admin (minimal 8 karakter)');
            $confirmation = $this->secret('Ulangi kata sandi');

            $passwordValidator = Validator::make(
                compact('password', 'confirmation'),
                [
                    'password' => ['required', Password::min(8)],
                    'confirmation' => ['required', 'same:password'],
                ],
            );

            if ($passwordValidator->fails()) {
                foreach ($passwordValidator->errors()->all() as $error) {
                    $this->components->error($error);
                }

                return self::FAILURE;
            }
        }

        $admin->name = $name;
        $admin->role = 'admin';
        if ($updatePassword) {
            $admin->password = Hash::make($password);
        }
        if ($isNew) {
            $admin->email_verified_at = now();
        }
        $admin->save();

        $this->components->info(match (true) {
            $isNew => 'Akun admin berhasil dibuat.',
            $updatePassword => 'Akun admin berhasil diperbarui.',
            default => 'Akun diubah menjadi admin tanpa mengganti kata sandinya.',
        });

        return self::SUCCESS;
    }
}
