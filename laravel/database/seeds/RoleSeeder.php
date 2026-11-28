<?php

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    private $roles =
    [
        'admin',
        'volunteer',
        'medical',
        'fire',
        'banned',
        'ranger',
        'ranger-khaki',
        'event-admin',
        'department-lead',
        'photography',
        'board-member',
    ];

    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // firstOrCreate only adds roles that are missing, so this is safe to
        // run on any database, including production, as often as you like.
        // (The old version used the factory() helper, removed in Laravel 8.)
        foreach ($this->roles as $name)
        {
            $role = Role::firstOrCreate(['name' => $name]);

            $this->command->info($role->wasRecentlyCreated
                ? "New role created: {$name}"
                : "Role already exists: {$name}");
        }
    }
}
