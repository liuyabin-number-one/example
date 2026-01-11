<?php

namespace App\Helpers;

use Carbon\Carbon;
use Illuminate\Support\Str;

class JwtHelper
{
    /**
     * 生成 JWT Token
     */
    public static function generateToken($userId, $role = 'user')
    {
        // 头部
        $header = json_encode([
            'typ' => 'JWT',
            'alg' => 'HS256'
        ]);

        // 载荷
        $payload = json_encode([
            'user_id' => $userId,
            'role' => $role,
            'iat' => time(), // 签发时间
            'exp' => time() + config('auth.token_expire', 7200), // 过期时间
            'jti' => Str::random(32) // JWT ID
        ]);

        // 编码
        $base64Header = self::base64UrlEncode($header);
        $base64Payload = self::base64UrlEncode($payload);

        // 签名
        $signature = hash_hmac('sha256',
            $base64Header . "." . $base64Payload,
            config('app.key'),
            true
        );
        $base64Signature = self::base64UrlEncode($signature);

        // 生成 Token
        $token = $base64Header . "." . $base64Payload . "." . $base64Signature;

        // 保存到数据库
        //self::saveTokenToDatabase($userId, $token);

        return $token;
    }

    /**
     * 验证 JWT Token
     */
    public static function verifyToken($token)
    {
        if (!$token) {
            return false;
        }

        // 分割 Token
        $tokenParts = explode('.', $token);
        if (count($tokenParts) != 3) {
            return false;
        }

        list($base64Header, $base64Payload, $base64Signature) = $tokenParts;

        // 验证签名
        $signature = self::base64UrlDecode($base64Signature);
        $expectedSignature = hash_hmac('sha256',
            $base64Header . "." . $base64Payload,
            config('app.key'),
            true
        );

        if (!hash_equals($signature, $expectedSignature)) {
            return false;
        }

        // 解码 Payload
        $payload = json_decode(self::base64UrlDecode($base64Payload), true);

        // 检查过期时间
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            return false;
        }

        // 验证数据库中的 Token
        if (!self::validateTokenInDatabase($payload['user_id'], $token)) {
            return false;
        }

        return $payload;
    }

    /**
     * 刷新 Token
     */
    public static function refreshToken($oldToken)
    {
        $payload = self::verifyToken($oldToken);
        if (!$payload) {
            return false;
        }

        // 清除旧 Token
        self::removeToken($payload['user_id']);

        // 生成新 Token
        return self::generateToken($payload['user_id'], $payload['role']);
    }

    /**
     * 保存 Token 到数据库
     */
    private static function saveTokenToDatabase($userId, $token)
    {
        $user = \App\Models\User::find($userId);
        if ($user) {
            $user->api_token = hash('sha256', $token);
            $user->api_token_expires_at = Carbon::now()->addSeconds(config('auth.token_expire', 7200));
            $user->save();
        }
    }

    /**
     * 验证数据库中的 Token
     */
    private static function validateTokenInDatabase($userId, $token)
    {
        $user = \App\Models\User::find($userId);
        if (!$user || !$user->api_token) {
            return false;
        }

        // 检查 Token 是否匹配
        if (!hash_equals($user->api_token, hash('sha256', $token))) {
            return false;
        }

        // 检查是否过期
        if ($user->api_token_expires_at && $user->api_token_expires_at->isPast()) {
            return false;
        }

        return true;
    }

    /**
     * 移除 Token
     */
    public static function removeToken($userId)
    {
        $user = \App\Models\User::find($userId);
        if ($user) {
            $user->api_token = null;
            $user->api_token_expires_at = null;
            $user->save();
        }
    }

    /**
     * Base64 URL 编码
     */
    private static function base64UrlEncode($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Base64 URL 解码
     */
    private static function base64UrlDecode($data)
    {
        return base64_decode(str_pad(strtr($data, '-_', '+/'),
            strlen($data) % 4, '=', STR_PAD_RIGHT));
    }
}
