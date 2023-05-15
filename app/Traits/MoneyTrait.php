<?php

namespace App\Traits;

use App\Enums\CurrencyType;
use App\Exceptions\MoneyException;

/**
 * Money is stored in an integer column by the smallest currency unit
 * This trait defines methods that handle these currency conversions
 */
trait MoneyTrait
{
    /**
     * This is the difference between the base and smallest units of a currency
     * e.g 1 naira == 100 kobo
     * 1 naira is the base unit and 100 kobo is the smallest unit
     */
    protected $currencyUnitsDifference = [
        'NGN' => 100
    ];


    /**
     * Convert to smallest unit depending on currency
     * @param $amount
     * 
     * @return Int
     */
    public function toSmallestUnit($currency, $amount): int
    {
        $units = $this->getCurrencyUnit($currency);

        return $amount * $units;
    }


    /**
     * Convert from smallest to Base Unit (Highest)
     * @param $amount
     * 
     * @return int|float
     */
    public function toBaseUnit($currency, $amount): int|float
    {
        $units = $this->getCurrencyUnit($currency);

        return $amount / $units;
    }

    private function getCurrencyUnit($currency)
    {

        $unit = $this->currencyUnitsDifference[$currency];

        if (!is_int($unit))
            throw new MoneyException("Invalid currency");


        return $unit;
    }


    private function toNgBaseAmt($amout_unit)
    {
        return $this->toBaseUnit(CurrencyType::NIGERIA, abs($amout_unit));
    }
}
