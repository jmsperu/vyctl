<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LogController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $logs = [];
        $error = null;

        try {
            $result = $client->show(['log', 'tail', '200']);
            $logs = $this->parseSyslog($result['data'] ?? '');
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('System/LogViewer', [
            'node' => $node->only('id', 'name', 'host'),
            'logs' => $logs,
            'error' => $error,
        ]);
    }

    public function refresh(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $lines = $request->input('lines', 100);
        $lines = min(max((int) $lines, 10), 1000);

        $client = $this->makeClient($node);

        try {
            $result = $client->show(['log', 'tail', (string) $lines]);
            $logs = $this->parseSyslog($result['data'] ?? '');

            return response()->json($logs);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Parse syslog format lines into structured entries.
     *
     * Format: Mar 14 10:30:45 hostname service[pid]: message
     */
    protected function parseSyslog(string $output): array
    {
        if (empty($output)) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $entries = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (empty($trimmed)) {
                continue;
            }

            // Match syslog format: Mon DD HH:MM:SS hostname service[pid]: message
            if (preg_match('/^(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+(\S+)\s+(\S+?)(?:\[(\d+)\])?:\s*(.*)$/', $trimmed, $m)) {
                $message = $m[5];
                $level = $this->detectLevel($message);

                $entries[] = [
                    'timestamp' => $m[1],
                    'hostname' => $m[2],
                    'service' => $m[3],
                    'pid' => $m[4] ?? null,
                    'message' => $message,
                    'level' => $level,
                ];
            } else {
                // Non-matching lines — include as raw message
                $entries[] = [
                    'timestamp' => '',
                    'hostname' => '',
                    'service' => '',
                    'pid' => null,
                    'message' => $trimmed,
                    'level' => 'info',
                ];
            }
        }

        return $entries;
    }

    /**
     * Detect log level from message content.
     */
    protected function detectLevel(string $message): string
    {
        $lower = strtolower($message);

        if (preg_match('/\b(error|fail|fatal|crit|panic)\b/', $lower)) {
            return 'error';
        }
        if (preg_match('/\b(warn|warning)\b/', $lower)) {
            return 'warning';
        }
        if (preg_match('/\b(notice)\b/', $lower)) {
            return 'notice';
        }
        if (preg_match('/\b(debug)\b/', $lower)) {
            return 'debug';
        }

        return 'info';
    }
}
