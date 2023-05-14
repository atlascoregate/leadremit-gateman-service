<?php

namespace App\Models;

use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Refund extends Model
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Get total refunds of a transaction
     * 
     * @param string $merchant_uuid Uuid of the merchant
     * @param string $merchant_reference The reference supplied by the merchant when initiating the charge
     * 
     * @return int
     */
    public static function getTotalRefund($merchant_uuid, $merchant_reference): int
    {
        return self::where([
            ['merchant_uuid', '=', $merchant_uuid],
            ['transaction_reference', '=', $merchant_reference],
        ])->sum('amount');
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->uuid = Str::uuid();
        });
    }
}
