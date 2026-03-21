<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Create teams table
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->integer('max_nodes')->default(5);
            $table->timestamps();
        });

        // 2. Create team_user pivot table
        Schema::create('team_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('operator'); // owner, admin, operator, readonly
            $table->timestamps();

            $table->unique(['team_id', 'user_id']);
        });

        // 3. Add team_id to nodes
        Schema::table('nodes', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
        });

        // 4. Migrate existing data: create a team for each user that has nodes
        $users = \App\Models\User::whereHas('nodes')->get();
        foreach ($users as $user) {
            $team = \App\Models\Team::create([
                'name' => $user->name . "'s Team",
                'slug' => $user->slug ?? \App\Models\Team::generateSlug($user->name),
                'owner_id' => $user->id,
                'max_nodes' => $user->max_nodes ?? 5,
            ]);

            // Add user as team owner
            $team->members()->attach($user->id, ['role' => 'owner']);

            // Move user's nodes to the team
            \App\Models\Node::where('user_id', $user->id)->update(['team_id' => $team->id]);
        }

        // Also create teams for users without nodes (so everyone has a team)
        $usersWithoutNodes = \App\Models\User::whereDoesntHave('nodes')->get();
        foreach ($usersWithoutNodes as $user) {
            $team = \App\Models\Team::create([
                'name' => $user->name . "'s Team",
                'slug' => $user->slug ?? \App\Models\Team::generateSlug($user->name),
                'owner_id' => $user->id,
                'max_nodes' => $user->max_nodes ?? 5,
            ]);

            $team->members()->attach($user->id, ['role' => 'owner']);
        }
    }

    public function down(): void
    {
        Schema::table('nodes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('team_id');
        });

        Schema::dropIfExists('team_user');
        Schema::dropIfExists('teams');
    }
};
