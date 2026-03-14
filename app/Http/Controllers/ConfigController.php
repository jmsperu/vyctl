<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;

class ConfigController extends Controller
{
    use InteractsWithVyos;

    public function commit(Request $request)
    {
        try {
            $minutes = $request->integer('confirm_minutes', 3);
            $result = $this->makeClient()->commit($minutes > 0 ? $minutes : null);
            $this->audit($this->getActiveNode(), 'commit');
            return back()->with('success', $minutes > 0
                ? "Committed with {$minutes}-minute auto-rollback. Confirm to make permanent."
                : 'Committed successfully.');
        } catch (\Exception $e) {
            return back()->with('error', "Commit failed: {$e->getMessage()}");
        }
    }

    public function confirm()
    {
        try {
            $this->confirmCommit();
            return back()->with('success', 'Commit confirmed and permanent.');
        } catch (\Exception $e) {
            return back()->with('error', "Confirm failed: {$e->getMessage()}");
        }
    }

    public function save()
    {
        try {
            $this->saveConfig();
            return back()->with('success', 'Configuration saved to disk.');
        } catch (\Exception $e) {
            return back()->with('error', "Save failed: {$e->getMessage()}");
        }
    }

    public function discard()
    {
        try {
            $this->makeClient()->discard();
            return back()->with('success', 'Pending changes discarded.');
        } catch (\Exception $e) {
            return back()->with('error', "Discard failed: {$e->getMessage()}");
        }
    }
}
