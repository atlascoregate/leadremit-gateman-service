<?php

namespace App\Models;

use App\Enums\ErrorCode;
use App\Enums\ErrorMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Merchant extends Model
{
    use HasFactory;

    protected $fillable = [
        'email', 'bvn', 'name'
    ];

    public static function getMerchant($merchantId)
    {
        $merchant = self::where([
            ['merchant_id', $merchantId]
        ])->first();

        return $merchant ? $merchant : __error(ErrorMessage::MERCHANT_NOT_FOUND, 404);
    }

}
