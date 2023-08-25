<?php

include_once __DIR__ . '/Crypt/RSA.php';
include_once __DIR__ . '/Math/BigInteger.php';


function interswitchAuthData($pan = "", $expDate = "", $cvv = "", $pin = "", $publicModulus = "", $publicExponent = "")
{
    $authDataCipher = '1Z' . $pan . 'Z' . $pin . 'Z' . $expDate . 'Z' . $cvv;
    $rsa = new Crypt_RSA();
    $modulus = new Math_BigInteger($publicModulus, 16);
    $exponent = new Math_BigInteger($publicExponent, 16);
    $rsa->loadKey(array('n' => $modulus, 'e' => $exponent));
    $rsa->setPublicKey();
    $pub_key = $rsa->getPublicKey();

    openssl_public_encrypt($authDataCipher, $encryptedData, $pub_key);
    
    $authData = base64_encode($encryptedData);

    return $authData;
}
