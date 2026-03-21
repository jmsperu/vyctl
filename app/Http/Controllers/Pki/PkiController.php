<?php

namespace App\Http\Controllers\Pki;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PkiController extends Controller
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
        $pkiConfig = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['pki']);
            $pkiConfig = $this->unwrapConfig($result['data'] ?? [], ['pki']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('Pki/Index', [
            'node' => $node->only('id', 'name', 'host'),
            'pkiConfig' => $pkiConfig,
            'error' => $error,
        ]);
    }

    public function generate(Request $request)
    {
        $request->validate([
            'type' => 'required|string|in:ca,certificate,key-pair',
            'name' => 'required|string|max:255',
            'common_name' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:2',
            'organization' => 'nullable|string|max:255',
            'key_size' => 'nullable|integer|in:2048,4096',
            'key_type' => 'nullable|string|in:rsa,ec',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return redirect()->route('nodes.create')
                ->with('error', 'Please add a VyOS node first.');
        }

        $client = $this->makeClient($node);
        $type = $request->input('type');
        $name = $request->input('name');

        try {
            $genPath = ['pki', $type, $name, 'generate'];

            if ($type === 'key-pair') {
                $genPath = ['pki', 'key-pair', $name, 'generate'];
            }

            // Use generate endpoint
            $result = $client->generate($genPath);

            $this->audit($node, 'generate-pki', $genPath, $type);

            return redirect()->route('pki.index')
                ->with('success', ucfirst($type) . " '{$name}' generated successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to generate {$type}: {$e->getMessage()}");
        }
    }

    public function destroy(string $type, string $name)
    {
        $validTypes = ['ca', 'certificate', 'key-pair'];
        if (!in_array($type, $validTypes)) {
            return back()->with('error', 'Invalid PKI type.');
        }

        $operations = [
            ['action' => 'delete', 'path' => ['pki', $type, $name]],
        ];

        try {
            $this->applyConfig($operations);
            return redirect()->route('pki.index')
                ->with('success', ucfirst($type) . " '{$name}' deleted successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete {$type}: {$e->getMessage()}");
        }
    }
}
