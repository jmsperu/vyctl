<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FeedbackController extends Controller
{
    public function index()
    {
        return Inertia::render('Feedback');
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'organization' => 'nullable|string|max:255',
            'category' => 'required|string|in:bug,feature,general,question',
            'message' => 'required|string|max:5000',
            'rating' => 'nullable|integer|min:1|max:5',
        ]);

        Feedback::create([
            ...$request->only('name', 'email', 'organization', 'category', 'message', 'rating'),
            'ip_address' => $request->ip(),
        ]);

        return back()->with('flash', [
            'type' => 'success',
            'message' => 'Thank you for your feedback! We appreciate your input.',
        ]);
    }

    // Admin view
    public function list()
    {
        $feedback = Feedback::orderByDesc('created_at')->paginate(50);
        return Inertia::render('Admin/Feedback', [
            'feedback' => $feedback,
        ]);
    }
}
