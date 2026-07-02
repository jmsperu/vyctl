<?php

namespace App\Http\Controllers\Directory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\DirectoryGroup;
use App\Models\GroupPolicy;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GroupPolicyController extends Controller
{
    use InteractsWithVyos;

    /**
     * Policy assignment page — link AD groups to policies.
     */
    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $policies = GroupPolicy::forNode($node->id)
            ->with(['directoryGroup:id,cn,display_name,member_count', 'directoryGroup.directoryServer:id,name'])
            ->orderBy('priority')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'policy_type' => $p->policy_type,
                'policy_type_label' => GroupPolicy::policyTypes()[$p->policy_type] ?? $p->policy_type,
                'config' => $p->config,
                'enabled' => $p->enabled,
                'priority' => $p->priority,
                'description' => $p->description,
                'group_name' => $p->directoryGroup->display_name ?? $p->directoryGroup->cn,
                'group_members' => $p->directoryGroup->member_count,
                'server_name' => $p->directoryGroup->directoryServer->name ?? '',
            ]);

        $groups = DirectoryGroup::whereHas('directoryServer', function ($q) use ($node) {
            $q->where('node_id', $node->id);
        })
            ->with('directoryServer:id,name')
            ->get()
            ->map(fn ($g) => [
                'id' => $g->id,
                'cn' => $g->cn,
                'display_name' => $g->display_name,
                'member_count' => $g->member_count,
                'server_name' => $g->directoryServer->name,
            ]);

        // Fetch firewall zones from VyOS for zone-based policies
        $firewallZones = [];
        try {
            $client = $this->makeClient($node);
            $result = $client->showConfigSafe(['firewall', 'zone']);
            $zones = $this->unwrapConfig($result['data'] ?? [], ['firewall', 'zone']);
            if (is_array($zones)) {
                $firewallZones = array_keys($zones);
            }
        } catch (\Exception $e) {
            // Zones are optional
        }

        return Inertia::render('Directory/Policies', [
            'node' => $node->only('id', 'name', 'host'),
            'policies' => $policies,
            'groups' => $groups,
            'policyTypes' => GroupPolicy::policyTypes(),
            'firewallZones' => $firewallZones,
        ]);
    }

    /**
     * Store a new group policy.
     */
    public function store(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node.');
        }

        $validated = $request->validate([
            'directory_group_id' => 'required|exists:directory_groups,id',
            'name' => 'required|string|max:255',
            'policy_type' => 'required|in:web_filter,app_control,firewall_zone,bandwidth_limit,proxy_rule',
            'config' => 'nullable|array',
            'priority' => 'nullable|integer|min:1|max:999',
            'description' => 'nullable|string|max:500',
            'enabled' => 'boolean',
        ]);

        $validated['node_id'] = $node->id;

        GroupPolicy::create($validated);

        return redirect()->route('directory.policies')
            ->with('success', 'Policy created successfully.');
    }

    /**
     * Update an existing group policy.
     */
    public function update(Request $request, GroupPolicy $policy)
    {
        $validated = $request->validate([
            'directory_group_id' => 'required|exists:directory_groups,id',
            'name' => 'required|string|max:255',
            'policy_type' => 'required|in:web_filter,app_control,firewall_zone,bandwidth_limit,proxy_rule',
            'config' => 'nullable|array',
            'priority' => 'nullable|integer|min:1|max:999',
            'description' => 'nullable|string|max:500',
            'enabled' => 'boolean',
        ]);

        $policy->update($validated);

        return redirect()->route('directory.policies')
            ->with('success', 'Policy updated successfully.');
    }

    /**
     * Delete a group policy.
     */
    public function destroy(GroupPolicy $policy)
    {
        $policy->delete();

        return redirect()->route('directory.policies')
            ->with('success', 'Policy removed.');
    }

    /**
     * Toggle a policy's enabled state.
     */
    public function toggle(GroupPolicy $policy)
    {
        $policy->update(['enabled' => !$policy->enabled]);

        $status = $policy->enabled ? 'enabled' : 'disabled';

        return redirect()->route('directory.policies')
            ->with('success', "Policy '{$policy->name}' {$status}.");
    }
}
