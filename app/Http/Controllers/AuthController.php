<?php

namespace App\Http\Controllers;

use App\Helpers\JwtHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use App\Models\SmsCode;
use App\Services\SmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;


class AuthController extends Controller
{
    protected SmsService $smsService;

    public function __construct(SmsService $smsService)
    {
        $this->smsService = $smsService;
    }

    /**
     * 发送短信验证码
     */
    public function sendSms(Request $request): JsonResponse
    {
        try {
            $phone = $request->input('phone');
            $type = $request->input('type', SmsCode::TYPE_LOGIN);

            // 如果是登录，检查用户是否存在
            if ($type === SmsCode::TYPE_LOGIN) {
                $user = User::findByPhone($phone);
                if (!$user) {
                    return response()->json([
                        'success' => false,
                        'message' => '该手机号未注册'
                    ], 404);
                }
            }

            // 如果是注册，检查手机号是否已被注册
            if ($type === SmsCode::TYPE_REGISTER) {
                $user = User::findByPhone($phone);
                if ($user) {
                    return response()->json([
                        'success' => false,
                        'message' => '该手机号已注册'
                    ], 400);
                }
            }

            $result = $this->smsService->sendCode($phone, $type);

            if (!$result['success']) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message']
                ], 500);
            }

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => [
                    'code' => $result['code'] ?? null,
                    'expires_in' => 600 // 10分钟过期
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('发送验证码失败', [
                'phone' => $request->phone,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => '系统异常，请稍后重试'
            ], 500);
        }
    }


    /**
     * 手机号+验证码登录
     */
    public function login(Request $request): JsonResponse
    {
        try {
            $phone = $request->input('phone');
            $code = $request->input('code');

//            // 验证验证码
//            if (!$this->smsService->verifyCode((string)$phone, (string)$code, SmsCode::TYPE_LOGIN)) {
//                return response()->json([
//                    'success' => false,
//                    'message' => '验证码错误或已过期'
//                ], 401);
//            }

            // 查找用户
            $user = User::findByPhone($phone);

//            if (!$user) {
//                // 自动注册用户（根据业务需求可选）
//                $user = User::createOrUpdateByPhone($phone);
//            }
//
//            // 更新验证时间
//            $user->phone_verified_at = now();
//            $user->save();

            // 创建访问令牌
            // 生成 Token
            $token = JwtHelper::generateToken($user->id, $user->role);

            // 记录登录日志
            Log::info('用户登录', [
                'user_id' => $user->id,
                'phone' => $phone,
                'ip' => $request->ip()
            ]);

            return response()->json([
                'success' => true,
                'message' => '登录成功',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'phone' => $user->phone,
                        'email' => $user->email,
                    ],
                    'access_token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in' => config('sanctum.expiration', 525600) // 默认1年
                ]
            ]);
        }catch(\Exception $e){
            Log::error('用户登录失败', [
                'phone' => $request->phone,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => '登录失败，请稍后重试'
            ], 500);
        }
    }

    /**
     * 获取当前用户信息
     */
    public function me(Request $request)
    {
        try {
            $user = Auth::user($request);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => '用户未登录'
                ], 401);
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'phone' => $user->phone,
                        'email' => $user->email,
                        'phone_verified_at' => $user->phone_verified_at,
                        'created_at' => $user->created_at,
                    ]
                ]
            ],200);

        } catch (\Exception $e) {
            Log::error('获取用户信息失败', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => '获取用户信息失败'
            ], 500);
        }
    }

    /**
     * 刷新 Token
     */
    public function refresh(Request $request)
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json([
                'status' => 'error',
                'message' => '未提供令牌'
            ], 401);
        }

        $newToken = JwtHelper::refreshToken($token);

        if (!$newToken) {
            return response()->json([
                'status' => 'error',
                'message' => '刷新令牌失败'
            ], 401);
        }

        return response()->json([
            'status' => 'success',
            'token' => $newToken,
            'token_type' => 'Bearer',
            'expires_in' => config('auth.token_expire', 7200)
        ]);
    }

    /**
     * 退出登录
     */
    public function logout(Request $request)
    {
        try {
            $user = Auth::user();

            if ($user) {
                // 撤销当前令牌
                $user->currentAccessToken()->delete();

                Log::info('用户退出', [
                    'user_id' => $user->id,
                    'phone' => $user->phone
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => '退出成功'
            ]);

        } catch (\Exception $e) {
            Log::error('退出登录失败', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => '退出失败'
            ], 500);
        }
    }

    /**
     * 修改密码
     */
    public function changePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        $userId = $request->input('auth_user_id');
        $user = User::find($userId);

        // 验证当前密码
        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => '当前密码错误'
            ], 401);
        }

        // 更新密码
        $user->password = Hash::make($request->new_password);
        $user->save();

        // 强制退出所有设备
        JwtHelper::removeToken($userId);

        return response()->json([
            'status' => 'success',
            'message' => '密码修改成功，请重新登录'
        ]);
    }

    /**
     * 检查用户是否为后台用户
     */
    private function isBackendUser(User $user): bool
    {
        $backendRoles = ['admin', 'super_admin', 'manager'];
        return in_array($user->role, $backendRoles);
    }
}
