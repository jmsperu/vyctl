<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SessionController extends Controller
{
    public function index(Request $request)
    {
        $currentSessionId = $request->session()->getId();
        $userId = $request->user()->id;

        $sessions = DB::table('sessions')
            ->where('user_id', $userId)
            ->orderByDesc('last_activity')
            ->get()
            ->map(function ($session) use ($currentSessionId) {
                $agent = $session->user_agent ?? '';

                return [
                    'id' => $session->id,
                    'ip_address' => $session->ip_address,
                    'user_agent' => $agent,
                    'device' => $this->parseDevice($agent),
                    'browser' => $this->parseBrowser($agent),
                    'is_current' => $session->id === $currentSessionId,
                    'last_active' => $session->last_activity,
                    'last_active_ago' => $this->timeAgo($session->last_activity),
                ];
            });

        return Inertia::render('Account/Sessions', [
            'sessions' => $sessions,
        ]);
    }

    public function destroy(Request $request, string $id)
    {
        $userId = $request->user()->id;
        $currentSessionId = $request->session()->getId();

        if ($id === $currentSessionId) {
            return back()->with('error', 'You cannot revoke your current session.');
        }

        $deleted = DB::table('sessions')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->delete();

        if (!$deleted) {
            return back()->with('error', 'Session not found or does not belong to you.');
        }

        return back()->with('success', 'Session revoked successfully.');
    }

    public function destroyAll(Request $request)
    {
        $userId = $request->user()->id;
        $currentSessionId = $request->session()->getId();

        $deleted = DB::table('sessions')
            ->where('user_id', $userId)
            ->where('id', '!=', $currentSessionId)
            ->delete();

        return back()->with('success', "Revoked {$deleted} other session(s).");
    }

    private function parseDevice(string $agent): string
    {
        if (preg_match('/iPhone/', $agent)) return 'iPhone';
        if (preg_match('/iPad/', $agent)) return 'iPad';
        if (preg_match('/Android/', $agent)) return 'Android';
        if (preg_match('/Macintosh/', $agent)) return 'Mac';
        if (preg_match('/Windows/', $agent)) return 'Windows';
        if (preg_match('/Linux/', $agent)) return 'Linux';
        return 'Unknown';
    }

    private function parseBrowser(string $agent): string
    {
        if (preg_match('/Edg\//', $agent)) return 'Edge';
        if (preg_match('/OPR\/|Opera/', $agent)) return 'Opera';
        if (preg_match('/Chrome\//', $agent)) return 'Chrome';
        if (preg_match('/Safari\//', $agent) && !preg_match('/Chrome/', $agent)) return 'Safari';
        if (preg_match('/Firefox\//', $agent)) return 'Firefox';
        return 'Unknown';
    }

    private function timeAgo(int $timestamp): string
    {
        $diff = time() - $timestamp;

        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . 'm ago';
        if ($diff < 86400) return floor($diff / 3600) . 'h ago';
        if ($diff < 604800) return floor($diff / 86400) . 'd ago';

        return date('M j, Y', $timestamp);
    }
}
