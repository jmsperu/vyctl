<?php

namespace Tests\Feature;

use App\Models\AlertHistory;
use App\Models\Node;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AlertTeamScopingTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;

    private User $admin;

    private Node $nodeA;

    private Node $nodeB;

    private AlertHistory $alertA;

    private AlertHistory $alertB;

    private int $ruleB;

    protected function setUp(): void
    {
        parent::setUp();

        // Operators must have 2FA set up to reach these pages.
        $twoFactor = ['role' => 'operator', 'two_factor_type' => 'totp', 'two_factor_confirmed_at' => now()];
        $this->userA = User::factory()->create($twoFactor);
        $userB = User::factory()->create($twoFactor);
        $this->admin = User::factory()->create(['role' => 'admin']);

        $this->nodeA = $this->makeNode($this->makeTeam($this->userA), 'node-a');
        $this->nodeB = $this->makeNode($this->makeTeam($userB), 'node-b');

        $ruleA = $this->makeRule($this->nodeA->id);
        $this->ruleB = $this->makeRule($this->nodeB->id);
        $this->alertA = $this->makeAlert($ruleA, $this->nodeA);
        $this->alertB = $this->makeAlert($this->ruleB, $this->nodeB);
    }

    public function test_history_only_contains_own_team_alerts(): void
    {
        $this->actingAs($this->userA)->getJson('/alerting/history')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->alertA->id);

        $this->actingAs($this->admin)->getJson('/alerting/history')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_other_team_alert_cannot_be_acknowledged_or_resolved(): void
    {
        $this->actingAs($this->userA)->postJson("/alerting/history/{$this->alertB->id}/acknowledge")->assertNotFound();
        $this->actingAs($this->userA)->postJson("/alerting/history/{$this->alertB->id}/resolve")->assertNotFound();

        $fresh = $this->alertB->fresh();
        $this->assertFalse((bool) $fresh->acknowledged);
        $this->assertFalse((bool) $fresh->resolved);

        $this->actingAs($this->userA)->postJson("/alerting/history/{$this->alertA->id}/acknowledge")->assertOk();
        $this->assertTrue((bool) $this->alertA->fresh()->acknowledged);
    }

    public function test_other_team_rule_cannot_be_changed_or_deleted(): void
    {
        $this->actingAs($this->userA)->put("/alerting/rules/{$this->ruleB}", ['enabled' => false])->assertNotFound();
        $this->actingAs($this->userA)->delete("/alerting/rules/{$this->ruleB}")->assertNotFound();

        $this->assertDatabaseHas('alert_rules', ['id' => $this->ruleB, 'enabled' => true]);
    }

    public function test_rule_cannot_target_other_team_node(): void
    {
        $channel = DB::table('notification_channels')->insertGetId($this->channelRow());

        $this->actingAs($this->userA)->post('/alerting/rules', [
            'name' => 'sneaky', 'metric' => 'cpu', 'operator' => 'gt', 'threshold' => 90,
            'node_id' => $this->nodeB->id, 'notification_channel_ids' => [$channel], 'severity' => 'info',
        ])->assertSessionHasErrors('node_id');

        $this->assertDatabaseMissing('alert_rules', ['name' => 'sneaky']);
    }

    public function test_only_admins_manage_global_rules(): void
    {
        $global = DB::table('alert_rules')->insertGetId([
            'name' => 'global cpu', 'metric' => 'cpu', 'operator' => 'gt', 'threshold' => 95,
            'node_id' => null, 'notification_channel_ids' => '[]', 'severity' => 'warning',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $channel = DB::table('notification_channels')->insertGetId($this->channelRow());

        $this->actingAs($this->userA)->delete("/alerting/rules/{$global}")->assertNotFound();
        $this->actingAs($this->userA)->post('/alerting/rules', [
            'name' => 'operator global', 'metric' => 'cpu', 'operator' => 'gt', 'threshold' => 90,
            'notification_channel_ids' => [$channel], 'severity' => 'info',
        ])->assertSessionHasErrors('node_id');
        $this->assertDatabaseHas('alert_rules', ['id' => $global]);
        $this->assertDatabaseMissing('alert_rules', ['name' => 'operator global']);

        $this->actingAs($this->admin)->post('/alerting/rules', [
            'name' => 'admin global', 'metric' => 'cpu', 'operator' => 'gt', 'threshold' => 90,
            'notification_channel_ids' => [$channel], 'severity' => 'info',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('alert_rules', ['name' => 'admin global', 'node_id' => null]);
    }

    private function channelRow(): array
    {
        $columns = DB::getSchemaBuilder()->getColumnListing('notification_channels');
        $row = ['name' => 'test', 'type' => 'email', 'config' => '{}', 'enabled' => true,
            'created_at' => now(), 'updated_at' => now()];

        return array_intersect_key($row, array_flip($columns));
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

    private function makeRule(int $nodeId): int
    {
        return DB::table('alert_rules')->insertGetId([
            'name' => 'cpu '.$nodeId, 'metric' => 'cpu', 'operator' => 'gt', 'threshold' => 90,
            'node_id' => $nodeId, 'notification_channel_ids' => '[]', 'severity' => 'warning',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeAlert(int $ruleId, Node $node): AlertHistory
    {
        $alert = new AlertHistory;
        $alert->forceFill([
            'alert_rule_id' => $ruleId, 'node_id' => $node->id, 'severity' => 'warning', 'metric' => 'cpu',
            'message' => 'high cpu', 'notified_channels' => '[]',
        ])->save();

        return $alert;
    }
}
