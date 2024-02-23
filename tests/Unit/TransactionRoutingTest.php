<?php

namespace Tests\Unit;

use Tests\TestCase;

use ReflectionClass;
use App\Models\Channel;
use App\Enums\ChannelType;
use App\Enums\DcrProvider;
use App\Enums\CurrencyType;
use App\Enums\ChannelStatus;
use App\Factory\ProviderFactory;
use App\Exceptions\CustomException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Config;
use function PHPUnit\Framework\assertTrue;
use function PHPUnit\Framework\assertFalse;
use function PHPUnit\Framework\assertEquals;
use function PHPUnit\Framework\assertNotEmpty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\ThirdParty\Providers\Paystack\PaystackGateway;

class TransactionRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected $bin = "123456";

    protected $amount = "5000.00";

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_will_fail_if_neutrino_is_unable_to_resolve_card()
    {

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response([
                "country" => "NIGERIA",
                "country-code" => "NG",
                "card-brand" => "VERVE",
                "issuer" => "",
                "valid" => false,
                "card-type" => "DEBIT",
            ], 200, []),
        ]);

        $provider = new ProviderFactory();

        $this->expectException(CustomException::class);

        $provider->resolve($this->bin, $this->amount);
    }

    public function test_will_route_to_appropriate_provider_for_test_mode()
    {

        Config::set('gateman.api_instance', 'sandbox');

        Channel::insert(
            [
                "name"       => DcrProvider::INTERSWITCH,
                "currency"   => CurrencyType::NIGERIA,
                "status"     => ChannelStatus::ACTIVE,
                "type"       => ChannelType::GENERIC,
                "is_default" => true
            ],
            [
                "name"       => DcrProvider::PAYSTACK,
                "currency"   => CurrencyType::NIGERIA,
                "status"     => ChannelStatus::ACTIVE,
                "type"       => ChannelType::GENERIC,
                "is_default" => true
            ],
        );

        $cardData = [
            "country" => "NIGERIA",
            "country-code" => "NG",
            "card-brand" => "VERVE",
            "issuer" => "TEST DEMO BANK PLC",
            "valid" => true,
            "card-type" => "DEBIT",
        ];

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($cardData, 200, []),
        ]);

        $provider = new ProviderFactory();

        $resolved = $provider->resolve($this->bin, $this->amount);

        $handlerInstance = $resolved->getResolvedClassInstance();

        $this->assertInstanceOf("App\ThirdParty\Providers\Interswitch\InterswitchGateway", $handlerInstance);

        assertEquals($handlerInstance->getProviderName(), DcrProvider::INTERSWITCH);

        Config::set('gateman.api_instance', 'production');
    }

    public function test_verve_handler_will_handle_verve_cards()
    {
        Channel::create([
            "name"       => DcrProvider::INTERSWITCH,
            "currency"   => CurrencyType::NIGERIA,
            "status"     => ChannelStatus::ACTIVE,
            "type"       => ChannelType::GENERIC,
            "is_default" => true
        ]);

        $cardData = [
            "country" => "NIGERIA",
            "country-code" => "NG",
            "card-brand" => "VERVE",
            "issuer" => "TEST DEMO BANK PLC",
            "valid" => true,
            "card-type" => "DEBIT",
        ];

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($cardData, 200, []),
        ]);

        $provider = new ProviderFactory();

        $resolved = $provider->resolve($this->bin, $this->amount);

        $handlerInstance = $resolved->getResolvedClassInstance();

        $this->assertInstanceOf("App\ThirdParty\Providers\Interswitch\InterswitchGateway", $handlerInstance);

        assertEquals($resolved->getCardData(), [
            'card_type'         => $cardData['card-type'],
            'card_brand'        => $cardData['card-brand'],
            'card_issuer'       => $cardData['issuer'],
            'card_country_code' => $cardData['country-code'],
        ]);

        assertEquals($handlerInstance->getProviderName(), DcrProvider::INTERSWITCH);

        assertNotEmpty($handlerInstance->makeReference());
    }

    public function test_betweenamountrange_method_works()
    {
        $object = new ProviderFactory;
        $reflection = new ReflectionClass($object);
        $method = $reflection->getMethod('betweenAmountRange');
        $method->setAccessible(true);

        $channel = Channel::create([
            "name"        => DcrProvider::INTERSWITCH,
            "currency"    => CurrencyType::NIGERIA,
            "status"      => ChannelStatus::INACTIVE,
            "type"        => ChannelType::GENERIC,
            "start_range" => 0,
            "stop_range"  => 5000,
            "is_default"  => false
        ]);

        $result = $method->invoke($object, $channel, 1000);
        assertTrue($result);

        $result = $method->invoke($object, $channel, 6000);
        assertFalse($result);

        $channel2 = Channel::create([
            "name"        => DcrProvider::INTERSWITCH,
            "currency"    => CurrencyType::NIGERIA,
            "status"      => ChannelStatus::INACTIVE,
            "type"        => ChannelType::GENERIC,
            "start_range" => 0,
            "stop_range"  => 0,
            "is_default"  => false
        ]);

        $result = $method->invoke($object, $channel2, 6000);
        assertFalse($result);
    }

    public function test_getdefaultprovidername_method_works()
    {
        $object = new ProviderFactory;
        $reflection = new ReflectionClass($object);
        $method = $reflection->getMethod('getDefaultProviderName');
        $method->setAccessible(true);

        Channel::create([
            "name"        => DcrProvider::INTERSWITCH,
            "currency"    => CurrencyType::NIGERIA,
            "status"      => ChannelStatus::INACTIVE,
            "type"        => ChannelType::GENERIC,
            "start_range" => 0,
            "stop_range"  => 5000,
            "is_default"  => true
        ]);

        $result = $method->invoke($object);
        assertEquals(DcrProvider::INTERSWITCH, $result);

        Channel::truncate();

        $this->expectException(CustomException::class);

        $method->invoke($object);
    }

    public function test_will_use_generic_handler_if_selected_verve_handler_is_inactive()
    {

        Channel::insert([
            [
                "name"        => DcrProvider::INTERSWITCH,
                "currency"    => CurrencyType::NIGERIA,
                "status"      => ChannelStatus::INACTIVE,
                "type"        => ChannelType::GENERIC,
                "start_range" => 0,
                "stop_range"  => 0,
                "is_default"  => false
            ],
            [
                "name"        => DcrProvider::PAYSTACK,
                "currency"    => CurrencyType::NIGERIA,
                "status"      => ChannelStatus::ACTIVE,
                "type"        => ChannelType::GENERIC,
                "start_range" => 0,
                "stop_range"  => 0,
                "is_default"  => true
            ]
        ]);

        $cardData = [
            "country" => "NIGERIA",
            "country-code" => "NG",
            "card-brand" => "VERVE",
            "issuer" => "TEST DEMO BANK PLC",
            "valid" => true,
            "card-type" => "DEBIT",
        ];

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($cardData, 200, []),
        ]);

        $provider = new ProviderFactory();

        $resolved = $provider->resolve($this->bin, $this->amount);

        $handlerInstance = $resolved->getResolvedClassInstance();

        assertEquals($handlerInstance, new PaystackGateway);

        assertEquals($resolved->getCardData(), [
            'card_type'         => $cardData['card-type'],
            'card_brand'        => $cardData['card-brand'],
            'card_issuer'       => $cardData['issuer'],
            'card_country_code' => $cardData['country-code'],
        ]);

        assertEquals($handlerInstance->getProviderName(), DcrProvider::PAYSTACK);

        assertNotEmpty($handlerInstance->makeReference());
    }

    public function test_will_route_non_verve_transactions_to_active_bank()
    {

        Channel::create([
            "name"       => DcrProvider::GTB,
            "currency"   => CurrencyType::NIGERIA,
            "status"     => ChannelStatus::ACTIVE,
            "type"       => ChannelType::BANK,
            "is_default" => false
        ]);

        $cardData = [
            "country" => "NIGERIA",
            "country-code" => "NG",
            "card-brand" => "MASTERCARD",
            "issuer" => "GUARANTY TRUST BANK PLC",
            "valid" => true,
            "card-type" => "DEBIT",
        ];

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($cardData, 200, []),
        ]);

        $provider = new ProviderFactory();

        $resolved = $provider->resolve($this->bin, $this->amount);

        $handlerInstance = $resolved->getResolvedClassInstance();

        $this->assertInstanceOf("App\ThirdParty\Providers\Gtb\GtbGateway", $handlerInstance);

        assertEquals($resolved->getCardData(), [
            'card_type'         => $cardData['card-type'],
            'card_brand'        => $cardData['card-brand'],
            'card_issuer'       => $cardData['issuer'],
            'card_country_code' => $cardData['country-code'],
        ]);

        assertEquals($handlerInstance->getProviderName(), DcrProvider::GTB);

        assertNotEmpty($handlerInstance->makeReference());
    }
}
