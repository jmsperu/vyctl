<?php

namespace Database\Seeders;

use App\Models\Node;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // Create demo node (uses DemoVyosClient, no real router needed)
        Node::updateOrCreate(
            ['host' => 'demo.vyctl.com'],
            [
                'name' => 'VyCTL Demo Router',
                'host' => 'demo.vyctl.com',
                'port' => 443,
                'api_key' => 'demo-key-not-real',
                'verify_ssl' => false,
                'is_default' => true,
                'is_demo' => true,
                'location' => 'Cloud',
                'latitude' => 37.7749,
                'longitude' => -122.4194,
                'version' => 'VyOS 1.4.1',
                'hostname_cache' => 'vyos-demo',
                'notes' => 'Demo instance — all data is simulated.',
            ]
        );

        // Create a demo admin account
        User::updateOrCreate(
            ['email' => 'demo@vyctl.com'],
            [
                'name' => 'Demo Admin',
                'email' => 'demo@vyctl.com',
                'password' => Hash::make('demo1234'),
                'role' => 'admin',
            ]
        );

        $this->command->info('Demo node and admin user seeded.');
        $this->command->info('  Login: demo@vyctl.com / demo1234');
    }
}
