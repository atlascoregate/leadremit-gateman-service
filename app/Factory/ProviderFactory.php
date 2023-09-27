<?php

namespace App\Factory;

use App\Enums\CardBrand;
use App\Enums\ChannelStatus;
use App\Enums\ChannelType;
use App\Enums\DcrProvider;
use App\Enums\ErrorMessage;
use App\Models\Channel;
use App\Traits\DcrHelperTrait;
use App\Traits\ProvidersTrait;
use Illuminate\Support\Facades\Log;

class ProviderFactory
{
    use DcrHelperTrait, ProvidersTrait;

    /**
     * Contains card information
     * @var array $cardData
     */
    protected array $cardData = array();

    /**
     * @var float $amount
     * 
     */
    protected float $amount;

    /**
     * Handles verve card brands
     * @var string verveBrandHandler
     */
    protected string $verveBrandHandler = DcrProvider::INTERSWITCH;

    /**
     * Handles transactions in Test/Sandbox mode 
     * @var string testModeHandler
     */
    protected string $testModeHandler;

    /**
     * Class to handle the transaction
     */
    protected $resolvedClass;

    public function __construct()
    {
        $this->testModeHandler = config('gateman.testing_provider');
    }

    /**
     * Returns the resolved card data
     * @return array
     */
    public function getCardData(): array
    {
        return $this->cardData;
    }

    /**
     * Returns the resolved class instance
     */
    public function getResolvedClassInstance()
    {
        return $this->resolvedClass;
    }

    /**
     * Route cards between providers for transaction processing
     * 
     * Verve cards are processed by interswitch (Regardless of issuer) or generic providers if interswitch is inactive
     * Other cards are processed by their issuer if their issuer is integrated and active else it is sent to the generic providers
     * When a card is sent to the generic providers we match by amount range
     * if the matched range is not active then we handle using a default provider
     * 
     * @param string $bin 
     * @param float $amouunt 
     * 
     * @return self 
     */
    public function resolve(string $bin, float $amount): self
    {
        if (!isProductionInstance()) {

            $this->cardData = [
                "country" => "NIGERIA",
                "card_country_code" => "NG",
                "card_brand" => "MASTERCARD",
                "card_issuer" => "Test Bank",
                "valid" => true,
                "card_type" => "DEBIT",
            ];

            $this->resolvedClass = $this->resolveFromProvider($this->testModeHandler);

            return $this;
        }

        $this->amount = $amount;

        $cardData = $this->fetchBinData($bin);

        is_null($cardData) && __error(sprintf("Unable to resolve card - %s", $bin), 500);

        $this->cardData = $cardData;

        // Handle Verve cards with interswitch provider 
        if ($cardData['card_brand'] === CardBrand::VERVE) {

            $this->resolvedClass = $this->handleVervebrand();

            return $this;
        }

        $mappedName = $this->mapToSupportedIssuerFormat($cardData['card_issuer']);

        if (!$mappedName) {

            Log::warning(sprintf("Failed mapping resolved card issuer (%s) to supported issuer", $cardData['card_issuer']));

            $this->resolvedClass = $this->handleWithGenericProviders();

            return $this;
        }

        // validate channel status
        $isAvailable = $this->isChannelAvailable($mappedName);

        if (!$isAvailable) {

            Log::warning(sprintf("Resolved Channel (%s) is not active", $mappedName));

            $this->resolvedClass = $this->handleWithGenericProviders();

            return $this;
        }

        $this->resolvedClass = $this->resolveFromProvider($mappedName);

        return $this;
    }



    /**
     * Handles Verve brands
     * 
     * @return array
     */
    protected function handleVervebrand()
    {
        $verveChannel = $this->getVerveBrandHandler();

        if (!$verveChannel) {

            Log::warning(sprintf("Verve card handler not found (%s)", $this->verveBrandHandler));

            return $this->handleWithGenericProviders();
        }

        #check if selected verve handler is active
        if ($verveChannel->status !== ChannelStatus::ACTIVE) {

            return $this->handleWithGenericProviders();
        }

        return $this->resolveFromProvider($this->verveBrandHandler);
    }

    protected function handleWithGenericProviders()
    {
        Log::debug("Attempting to handle card processing using generic channels");

        $activeGenericChannels = $this->getActiveGenericChannels();

        Log::debug("Attempting to match processing channel by amount range");

        $selectedChannelName = null;

        foreach ($activeGenericChannels as $channel) {

            if ($this->betweenAmountRange($channel, $this->amount)) {

                $selectedChannelName = $channel->name;

                break;
            }
        }

        return is_null($selectedChannelName) ?
            $this->resolveFromProvider($this->getDefaultProviderName()) :
            $this->resolveFromProvider($selectedChannelName);
    }

    /**
     * Checks if amount is within the processing range of a channel
     * @param Channel $channel
     * @param float $amount
     * 
     * @return bool
     */
    private function betweenAmountRange(Channel $channel, float $amount): bool
    {

        $min = $channel->start_range;
        $max = $channel->stop_range;

        if ($min == 0 && $max == 0) {
            return false;
        }

        return $amount >= $min && $amount <= $max;
    }

    /**
     * @return \App\Models\Channel
     */
    protected function getVerveBrandHandler(): ?Channel
    {
        return Channel::select('status')
            ->whereName($this->verveBrandHandler)
            ->whereStatus(ChannelStatus::ACTIVE)
            ->first();
    }

    /**
     * @return string
     */
    protected function getDefaultProviderName(): string
    {
        $default = Channel::whereIsDefault(true)->value('name');

        if (!$default) {
            Log::error("No default provider set to handle transactions");

            __error(ErrorMessage::PROCESSING_ERROR, 500);
        }

        return $default;
    }

    /**
     * @return Illuminate\Database\Eloquent\Collection
     */
    protected function getActiveGenericChannels()
    {
        return Channel::whereType(ChannelType::GENERIC)
            ->whereStatus(ChannelStatus::ACTIVE)
            ->get();
    }

    /**
     * Checks if a channel is available for processing cards
     * @param string $channelName
     * @return bool
     */
    protected function isChannelAvailable(string $channelName): bool
    {
        return Channel::whereName($channelName)->whereStatus(ChannelStatus::ACTIVE)->exists();
    }
}
