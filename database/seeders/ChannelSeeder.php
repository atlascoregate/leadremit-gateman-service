<?php

namespace Database\Seeders;

use App\Models\Channel;
use App\Enums\DcrProvider;
use App\Enums\CurrencyType;
use App\Enums\ChannelStatus;
use App\Enums\ChannelType;
use Illuminate\Database\Seeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class ChannelSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Channel::truncate();

        $channelsArray = [
            
            // Banks
            [
                "name"        => DcrProvider::GTB,
                "currency"    => CurrencyType::NIGERIA,
                "status"      => ChannelStatus::ACTIVE,
                "type"        => ChannelType::BANK,
                "start_range" => 0,
                "stop_range"  => 0,
                "is_default"  => false
            ],
            [
                "name"        => DcrProvider::UBA,
                "currency"    => CurrencyType::NIGERIA,
                "status"      => ChannelStatus::ACTIVE,
                "type"        => ChannelType::BANK,
                "start_range" => 0,
                "stop_range"  => 0,
                "is_default"  => false
            ],

            // Generic 
            [
                "name"        => DcrProvider::PAYSTACK,
                "currency"    => CurrencyType::NIGERIA,
                "status"      => ChannelStatus::INACTIVE,
                "type"        => ChannelType::GENERIC,
                "start_range" => 0,
                "stop_range"  => 0,
                "is_default"  => false
            ],
            [
                "name"        => DcrProvider::INTERSWITCH,
                "currency"    => CurrencyType::NIGERIA,
                "status"      => ChannelStatus::ACTIVE,
                "type"        => ChannelType::GENERIC,
                "start_range" => 0,
                "stop_range"  => 0,
                "is_default"  => true
            ]
        ];

        foreach ($channelsArray as $channel) {
            Channel::create($channel);
        }

    }
}

