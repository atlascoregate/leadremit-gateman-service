<?php

namespace App\Models;

use App\Enums\ErrorCode;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Transaction extends Model
{
    use HasFactory;

    protected $guarded = [];

    public static function getMerchantTransaction($merchant_uuid, $merchant_tranx_reference)
    {
        $tranx = self::where([
            ['merchant_uuid', $merchant_uuid],
            ['merchant_reference', $merchant_tranx_reference]
        ])->first();

        return $tranx ? $tranx : __error("Transaction not found", ErrorCode::TRANSACTION_NOT_FOUND, 404);
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->uuid = Str::uuid();
        });
    }
}
