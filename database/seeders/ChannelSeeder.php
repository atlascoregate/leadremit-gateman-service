<?php

namespace Database\Seeders;

use App\Models\Channel;
use App\Enums\DcrProvider;
use App\Enums\CurrencyType;
use App\Enums\ChannelStatus;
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
            [
                "name"       => DcrProvider::PAYSTACK,
                "currency"   => CurrencyType::NIGERIA,
                "status"     => ChannelStatus::ACTIVE,
                "is_default" => false
            ],
            [
                "name"       => DcrProvider::INTERSWITCH,
                "currency"   => CurrencyType::NIGERIA,
                "status"     => ChannelStatus::ACTIVE,
                "is_default" => true
            ]
        ];

        foreach ($channelsArray as $channel) {
            Channel::create($channel);
        }

    }
}
