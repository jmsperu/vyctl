<?php

namespace Tests\Feature;

use App\Models\AlertHistory;
use App\Models\ApiToken;
use App\Models\Node;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiTeamScopingTest extends TestCase
{
    use RefreshDatabase;

    private Node $nodeA;

    private Node $nodeB;

    private string $tokenA;

    private string $tokenAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $userA = User::factory()->create(['role' => 'operator']);
        $userB = User::factory()->create(['role' => 'operator']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->nodeA = $this->makeNode($this->makeTeam($userA), 'node-a');
        $this->nodeB = $this->makeNode($this->makeTeam($userB), 'node-b');

        $this->tokenA = $this->makeToken($userA);
        $this->tokenAdmin = $this->makeToken($admin);
    }

    public function test_node_list_only_contains_own_team_nodes(): void
    {
        $this->api($this->tokenA)->getJson('/api/v1/nodes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->nodeA->id);
    }

    public function test_admin_sees_every_node(): void
    {
        $this->api($this->tokenAdmin)->getJson('/api/v1/nodes')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_other_team_node_endpoints_return_404(): void
    {
        foreach (['', '/status', '/interfaces', '/system', '/routes', '/connections', '/firewall'] as $suffix) {
            $this->api($this->tokenA)->getJson("/api/v1/nodes/{$this->nodeB->id}{$suffix}")
                ->assertNotFound();
        }
    }

    public function test_own_node_is_readable(): void
    {
        $this->api($this->tokenA)->getJson("/api/v1/nodes/{$this->nodeA->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'node-a');
    }

    public function test_alerts_are_scoped_and_other_team_alert_cannot_be_acknowledged(): void
    {
        $ruleId = DB::table('alert_rules')->insertGetId([
            'name' => 'cpu', 'metric' => 'cpu', 'operator' => 'gt', 'threshold' => 90,
            'notification_channel_ids' => '[]', 'severity' => 'warning',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $alertA = $this->makeAlert($ruleId, $this->nodeA);
        $alertB = $this->makeAlert($ruleId, $this->nodeB);

        $this->api($this->tokenA)->getJson('/api/v1/alerts')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $alertA->id);

        $this->api($this->tokenA)->getJson('/api/v1/alerts/active')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->api($this->tokenA)->postJson("/api/v1/alerts/{$alertB->id}/acknowledge")
            ->assertNotFound();
        $this->assertFalse((bool) $alertB->fresh()->acknowledged);

        $this->api($this->tokenA)->postJson("/api/v1/alerts/{$alertA->id}/acknowledge")
            ->assertOk();
        $this->assertTrue((bool) $alertA->fresh()->acknowledged);

        $this->api($this->tokenAdmin)->getJson('/api/v1/alerts')
            ->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_alert_limit_is_capped_at_500(): void
    {
        $ruleId = DB::table('alert_rules')->insertGetId([
            'name' => 'cpu', 'metric' => 'cpu', 'operator' => 'gt', 'threshold' => 90,
            'notification_channel_ids' => '[]', 'severity' => 'warning',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('alert_history')->insert(array_fill(0, 501, [
            'alert_rule_id' => $ruleId, 'node_id' => $this->nodeA->id, 'severity' => 'warning',
            'metric' => 'cpu', 'message' => 'high cpu', 'notified_channels' => '[]',
            'created_at' => now(), 'updated_at' => now(),
        ]));

        $this->api($this->tokenA)->getJson('/api/v1/alerts?limit=100000000')
            ->assertOk()->assertJsonCount(500, 'data');
        $this->api($this->tokenA)->getJson('/api/v1/alerts?limit=-5')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    private function api(string $token): static
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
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

    private function makeToken(User $user): string
    {
        $plain = ApiToken::generateToken();
        ApiToken::create(['user_id' => $user->id, 'name' => 'test', 'token' => hash('sha256', $plain), 'abilities' => ['*']]);

        return $plain;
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
