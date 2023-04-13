<?php 
namespace App\Interface;

interface CardApiInterface {

    /**
     * Charge a card
     */
    public function charge(object $payload);

}