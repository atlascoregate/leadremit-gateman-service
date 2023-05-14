<?php

namespace App\Interface;

interface EncryptionInterface
{
    public function encrypt(String $string);

    public function decrypt(String $encoded_string);
}
