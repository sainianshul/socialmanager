<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Seed only the default Super Admin account (no dummy users on live/production).
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'superadmin@vyasacrm.com'],
            [
                'name'              => 'Super Admin',
                'phone'             => '9999999999',
                'password'          => Hash::make('gurgaon@9530'),
                'role'              => User::ROLE_ADMIN,
                'status'            => User::STATUS_ACTIVE,
                'phone_verified_at' => now(),
                'created_by'        => User::CREATED_BY_SELF,
            ]
        );
    }
}
