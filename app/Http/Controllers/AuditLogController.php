<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $query = AuditLog::with(['user:id,name', 'node:id,name'])
            ->orderByDesc('created_at');

        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->input('date_from') . ' 00:00:00');
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->input('date_to') . ' 23:59:59');
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('path', 'like', "%{$search}%")
                  ->orWhere('value', 'like', "%{$search}%")
                  ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('node', fn ($n) => $n->where('name', 'like', "%{$search}%"));
            });
        }

        $logs = $query->paginate(50)->withQueryString();

        $actions = AuditLog::select('action')->distinct()->pluck('action');

        return Inertia::render('AuditLog/Index', [
            'logs' => $logs,
            'actions' => $actions,
            'filters' => $request->only(['action', 'date_from', 'date_to', 'search']),
        ]);
    }
}
