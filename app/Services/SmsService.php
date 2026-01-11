<?php

namespace App\Services;

use App\Models\SmsCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use AlibabaCloud\SDK\Dysmsapi\V20170525\Dysmsapi;
use Darabonba\OpenApi\Models\Config;

class SmsService
{
    /**
     * 发送短信验证码
     */
    public function sendCode(string $phone, int $type = SmsCode::TYPE_LOGIN): array
    {
        // 频率限制：1分钟内不能重复发送
        $key = "sms_rate_limit:{$phone}";
        if (Cache::has($key)) {
            return [
                'success' => false,
                'message' => '验证码发送太频繁，请稍后再试'
            ];
        }

        // 生成验证码
        $code = $this->generateCode();

        // 保存验证码记录
        $smsCode = SmsCode::create([
            'phone' => $phone,
            'code' => $code,
            'ip' => request()->ip(),
            'type' => $type,
            'expires_at' => now()->addMinutes(10), // 10分钟过期
        ]);

        // 发送短信（生产环境使用）
        if (config('app.env') === 'production') {
            $result = $this->sendSms($phone, $code, $type);

            if (!$result['success']) {
                return $result;
            }
        } else {
            // 开发环境直接返回验证码
            Log::info("验证码发送 - 手机号: {$phone}, 验证码: {$code}");
        }

        // 设置频率限制
        Cache::put($key, true, now()->addMinute());

        return [
            'success' => true,
            'message' => '验证码发送成功',
            'code' => config('app.env') === 'production' ? null : $code // 非生产环境返回验证码
        ];
    }

    /**
     * 验证验证码
     */
    public function verifyCode(string $phone, string $code, int $type = SmsCode::TYPE_LOGIN): bool
    {
        $smsCode = SmsCode::where('phone', $phone)
            ->where('code', $code)
            ->where('type', $type)
            ->where('status', SmsCode::STATUS_UNUSED)
            ->where('expires_at', '>', now())
            ->orderBy('created_at', 'desc')
            ->first();

        if (!$smsCode) {
            return false;
        }

        // 标记为已使用
        $smsCode->markAsUsed();

        return true;
    }

    /**
     * 生成6位数字验证码
     */
    private function generateCode(): string
    {
        return str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * 发送阿里云短信
     */
    private function sendSms(string $phone, string $code, int $type): array
    {
        try {
            $config = new Config([
                'accessKeyId' => config('services.aliyun.access_key_id'),
                'accessKeySecret' => config('services.aliyun.access_key_secret'),
            ]);
            $config->endpoint = 'dysmsapi.aliyuncs.com';

            $client = new Dysmsapi($config);

            $templateCode = $this->getTemplateCode($type);

            $result = $client->sendSms([
                'phoneNumbers' => $phone,
                'signName' => config('services.aliyun.sms_sign_name'),
                'templateCode' => $templateCode,
                'templateParam' => json_encode(['code' => $code]),
            ]);

            if ($result->body->code === 'OK') {
                return ['success' => true];
            }

            Log::error('短信发送失败', [
                'phone' => $phone,
                'error' => $result->body->message
            ]);

            return [
                'success' => false,
                'message' => '短信发送失败：' . $result->body->message
            ];

        } catch (\Exception $e) {
            Log::error('短信发送异常', [
                'phone' => $phone,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'message' => '短信服务异常'
            ];
        }
    }

    /**
     * 根据类型获取短信模板
     */
    private function getTemplateCode(int $type): string
    {
        return match($type) {
            SmsCode::TYPE_LOGIN => config('services.aliyun.sms_template_login'),
            SmsCode::TYPE_REGISTER => config('services.aliyun.sms_template_register'),
            SmsCode::TYPE_RESET_PASSWORD => config('services.aliyun.sms_template_reset_password'),
            default => config('services.aliyun.sms_template_default'),
        };
    }
}
