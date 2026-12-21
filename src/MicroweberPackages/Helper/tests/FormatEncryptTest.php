<?php

namespace MicroweberPackages\Helper\tests;

use Illuminate\Support\Facades\Crypt;
use MicroweberPackages\Core\tests\TestCase;

class FormatEncryptTest extends TestCase
{
    public function testEncryptDecryptRoundTrip()
    {
        $format = mw()->format;

        $this->assertSame(5, $format->decrypt($format->encrypt(5)));
        $this->assertSame('hello', $format->decrypt($format->encrypt('hello')));
        $this->assertSame(['a' => 1], $format->decrypt($format->encrypt(['a' => 1])));
        $this->assertSame(false, $format->decrypt($format->encrypt(false)));
    }

    public function testDecryptDoesNotCreateObjects()
    {
        $payload = Crypt::encrypt(new \ArrayObject([1, 2]));
        $value = mw()->format->decrypt($payload);

        $this->assertNotInstanceOf(\ArrayObject::class, $value);
        $this->assertFalse(is_object($value) and !($value instanceof \__PHP_Incomplete_Class));
    }
}
