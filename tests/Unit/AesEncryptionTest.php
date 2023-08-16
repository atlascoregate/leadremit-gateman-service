<?php

namespace Tests\Unit;

use Tests\TestCase;

use App\Utilities\AesEncryption;
use Illuminate\Support\Facades\Log;
use function PHPUnit\Framework\assertEquals;

class AesEncryptionTest extends TestCase
{
    
    /**
     * A basic unit test example.
     */
    public function test_can_encrypt_and_decrypt_payload(): void
    {

        $string = "this is a good text";

        $aes1 = new AesEncryption();
        
        $aes2 = new AesEncryption();

        $encrypted = $aes1->encrypt($string);

        $decrypted = $aes2->decrypt($encrypted);

        assertEquals($decrypted, $string);

    }
}
