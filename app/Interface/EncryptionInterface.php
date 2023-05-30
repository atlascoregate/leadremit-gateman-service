<?php

namespace App\Interface;

interface EncryptionInterface
{
    public function encrypt(array|string $string): string;

    public function decrypt(string $encoded_string): string;
}
