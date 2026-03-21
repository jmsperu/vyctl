<?php

namespace App\Http\Controllers\Firewall;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FirewallLogController extends Controller
{
    use InteractsWithVyos;

    public function index()
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        return Inertia::render('Firewall/LiveLog', [
            'node' => $node->only('id', 'name', 'host'),
        ]);
    }

    public function refresh(Request $request)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return response()->json(['error' => 'No active node'], 404);
        }

        $lines = $request->input('lines', 100);
        $lines = min(max((int) $lines, 10), 500);

        $client = $this->makeClient($node);

        try {
            // Try fetching firewall-specific logs first
            $result = null;
            $output = '';

            try {
                $result = $client->show(['log', 'firewall']);
                $output = $result['data'] ?? '';
            } catch (\Exception $e) {
                // Fallback: fetch general log and filter for firewall entries
                $result = $client->show(['log', 'tail', (string) $lines]);
                $rawOutput = $result['data'] ?? '';
                $allLines = explode("\n", trim($rawOutput));
                $fwLines = array_filter($allLines, function ($line) {
                    return preg_match('/\[VYOS-/', $line) || preg_match('/\bIN=.*OUT=.*SRC=.*DST=/', $line);
                });
                $output = implode("\n", $fwLines);
            }

            $entries = $this->parseFirewallLog($output, $lines);

            return response()->json($entries);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Parse VyOS firewall log entries into structured data.
     *
     * Log format:
     * Mar 14 10:23:45 vyos kernel: [VYOS-FW-NAME-10-A] IN=eth0 OUT= MAC=... SRC=192.168.1.100 DST=10.0.0.1 ...
     */
    protected function parseFirewallLog(string $output, int $limit = 100): array
    {
        if (empty(trim($output))) {
            return [];
        }

        $lines = explode("\n", trim($output));
        $entries = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (empty($trimmed)) {
                continue;
            }

            // Match syslog prefix + firewall tag
            if (!preg_match('/^(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})\s+\S+\s+kernel:\s*\[([^\]]+)\]/', $trimmed, $header)) {
                continue;
            }

            $timestamp = $header[1];
            $tag = $header[2];

            // Parse action from tag: ends with -A (accept), -D (drop), -R (reject)
            $action = 'unknown';
            if (preg_match('/-([ADR])$/', $tag, $actionMatch)) {
                $action = match ($actionMatch[1]) {
                    'A' => 'accept',
                    'D' => 'drop',
                    'R' => 'reject',
                    default => 'unknown',
                };
            }

            // Parse chain name and rule number from tag
            // Format: VYOS-FW-CHAINNAME-RULENUMBER-ACTION
            $chainName = '';
            $ruleNumber = '';
            if (preg_match('/^VYOS-(.+)-(\d+)-[ADR]$/', $tag, $tagParts)) {
                $chainName = $tagParts[1];
                $ruleNumber = $tagParts[2];
            } elseif (preg_match('/^(.+)-(\d+)-[ADR]$/', $tag, $tagParts)) {
                $chainName = $tagParts[1];
                $ruleNumber = $tagParts[2];
            } else {
                $chainName = $tag;
            }

            // Parse packet fields
            $fields = [];
            $fieldPattern = '/(IN|OUT|SRC|DST|SPT|DPT|PROTO|LEN|TTL|TOS|ID|MAC|WINDOW|PREC)=(\S*)/';
            preg_match_all($fieldPattern, $trimmed, $fieldMatches, PREG_SET_ORDER);
            foreach ($fieldMatches as $fm) {
                $fields[$fm[1]] = $fm[2];
            }

            // Detect flags (SYN, ACK, FIN, RST, etc.)
            $flags = [];
            if (preg_match('/\b(SYN|ACK|FIN|RST|PSH|URG)\b/', $trimmed)) {
                preg_match_all('/\b(SYN|ACK|FIN|RST|PSH|URG)\b/', $trimmed, $flagMatches);
                $flags = $flagMatches[1] ?? [];
            }

            $entries[] = [
                'timestamp' => $timestamp,
                'action' => $action,
                'chain_name' => $chainName,
                'rule_number' => $ruleNumber,
                'protocol' => $fields['PROTO'] ?? '',
                'source_ip' => $fields['SRC'] ?? '',
                'source_port' => $fields['SPT'] ?? '',
                'dest_ip' => $fields['DST'] ?? '',
                'dest_port' => $fields['DPT'] ?? '',
                'interface_in' => $fields['IN'] ?? '',
                'interface_out' => $fields['OUT'] ?? '',
                'length' => $fields['LEN'] ?? '',
                'ttl' => $fields['TTL'] ?? '',
                'flags' => $flags,
            ];
        }

        // Most recent first, limited
        $entries = array_reverse($entries);
        return array_slice($entries, 0, $limit);
    }
}
