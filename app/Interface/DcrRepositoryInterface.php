<?php 
namespace App\Interface;

interface DcrRepositoryInterface {

    /**
     * Charge a card
     */
    public function charge(object $payload);

}