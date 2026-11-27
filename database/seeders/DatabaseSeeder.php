<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(AccessControlSeeder::class);

        $users = [
            // Super Admin
            [
                'name' => 'Paint',
                'email' => 'paint@gmail.com',
                'role' => 'super-admin',
            ],

            // Admins
            [
                'name' => 'Saul',
                'email' => 'saul@gmail.com',
                'role' => 'admin',
            ],
            [
                'name' => 'Cinthia',
                'email' => 'cinthia@gmail.com',
                'role' => 'admin',
            ],

            // Clients
            [
                'name' => 'Pepe',
                'email' => 'client1@gmail.com',
                'role' => 'client',
            ],
            [
                'name' => 'Rebeca',
                'email' => 'client2@gmail.com',
                'role' => 'client',
            ],
            [
                'name' => 'Kelly',
                'email' => 'client3@gmail.com',
                'role' => 'client',
            ],
        ];

        foreach ($users as $data) {
            $user = User::query()->firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => '123456789',
                ]
            );

            if ($user->wasRecentlyCreated) {
                $user->forceFill([
                    'email_verified_at' => now(),
                ])->save();
            }

            $user->assignRole($data['role']);
        }
    }
}
