<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AdminMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user || !$this->isAdmin($user)) {
            return response()->json([
                'message' => '无权访问此资源',
            ], 403);
        }

        return $next($request);
    }

    private function isAdmin($user): bool
    {
        $adminRoles = ['admin', 'super_admin', 'manager'];
        return in_array($user->role, $adminRoles);
    }
}
