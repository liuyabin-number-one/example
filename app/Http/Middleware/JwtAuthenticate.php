<?php

namespace App\Http\Middleware;

use App\Helpers\JwtHelper;
use Closure;
use Illuminate\Http\Request;

class JwtAuthenticate
{
    public function handle(Request $request, Closure $next)
    {
        $token = $this->getTokenFromRequest($request);

        if (!$token) {
            return response()->json([
                'status' => 'error',
                'message' => '未提供认证令牌'
            ], 401);
        }

        $payload = JwtHelper::verifyToken($token);

        if (!$payload) {
            return response()->json([
                'status' => 'error',
                'message' => '无效或过期的令牌'
            ], 401);
        }

        // 将用户信息添加到请求中
        $request->merge([
            'auth_user_id' => $payload['user_id'],
            'auth_user_role' => $payload['role']
        ]);

        return $next($request);
    }

    private function getTokenFromRequest(Request $request)
    {
        // 从 Authorization Header 获取
        $token = $request->bearerToken();

        // 或者从 query string 获取
        if (!$token && $request->has('token')) {
            $token = $request->query('token');
        }

        return $token;
    }
}
