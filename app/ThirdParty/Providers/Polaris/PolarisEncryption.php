<?php

namespace App\ThirdParty\Providers\Polaris;

use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Interface\EncryptionInterface;
use App\Exceptions\EncryptionException;

class PolarisEncryption implements EncryptionInterface
{

    public function encrypt(array|string $data): string
    {
        $encryption_key = "";

        $source = mb_convert_encoding($encryption_key, 'UTF-16LE', 'UTF-8');
        $key = md5($source, true);
        $key .= substr($key, 0, 8);
        // a 128 bit (16 byte) key
        // append the first 8 bytes onto the end
        //Pad for PKCS7
        $block = mcrypt_get_block_size('tripledes', 'cbc');
        $len = strlen($data);
        $padding = $block - ($len % $block);
        $data .= str_repeat(chr($padding), $padding);
        $iv =  "\0\0\0\0\0\0\0\0";
        $encData = mcrypt_encrypt('tripledes', $key, $data, 'cbc', $iv);
        echo base64_encode($encData);

        return "";
    }

    public function decrypt(string $strToDecrypt): string
    {
        return "";
    }
}
