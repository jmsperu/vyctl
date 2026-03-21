<?php

namespace App\Http\Middleware;

use App\Models\Team;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveSubdomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $rootDomain = config('app.root_domain', 'vyctl.com');

        // Extract subdomain
        $subdomain = null;
        if (str_ends_with($host, ".{$rootDomain}")) {
            $subdomain = str_replace(".{$rootDomain}", '', $host);
        }

        // No subdomain — main site (landing, login, register)
        if (!$subdomain || $subdomain === 'www') {
            return $next($request);
        }

        // demo subdomain: resolve via demo team or user
        if ($subdomain === 'demo') {
            $demoTeam = Team::where('slug', 'demo')->first();
            if ($demoTeam) {
                $request->attributes->set('subdomain_team', $demoTeam);
                session(['active_team_id' => $demoTeam->id]);
            }
            return $next($request);
        }

        // Look up team by slug
        $team = Team::where('slug', $subdomain)->first();
        if (!$team) {
            abort(404, 'Workspace not found.');
        }

        // Store team context
        $request->attributes->set('subdomain_team', $team);

        // If logged in, verify the user is a member of this team
        $authUser = $request->user();
        if ($authUser && !$authUser->isAdmin() && !$team->hasMember($authUser)) {
            // Redirect user to their own team's subdomain
            $userTeam = $authUser->currentTeam();
            if ($userTeam) {
                return redirect($userTeam->getSubdomainUrl() . $request->getRequestUri());
            }
            abort(403, 'You are not a member of this workspace.');
        }

        // Set active team in session
        if ($authUser) {
            session(['active_team_id' => $team->id]);
        }

        return $next($request);
    }
}
