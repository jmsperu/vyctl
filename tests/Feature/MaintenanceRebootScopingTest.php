<?php

namespace Tests\Feature;

use App\Models\MaintenanceWindow;
use App\Models\Node;
use App\Models\NotificationChannel;
use App\Models\ScheduledReboot;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Nodes here are fake records in a test database. Nothing is rebooted:
 * scheduling only writes a pending row, and no scheduler runs in tests.
 */
class MaintenanceRebootScopingTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;

    private User $readonly;

    private User $admin;

    private Node $nodeA;

    private Node $nodeB;

    protected function setUp(): void
    {
        parent::setUp();

        // Non-admins must have 2FA set up to reach these pages.
        $twoFactor = ['two_factor_type' => 'totp', 'two_factor_confirmed_at' => now()];
        $this->userA = User::factory()->create(['role' => 'operator'] + $twoFactor);
        $userB = User::factory()->create(['role' => 'operator'] + $twoFactor);
        $this->readonly = User::factory()->create(['role' => 'readonly'] + $twoFactor);
        $this->admin = User::factory()->create(['role' => 'admin']);

        $teamA = $this->makeTeam($this->userA);
        $teamA->members()->attach($this->readonly->id, ['role' => 'member']);
        $this->nodeA = $this->makeNode($teamA, 'node-a');
        $this->nodeB = $this->makeNode($this->makeTeam($userB), 'node-b');
    }

    public function test_reboot_cannot_be_scheduled_on_other_team_node(): void
    {
        $this->actingAs($this->userA)->postJson('/scheduled-reboots', [
            'node_id' => $this->nodeB->id, 'scheduled_at' => now()->addDay()->toDateTimeString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('node_id');

        $this->assertDatabaseMissing('scheduled_reboots', ['node_id' => $this->nodeB->id]);

        $this->actingAs($this->userA)->postJson('/scheduled-reboots', [
            'node_id' => $this->nodeA->id, 'scheduled_at' => now()->addDay()->toDateTimeString(),
        ])->assertCreated();
    }

    public function test_other_team_reboot_is_hidden_and_cannot_be_cancelled(): void
    {
        $rebootB = $this->makeReboot($this->nodeB);
        $rebootA = $this->makeReboot($this->nodeA);

        $this->actingAs($this->userA)->getJson('/scheduled-reboots')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $rebootA->id);

        $this->actingAs($this->userA)->postJson("/scheduled-reboots/{$rebootB->id}/cancel")->assertNotFound();
        $this->assertSame('pending', $rebootB->fresh()->status);

        $this->actingAs($this->admin)->getJson('/scheduled-reboots')->assertOk()->assertJsonCount(2);
    }

    public function test_maintenance_window_scoped_to_own_team(): void
    {
        $this->actingAs($this->userA)->postJson('/maintenance-windows', $this->window($this->nodeB->id))
            ->assertUnprocessable()->assertJsonValidationErrors('node_id');
        $this->actingAs($this->userA)->postJson('/maintenance-windows', $this->window(null))
            ->assertUnprocessable()->assertJsonValidationErrors('node_id');
        $this->assertDatabaseCount('maintenance_windows', 0);

        $this->actingAs($this->userA)->postJson('/maintenance-windows', $this->window($this->nodeA->id))->assertCreated();
        $this->actingAs($this->admin)->postJson('/maintenance-windows', $this->window(null))->assertCreated();

        $windowB = MaintenanceWindow::create($this->window($this->nodeB->id) + ['created_by' => $this->admin->id]);
        $global = MaintenanceWindow::where('node_id', null)->first();

        // Operator sees own window and the all-nodes window, not team B's.
        $this->actingAs($this->userA)->getJson('/maintenance-windows')->assertOk()->assertJsonCount(2);
        $this->actingAs($this->userA)->deleteJson("/maintenance-windows/{$windowB->id}")->assertNotFound();
        $this->actingAs($this->userA)->deleteJson("/maintenance-windows/{$global->id}")->assertNotFound();
        $this->assertDatabaseCount('maintenance_windows', 3);
    }

    public function test_readonly_user_cannot_create_or_delete_maintenance_windows(): void
    {
        $window = MaintenanceWindow::create($this->window($this->nodeA->id) + ['created_by' => $this->admin->id]);

        $this->actingAs($this->readonly)->postJson('/maintenance-windows', $this->window($this->nodeA->id))->assertForbidden();
        $this->actingAs($this->readonly)->deleteJson("/maintenance-windows/{$window->id}")->assertForbidden();
        $this->assertDatabaseCount('maintenance_windows', 1);
    }

    public function test_alerting_page_does_not_send_channel_secrets(): void
    {
        NotificationChannel::create([
            'name' => 'slack', 'type' => 'slack', 'enabled' => true,
            'config' => ['webhook_url' => 'https://hooks.example.test/SECRET-TOKEN'],
        ]);

        $this->withoutVite();

        foreach ([$this->readonly, $this->admin] as $user) {
            $this->actingAs($user)->get('/alerting')
                ->assertOk()
                ->assertDontSee('SECRET-TOKEN', false);
        }
    }

    private function window(?int $nodeId): array
    {
        return [
            'title' => 'Upgrade', 'node_id' => $nodeId,
            'starts_at' => now()->addHour()->toDateTimeString(),
            'ends_at' => now()->addHours(2)->toDateTimeString(),
        ];
    }

    private function makeReboot(Node $node): ScheduledReboot
    {
        return ScheduledReboot::create([
            'node_id' => $node->id, 'scheduled_at' => now()->addDay(),
            'created_by' => $this->admin->id, 'status' => 'pending',
        ]);
    }

    private function makeTeam(User $owner): Team
    {
        $team = Team::create(['name' => 'Team '.$owner->id, 'slug' => Str::random(10), 'owner_id' => $owner->id]);
        $team->members()->attach($owner->id, ['role' => 'owner']);

        return $team;
    }

    private function makeNode(Team $team, string $name): Node
    {
        $node = new Node;
        $node->forceFill([
            'name' => $name, 'host' => '192.0.2.1', 'port' => 443, 'api_key' => 'test',
            'team_id' => $team->id, 'user_id' => $team->owner_id,
        ])->save();

        return $node;
    }
}
