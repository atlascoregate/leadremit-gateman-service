<?php

namespace App\Models;

use App\Enums\ErrorCode;
use App\Enums\ChannelStatus;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;

class Channel extends Model
{
    use HasFactory;

    /**
     * returns true if the channel name is active -  false if it's inactive or not found
     */
    public static function isActive($name): bool
    {

        try {
            $channel = self::whereName($name)->firstOrFail();
        } catch (\Exception $ex) {
            return false;
        }

        return $channel->status === ChannelStatus::ACTIVE;
    }

    public static function getDefaultProvider()
    {

        $defaultProvider = self::whereIsDefault(true)->value('name');

        return $defaultProvider ? $defaultProvider : __error("No default provider set to handle transaction", ErrorCode::NO_IMPLEMENTATION, 500);
    }
}
