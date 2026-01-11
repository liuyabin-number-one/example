<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmsCode extends Model
{
    use HasFactory;

    protected $fillable = [
        'phone',
        'code',
        'ip',
        'type',
        'status',
        'expires_at',
        'used_at'
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
        'type' => 'integer',
        'status' => 'integer'
    ];

    const TYPE_LOGIN = 1;
    const TYPE_REGISTER = 2;
    const TYPE_RESET_PASSWORD = 3;

    const STATUS_UNUSED = 0;
    const STATUS_USED = 1;

    /**
     * 验证码是否有效
     */
    public function isValid(): bool
    {
        return $this->status === self::STATUS_UNUSED
            && $this->expires_at->isFuture();
    }

    /**
     * 标记为已使用
     */
    public function markAsUsed(): void
    {
        $this->update([
            'status' => self::STATUS_USED,
            'used_at' => now()
        ]);
    }
}
