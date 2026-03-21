<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ImageController extends Controller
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
        $images = [];
        $error = null;

        try {
            $result = $client->show(['system', 'image']);
            $raw = $result['data'] ?? '';

            // Parse the "show system image" output
            // Typical output:
            // The system currently has the following image(s) installed:
            //
            //    1: 1.4-rolling-202603... (default boot) (running image)
            //    2: 1.4-rolling-202602...
            if (is_string($raw)) {
                $lines = explode("\n", $raw);
                foreach ($lines as $line) {
                    $line = trim($line);
                    // Match lines like: 1: imagename (default boot) (running image)
                    if (preg_match('/^\d+:\s+(\S+)(.*)$/', $line, $m)) {
                        $name = $m[1];
                        $flags = $m[2] ?? '';
                        $images[] = [
                            'name' => $name,
                            'active' => str_contains($flags, 'running image'),
                            'default' => str_contains($flags, 'default boot'),
                        ];
                    }
                }
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('System/Images', [
            'node' => $node->only('id', 'name', 'host'),
            'images' => $images,
            'error' => $error,
        ]);
    }

    public function setDefault(Request $request)
    {
        $request->validate([
            'image' => 'required|string|max:255',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        try {
            $client = $this->makeClient($node);
            $client->set(['system', 'image', 'default-boot'], $request->input('image'));
            $this->audit($node, 'set', ['system', 'image', 'default-boot'], $request->input('image'));

            return back()->with('success', "Default boot image set to '{$request->input('image')}'.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to set default image: {$e->getMessage()}");
        }
    }

    public function delete(Request $request, string $image)
    {
        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        try {
            $client = $this->makeClient($node);
            $client->imageDelete($image);
            $this->audit($node, 'delete', ['system', 'image', $image]);

            return back()->with('success', "Image '{$image}' deleted successfully.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete image: {$e->getMessage()}");
        }
    }

    public function addFromUrl(Request $request)
    {
        $request->validate([
            'url' => 'required|url',
        ]);

        $node = $this->getActiveNode();

        if (!$node) {
            return back()->with('error', 'No active node selected.');
        }

        try {
            $client = $this->makeClient($node);
            $client->imageAdd($request->input('url'));
            $this->audit($node, 'add', ['system', 'image'], $request->input('url'));

            return back()->with('success', 'Image installation started. This may take several minutes.');
        } catch (\Exception $e) {
            return back()->with('error', "Failed to add image: {$e->getMessage()}");
        }
    }
}
