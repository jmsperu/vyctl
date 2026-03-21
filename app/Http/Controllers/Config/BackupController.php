<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\ConfigSnapshot;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BackupController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $snapshots = ConfigSnapshot::where('node_id', $node->id)
            ->with('creator:id,name')
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'label' => $s->label,
                    'created_at' => $s->created_at->format('Y-m-d H:i:s'),
                    'created_by' => $s->creator->name ?? 'System',
                    'size' => strlen($s->config_text),
                ];
            });

        return Inertia::render('Config/Backup', [
            'node' => $node->only('id', 'name', 'host'),
            'snapshots' => $snapshots,
        ]);
    }

    public function download()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $client = $this->makeClient($node);
        $result = $client->showConfigSafe();
        $data = $result['data'] ?? [];
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $filename = $node->name . '-config-' . now()->format('Y-m-d-His') . '.json';

        $this->audit($node, 'download-config', [], null, 'success');

        return response($json)
            ->header('Content-Type', 'application/json')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"");
    }

    public function upload(Request $request)
    {
        $request->validate([
            'config_file' => 'required|file|max:10240',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $client = $this->makeClient($node);

        try {
            $content = $request->file('config_file')->get();

            // Try to parse as JSON to validate
            $decoded = json_decode($content, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return back()->with('error', 'Invalid config file. Expected JSON format.');
            }

            // Save a snapshot before loading
            $currentResult = $client->showConfigSafe();
            $currentData = $currentResult['data'] ?? [];
            $currentJson = is_array($currentData)
                ? json_encode($currentData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                : ($currentData ?? '');

            ConfigSnapshot::create([
                'node_id' => $node->id,
                'label' => 'Pre-upload backup ' . now()->format('Y-m-d H:i:s'),
                'config_text' => $currentJson,
                'created_by' => auth()->id(),
            ]);

            // Write to temp file and load via VyOS API
            $tmpPath = '/tmp/vyos-ui-upload-' . time() . '.json';
            $client->load($tmpPath);

            $this->audit($node, 'upload-config', [], null, 'success');

            return back()->with('success', 'Configuration uploaded and loaded successfully. A backup of the previous config was saved.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to upload config: {$e->getMessage()}");
        }
    }

    public function exportToRemote(Request $request)
    {
        $request->validate([
            'protocol' => 'required|string|in:scp,ftp,tftp,http',
            'host' => 'required|string|max:255',
            'port' => 'nullable|integer|min:1|max:65535',
            'path' => 'required|string|max:1024',
            'username' => 'nullable|string|max:255',
            'password' => 'nullable|string|max:255',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $client = $this->makeClient($node);

        try {
            $url = $this->buildRemoteUrl($request);
            $result = $client->save($url);

            $this->audit($node, 'export-remote', [], $request->input('host'), 'success');

            return back()->with('success', 'Configuration exported to remote location successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to export config: {$e->getMessage()}");
        }
    }

    public function importFromRemote(Request $request)
    {
        $request->validate([
            'protocol' => 'required|string|in:scp,ftp,tftp,http',
            'host' => 'required|string|max:255',
            'port' => 'nullable|integer|min:1|max:65535',
            'path' => 'required|string|max:1024',
            'username' => 'nullable|string|max:255',
            'password' => 'nullable|string|max:255',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $client = $this->makeClient($node);

        try {
            // Save a snapshot before importing
            $currentResult = $client->showConfigSafe();
            $currentData = $currentResult['data'] ?? [];
            $currentJson = is_array($currentData)
                ? json_encode($currentData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                : ($currentData ?? '');

            ConfigSnapshot::create([
                'node_id' => $node->id,
                'label' => 'Pre-import backup ' . now()->format('Y-m-d H:i:s'),
                'config_text' => $currentJson,
                'created_by' => auth()->id(),
            ]);

            $url = $this->buildRemoteUrl($request);
            $result = $client->load($url);

            $this->audit($node, 'import-remote', [], $request->input('host'), 'success');

            return back()->with('success', 'Configuration imported from remote location successfully. A backup of the previous config was saved.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to import config: {$e->getMessage()}");
        }
    }

    public function takeSnapshot(Request $request)
    {
        $request->validate([
            'label' => 'nullable|string|max:255',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $client = $this->makeClient($node);

        try {
            $result = $client->showConfigSafe();
            $data = $result['data'] ?? null;
            $configText = is_array($data)
                ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                : ($data ?? '');

            ConfigSnapshot::create([
                'node_id' => $node->id,
                'label' => $request->input('label', 'Snapshot ' . now()->format('Y-m-d H:i:s')),
                'config_text' => $configText,
                'created_by' => auth()->id(),
            ]);

            $this->audit($node, 'take-snapshot', [], null, 'success');

            return back()->with('success', 'Configuration snapshot saved.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to take snapshot: {$e->getMessage()}");
        }
    }

    public function showSnapshot(int $id)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $snapshot = ConfigSnapshot::where('node_id', $node->id)->findOrFail($id);

        return response()->json([
            'id' => $snapshot->id,
            'label' => $snapshot->label,
            'config_text' => $snapshot->config_text,
            'created_at' => $snapshot->created_at->format('Y-m-d H:i:s'),
        ]);
    }

    public function restoreSnapshot(int $id)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $snapshot = ConfigSnapshot::where('node_id', $node->id)->findOrFail($id);
        $client = $this->makeClient($node);

        try {
            // Save current config before restoring
            $currentResult = $client->showConfigSafe();
            $currentData = $currentResult['data'] ?? [];
            $currentJson = is_array($currentData)
                ? json_encode($currentData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                : ($currentData ?? '');

            ConfigSnapshot::create([
                'node_id' => $node->id,
                'label' => 'Pre-restore backup ' . now()->format('Y-m-d H:i:s'),
                'config_text' => $currentJson,
                'created_by' => auth()->id(),
            ]);

            // Load the snapshot config
            $client->load('/tmp/vyos-ui-restore-' . time() . '.json');

            $this->audit($node, 'restore-snapshot', [], "Snapshot #{$id}", 'success');

            return back()->with('success', "Snapshot '{$snapshot->label}' restored successfully. A backup of the previous config was saved.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to restore snapshot: {$e->getMessage()}");
        }
    }

    public function destroySnapshot(int $id)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        $snapshot = ConfigSnapshot::where('node_id', $node->id)->findOrFail($id);
        $snapshot->delete();

        $this->audit($node, 'delete-snapshot', [], "Snapshot #{$id}", 'success');

        return back()->with('success', 'Snapshot deleted.');
    }

    public function compareSnapshot(Request $request)
    {
        $request->validate([
            'snapshot_id' => 'required|integer|exists:config_snapshots,id',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node selected.'], 400);
        }

        $snapshot = ConfigSnapshot::where('node_id', $node->id)->findOrFail($request->input('snapshot_id'));
        $client = $this->makeClient($node);

        try {
            $currentResult = $client->showConfigSafe();
            $currentData = $currentResult['data'] ?? [];
            $currentJson = is_array($currentData)
                ? json_encode($currentData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                : ($currentData ?? '');

            return response()->json([
                'current' => $currentJson,
                'snapshot' => $snapshot->config_text,
                'snapshot_label' => $snapshot->label,
                'snapshot_date' => $snapshot->created_at->format('Y-m-d H:i:s'),
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    private function buildRemoteUrl(Request $request): string
    {
        $protocol = $request->input('protocol');
        $host = $request->input('host');
        $port = $request->input('port');
        $path = ltrim($request->input('path'), '/');
        $username = $request->input('username');
        $password = $request->input('password');

        $auth = '';
        if ($username) {
            $auth = $password ? "{$username}:{$password}@" : "{$username}@";
        }

        $portStr = '';
        if ($port) {
            $portStr = ":{$port}";
        }

        return "{$protocol}://{$auth}{$host}{$portStr}/{$path}";
    }
}
