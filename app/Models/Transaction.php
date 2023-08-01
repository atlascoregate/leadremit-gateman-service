<?php

namespace App\Models;

use App\Enums\ErrorCode;
use App\Enums\ErrorMessage;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use HasFactory;

    protected $guarded = [];

    public static function getMerchantTransaction($merchant_id, $merchant_tranx_reference)
    {
        $tranx = self::where([
            ['merchant_id', $merchant_id],
            ['merchant_reference', $merchant_tranx_reference]
        ])->first();

        return $tranx ? $tranx : __error(ErrorMessage::TRANSACTION_NOT_FOUND, 404);
    }

    public function merchant(): BelongsTo 
    {
        return $this->belongsTo(Merchant::class);

    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->uuid = Str::uuid();
        });
    }
}
