<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use App\Models\ConfigSnapshot;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ConfigManagerController extends Controller
{
    use InteractsWithVyos;

    public function history()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $commits = [];
        $error = null;

        try {
            // VyOS API: 'show system commit' is an operational command
            // Some VyOS versions expose it via /show, others don't
            // Try the generate endpoint which runs CLI commands
            $result = $client->generate(['system', 'commit']);
            $commits = $this->parseCommitHistory($result['data'] ?? '');
        } catch (\Exception $e) {
            // Fallback: try /show endpoint
            try {
                $result = $client->show(['system', 'commit']);
                $commits = $this->parseCommitHistory($result['data'] ?? '');
            } catch (\Exception $e2) {
                $error = 'Config history not available: ' . $e2->getMessage();
            }
        }

        return Inertia::render('Config/History', [
            'node' => $node->only('id', 'name', 'host'),
            'commits' => $commits,
            'error' => $error,
        ]);
    }

    public function showRevision(int $revision)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $config = '';
        $error = null;

        try {
            // Show current config as the "revision" view
            $result = $client->showConfigSafe();
            $config = is_array($result['data'] ?? null)
                ? json_encode($result['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                : ($result['data'] ?? '');
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        $commits = [];
        try {
            $result = $client->generate(['system', 'commit']);
            $commits = $this->parseCommitHistory($result['data'] ?? '');
        } catch (\Exception $e) {
            try {
                $result = $client->show(['system', 'commit']);
                $commits = $this->parseCommitHistory($result['data'] ?? '');
            } catch (\Exception $e2) {
                // Ignore
            }
        }

        return Inertia::render('Config/History', [
            'node' => $node->only('id', 'name', 'host'),
            'commits' => $commits,
            'error' => $error,
            'previewRevision' => $revision,
            'previewConfig' => $config,
        ]);
    }

    public function compare(Request $request)
    {
        $request->validate([
            'rev1' => 'required|integer|min:0',
            'rev2' => 'required|integer|min:0',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $diff = '';
        $error = null;

        try {
            $result = $client->generate(['system', 'commit', 'diff', (string) $request->input('rev1'), (string) $request->input('rev2')]);
            $diff = $result['data'] ?? '';
        } catch (\Exception $e) {
            $error = 'Commit diff not available: ' . $e->getMessage();
        }

        $commits = [];
        try {
            $result = $client->generate(['system', 'commit']);
            $commits = $this->parseCommitHistory($result['data'] ?? '');
        } catch (\Exception $e) {
            try {
                $result = $client->show(['system', 'commit']);
                $commits = $this->parseCommitHistory($result['data'] ?? '');
            } catch (\Exception $e2) {
                // Ignore
            }
        }

        return Inertia::render('Config/Compare', [
            'node' => $node->only('id', 'name', 'host'),
            'diff' => $diff,
            'rev1' => $request->input('rev1'),
            'rev2' => $request->input('rev2'),
            'commits' => $commits,
            'error' => $error,
        ]);
    }

    public function textEditor()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $config = '';
        $error = null;

        try {
            $result = $client->showConfigSafe();
            $data = $result['data'] ?? null;
            $config = is_array($data)
                ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                : ($data ?? '');
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Config/TextEditor', [
            'node' => $node->only('id', 'name', 'host'),
            'config' => $config,
            'error' => $error,
        ]);
    }

    public function updateRaw(Request $request)
    {
        $request->validate([
            'config' => 'required|string',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);

        try {
            // Save config to a temp file path on VyOS, then load it
            $tmpFile = '/tmp/vyos-ui-config-' . time() . '.boot';
            // Use the config file load mechanism
            $client->load($request->input('config'));

            $this->audit($node, 'load-config', [], null, 'success');

            return redirect()->route('config.editor')
                ->with('success', 'Configuration loaded successfully. Remember to commit and save.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to load config: {$e->getMessage()}");
        }
    }

    public function backup()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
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
                'label' => 'Backup ' . now()->format('Y-m-d H:i:s'),
                'config_text' => $configText,
                'created_by' => auth()->id(),
            ]);

            $this->audit($node, 'backup', [], null, 'success');

            return back()->with('success', 'Configuration snapshot saved.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to backup config: {$e->getMessage()}");
        }
    }

    private function parseCommitHistory(string $raw): array
    {
        $commits = [];
        $lines = explode("\n", trim($raw));

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            // Try to parse "N   YYYY-MM-DD HH:MM:SS by USER via METHOD"
            if (preg_match('/^(\d+)\s+(.+?)\s+by\s+(\S+)\s+via\s+(\S+)(?:\s+(.*))?$/', $line, $m)) {
                $commits[] = [
                    'revision' => (int) $m[1],
                    'date' => $m[2],
                    'user' => $m[3],
                    'via' => $m[4],
                    'comment' => $m[5] ?? '',
                ];
            }
        }

        return $commits;
    }
}
