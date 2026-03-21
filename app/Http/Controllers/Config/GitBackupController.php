<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;
use App\Models\GitBackupSetting;
use App\Services\GitConfigBackup;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GitBackupController extends Controller
{
    public function index()
    {
        $settings = GitBackupSetting::current();

        return Inertia::render('Config/GitBackup', [
            'settings' => $settings ? [
                'repo_url' => $settings->repo_url,
                'branch' => $settings->branch,
                'auth_method' => $settings->ssh_private_key ? 'ssh' : 'https',
                'ssh_private_key' => $settings->ssh_private_key ? '***configured***' : null,
                'username' => $settings->username,
                'token' => $settings->token ? '***configured***' : null,
                'auto_backup' => $settings->auto_backup,
                'last_pushed_at' => $settings->last_pushed_at?->format('Y-m-d H:i:s'),
                'last_error' => $settings->last_error,
            ] : null,
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'repo_url' => 'required|string|max:500',
            'branch' => 'required|string|max:100',
            'auth_method' => 'required|in:ssh,https',
            'ssh_private_key' => 'nullable|string',
            'username' => 'nullable|string|max:255',
            'token' => 'nullable|string|max:500',
            'auto_backup' => 'boolean',
        ]);

        $settings = GitBackupSetting::current() ?? new GitBackupSetting();

        $settings->repo_url = $validated['repo_url'];
        $settings->branch = $validated['branch'];
        $settings->auto_backup = $validated['auto_backup'] ?? false;

        if ($validated['auth_method'] === 'ssh') {
            if ($validated['ssh_private_key'] && $validated['ssh_private_key'] !== '***configured***') {
                $settings->ssh_private_key = $validated['ssh_private_key'];
            }
            $settings->username = null;
            $settings->token = null;
        } else {
            $settings->ssh_private_key = null;
            $settings->username = $validated['username'] ?? null;
            if ($validated['token'] && $validated['token'] !== '***configured***') {
                $settings->token = $validated['token'];
            }
        }

        $settings->save();

        return back()->with('success', 'Git backup settings saved.');
    }

    public function testConnection(GitConfigBackup $service)
    {
        try {
            $service->testConnection();
            return response()->json(['success' => true, 'message' => 'Connection successful.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function pushNow(GitConfigBackup $service)
    {
        try {
            $results = $service->pushConfigs();
            return back()->with('success', 'Configurations pushed to Git successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Git push failed: {$e->getMessage()}");
        }
    }

    public function history(GitConfigBackup $service)
    {
        try {
            $history = $service->getHistory(20);
            return response()->json(['history' => $history]);
        } catch (\Exception $e) {
            return response()->json(['history' => [], 'error' => $e->getMessage()]);
        }
    }
}
