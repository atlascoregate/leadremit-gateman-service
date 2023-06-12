<?php

namespace App\Models;

use App\Enums\ErrorCode;
use App\Traits\HashTrait;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Merchant extends Model
{
    use HasFactory;

    protected $fillable = [
        'email', 'bvn', 'name'
    ];

    public static function getMerchant($merchant_uuid)
    {
        $merchant = self::where([
            ['uuid', $merchant_uuid]
        ])->first();

        return $merchant ? $merchant : __error("Merchant not found", ErrorCode::MERCHANT_NOT_FOUND, 404);
    }


    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->uuid = Str::uuid();
            $model->test_key = 'Test_' . md5(uniqid() . time());
            $model->live_key = 'Live_' . md5(uniqid() . time());
        });
    }
}
