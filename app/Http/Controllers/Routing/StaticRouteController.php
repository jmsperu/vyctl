<?php

namespace App\Http\Controllers\Routing;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithVyos;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StaticRouteController extends Controller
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
        $staticConfig = [];
        $error = null;

        try {
            $result = $client->showConfigSafe(['protocols', 'static']);
            $staticConfig = $this->unwrapConfig($result['data'] ?? [], ['protocols', 'static']);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        $routes4 = [];
        $routes6 = [];

        if (isset($staticConfig['route']) && is_array($staticConfig['route'])) {
            foreach ($staticConfig['route'] as $prefix => $config) {
                $route = ['destination' => $prefix];
                if (isset($config['next-hop']) && is_array($config['next-hop'])) {
                    foreach ($config['next-hop'] as $nh => $nhConfig) {
                        $route['next_hop'] = $nh;
                        $route['distance'] = $nhConfig['distance'] ?? '';
                        $route['interface'] = $nhConfig['interface'] ?? '';
                        $route['description'] = $config['description'] ?? '';
                        break;
                    }
                } elseif (isset($config['blackhole'])) {
                    $route['next_hop'] = 'blackhole';
                    $route['distance'] = $config['blackhole']['distance'] ?? '';
                    $route['interface'] = '';
                    $route['description'] = $config['description'] ?? '';
                }
                $routes4[] = $route;
            }
        }

        if (isset($staticConfig['route6']) && is_array($staticConfig['route6'])) {
            foreach ($staticConfig['route6'] as $prefix => $config) {
                $route = ['destination' => $prefix];
                if (isset($config['next-hop']) && is_array($config['next-hop'])) {
                    foreach ($config['next-hop'] as $nh => $nhConfig) {
                        $route['next_hop'] = $nh;
                        $route['distance'] = $nhConfig['distance'] ?? '';
                        $route['interface'] = $nhConfig['interface'] ?? '';
                        $route['description'] = $config['description'] ?? '';
                        break;
                    }
                }
                $routes6[] = $route;
            }
        }

        return Inertia::render('Routing/Static', [
            'node' => $node->only('id', 'name', 'host'),
            'routes4' => $routes4,
            'routes6' => $routes6,
            'error' => $error,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'destination' => 'required|string',
            'next_hop' => 'required|string',
            'distance' => 'nullable|integer|min:1|max:255',
            'description' => 'nullable|string|max:255',
            'family' => 'required|in:ipv4,ipv6',
        ]);

        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        $routeType = $request->family === 'ipv6' ? 'route6' : 'route';
        $destination = $request->destination;
        $nextHop = $request->next_hop;

        try {
            if ($nextHop === 'blackhole') {
                $client->set(['protocols', 'static', $routeType, $destination, 'blackhole']);
                if ($request->distance) {
                    $client->set(
                        ['protocols', 'static', $routeType, $destination, 'blackhole', 'distance'],
                        (string) $request->distance
                    );
                }
            } else {
                $client->set(['protocols', 'static', $routeType, $destination, 'next-hop', $nextHop]);
                if ($request->distance) {
                    $client->set(
                        ['protocols', 'static', $routeType, $destination, 'next-hop', $nextHop, 'distance'],
                        (string) $request->distance
                    );
                }
            }

            if ($request->description) {
                $client->set(
                    ['protocols', 'static', $routeType, $destination, 'description'],
                    $request->description
                );
            }

            $client->commit();
            $this->audit($node, 'set', ['protocols', 'static', $routeType, $destination]);

            return back()->with('success', "Static route {$destination} added.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to add route: {$e->getMessage()}");
        }
    }

    public function destroy(string $prefix)
    {
        $node = $this->getActiveNode();
        $client = $this->makeClient($node);

        // URL-decode the prefix (slashes are encoded)
        $prefix = urldecode($prefix);

        try {
            // Try IPv4 first, then IPv6
            try {
                $client->delete(['protocols', 'static', 'route', $prefix]);
            } catch (\Exception) {
                $client->delete(['protocols', 'static', 'route6', $prefix]);
            }

            $client->commit();
            $this->audit($node, 'delete', ['protocols', 'static', 'route', $prefix]);

            return back()->with('success', "Static route {$prefix} deleted.");
        } catch (\Exception $e) {
            return back()->with('error', "Failed to delete route: {$e->getMessage()}");
        }
    }
}
