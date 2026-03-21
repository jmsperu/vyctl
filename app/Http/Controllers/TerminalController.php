<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Inertia\Inertia;

class TerminalController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        return Inertia::render('Terminal', [
            'node' => $node->only('id', 'name', 'host'),
            'wsPort' => (int) config('app.terminal_ws_port'),
        ]);
    }

    /**
     * Generate a short-lived JWT token for WebSocket authentication.
     * SSH credentials (username/password) are included in the JWT payload
     * so the client never sends them over the WebSocket.
     */
    public function token(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node.'], 400);
        }

        $request->validate([
            'username' => 'required|string|max:255',
            'password' => 'required|string|max:1024',
        ]);

        $appKey = Config::get('app.key');

        // Strip the base64: prefix if present
        if (str_starts_with($appKey, 'base64:')) {
            $secret = base64_decode(substr($appKey, 7));
        } else {
            $secret = $appKey;
        }

        $now = time();
        $payload = [
            'sub' => auth()->id(),
            'node_id' => $node->id,
            'ssh_host' => $node->host,
            'ssh_port' => 22,
            'ssh_username' => $request->input('username'),
            'ssh_password' => $request->input('password'),
            'iat' => $now,
            'exp' => $now + 30, // 30-second expiry
        ];

        // Build JWT (Header.Payload.Signature)
        $header = $this->base64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $this->base64url(json_encode($payload));
        $signature = $this->base64url(hash_hmac('sha256', "{$header}.{$body}", $secret, true));

        $token = "{$header}.{$body}.{$signature}";

        return response()->json([
            'token' => $token,
        ]);
    }

    private function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
