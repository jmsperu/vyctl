<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TaskSchedulerController extends Controller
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
        $tasks = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['system', 'task-scheduler']);
            $data = $this->unwrapConfig($result['data'] ?? [], ['system', 'task-scheduler']);

            if (isset($data['task']) && is_array($data['task'])) {
                foreach ($data['task'] as $name => $config) {
                    $tasks[] = [
                        'name' => $name,
                        'crontab_spec' => $config['crontab-spec'] ?? '',
                        'interval' => $config['interval'] ?? '',
                        'executable_path' => $config['executable']['path'] ?? '',
                        'executable_arguments' => $config['executable']['arguments'] ?? '',
                    ];
                }
            }
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        return Inertia::render('System/TaskScheduler', [
            'node' => $node->only('id', 'name', 'host'),
            'tasks' => $tasks,
            'error' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'schedule_type' => 'required|in:crontab,interval',
            'crontab_spec' => 'required_if:schedule_type,crontab|nullable|string',
            'interval' => 'required_if:schedule_type,interval|nullable|string',
            'executable_path' => 'required|string|max:1024',
            'executable_arguments' => 'nullable|string|max:1024',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);
        $name = $request->name;
        $basePath = ['system', 'task-scheduler', 'task', $name];

        try {
            // Delete existing task if updating
            try {
                $client->delete($basePath);
            } catch (\Exception) {
            }

            if ($request->schedule_type === 'crontab') {
                $client->set([...$basePath, 'crontab-spec'], $request->crontab_spec);
            } else {
                $client->set([...$basePath, 'interval'], $request->interval);
            }

            $client->set([...$basePath, 'executable', 'path'], $request->executable_path);

            if ($request->filled('executable_arguments')) {
                $client->set([...$basePath, 'executable', 'arguments'], $request->executable_arguments);
            }

            $client->commit();
            $this->audit($node, 'set', $basePath);

            return back()->with('success', "Task '{$name}' saved.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to save task: {$e->getMessage()}");
        }
    }

    public function destroy(string $name)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        try {
            $client->delete(['system', 'task-scheduler', 'task', $name]);
            $client->commit();
            $this->audit($node, 'delete', ['system', 'task-scheduler', 'task', $name]);

            return back()->with('success', "Task '{$name}' deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete task: {$e->getMessage()}");
        }
    }
}
