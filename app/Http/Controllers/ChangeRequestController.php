<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\ChangeRequest;
use App\Models\InAppNotification;
use App\Models\Node;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ChangeRequestController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $pending = ChangeRequest::with(['node:id,name', 'requester:id,name', 'reviewer:id,name'])
            ->pending()
            ->orderByDesc('created_at')
            ->get();

        $recent = ChangeRequest::with(['node:id,name', 'requester:id,name', 'reviewer:id,name'])
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $nodes = Node::select('id', 'name')->get();

        return Inertia::render('ChangeRequests/Index', [
            'pending' => $pending,
            'recent' => $recent,
            'nodes' => $nodes,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'node_id' => 'required|exists:nodes,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'commands' => 'required|array|min:1',
            'commands.*' => 'required|string',
        ]);

        $cr = ChangeRequest::create([
            ...$validated,
            'status' => 'pending',
            'requested_by' => auth()->id(),
        ]);

        // Notify all admins
        $admins = User::where('role', 'admin')->get();
        foreach ($admins as $admin) {
            InAppNotification::create([
                'user_id' => $admin->id,
                'type' => 'change_request',
                'title' => 'New change request: ' . $validated['title'],
                'body' => 'A new change request has been submitted and is awaiting review.',
                'link' => '/change-requests',
                'created_at' => now(),
            ]);
        }

        return back()->with('success', 'Change request submitted for approval.');
    }

    public function show($id)
    {
        $cr = ChangeRequest::with(['node:id,name,host', 'requester:id,name', 'reviewer:id,name'])
            ->findOrFail($id);

        return response()->json($cr);
    }

    public function approve(Request $request, $id)
    {
        $request->validate([
            'comment' => 'nullable|string',
        ]);

        $cr = ChangeRequest::where('status', 'pending')->findOrFail($id);

        $cr->update([
            'status' => 'approved',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'review_comment' => $request->comment,
        ]);

        // Notify requester
        InAppNotification::create([
            'user_id' => $cr->requested_by,
            'type' => 'change_request',
            'title' => 'Change request approved: ' . $cr->title,
            'body' => $request->comment ? 'Comment: ' . $request->comment : 'Your change request has been approved.',
            'link' => '/change-requests',
            'created_at' => now(),
        ]);

        return back()->with('success', 'Change request approved.');
    }

    public function reject(Request $request, $id)
    {
        $request->validate([
            'comment' => 'nullable|string',
        ]);

        $cr = ChangeRequest::where('status', 'pending')->findOrFail($id);

        $cr->update([
            'status' => 'rejected',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'review_comment' => $request->comment,
        ]);

        // Notify requester
        InAppNotification::create([
            'user_id' => $cr->requested_by,
            'type' => 'change_request',
            'title' => 'Change request rejected: ' . $cr->title,
            'body' => $request->comment ? 'Reason: ' . $request->comment : 'Your change request has been rejected.',
            'link' => '/change-requests',
            'created_at' => now(),
        ]);

        return back()->with('success', 'Change request rejected.');
    }

    public function apply($id)
    {
        $cr = ChangeRequest::with('node')->where('status', 'approved')->findOrFail($id);

        $node = $cr->node;
        $outputs = [];

        try {
            $client = $node->makeClient(30);

            foreach ($cr->commands as $command) {
                $parsed = $this->parseCommand($command);

                if ($parsed['action'] === 'set') {
                    $result = $client->set($parsed['path'], $parsed['value'] ?? null);
                } elseif ($parsed['action'] === 'delete') {
                    $result = $client->delete($parsed['path']);
                } else {
                    $result = $client->show($parsed['path']);
                }

                $outputs[] = $command . ': ' . ($result['data'] ?? 'OK');

                $this->audit($node, $parsed['action'], $parsed['path'], $parsed['value'] ?? null);
            }

            // Save config after all commands
            $client->save();
            $this->audit($node, 'save', [], null, 'success');

            $cr->update([
                'status' => 'applied',
                'applied_at' => now(),
                'apply_output' => implode("\n", $outputs),
            ]);

            return back()->with('success', 'Change request applied successfully.');
        } catch (\Exception $e) {
            $outputs[] = 'ERROR: ' . $e->getMessage();

            $cr->update([
                'status' => 'failed',
                'applied_at' => now(),
                'apply_output' => implode("\n", $outputs),
            ]);

            return back()->with('error', 'Change request failed: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $cr = ChangeRequest::where('status', 'pending')
            ->where('requested_by', auth()->id())
            ->findOrFail($id);

        $cr->delete();

        return back()->with('success', 'Change request deleted.');
    }

    /**
     * Parse a VyOS command string into action, path, and optional value.
     */
    private function parseCommand(string $command): array
    {
        $parts = preg_split('/\s+/', trim($command));
        $action = strtolower(array_shift($parts));

        if (!in_array($action, ['set', 'delete', 'show'])) {
            array_unshift($parts, $action);
            $action = 'show';
        }

        if ($action === 'set' && count($parts) > 1) {
            $value = array_pop($parts);
            return ['action' => $action, 'path' => $parts, 'value' => $value];
        }

        return ['action' => $action, 'path' => $parts, 'value' => null];
    }
}
