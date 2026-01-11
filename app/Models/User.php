<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'id',
        'phone',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
    /**
     * 通过手机号查找用户
     */
    public static function findByPhone(string $phone): ?self
    {
        return self::where('phone', $phone)->first();
    }
    /**
     * 创建或更新手机用户
     */
    public static function createOrUpdateByPhone(string $phone): self
    {
        $user = self::findByPhone($phone);

        if (!$user) {
            $user = self::create([
                'phone' => $phone,
                'phone_verified_at' => now(),
                'name' => '用户_' . substr($phone, -4), // 默认用户名
                'password' => bcrypt(str_random(16)), // 随机密码
            ]);
        } else {
            $user->phone_verified_at = now();
            $user->save();
        }

        return $user;
    }

}
