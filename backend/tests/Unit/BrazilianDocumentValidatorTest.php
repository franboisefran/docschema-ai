<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Extraction\Services\BrazilianDocumentValidator;
use PHPUnit\Framework\TestCase;

class BrazilianDocumentValidatorTest extends TestCase
{
    public function test_it_validates_cpfs_with_or_without_punctuation(): void
    {
        $validator = new BrazilianDocumentValidator;

        $this->assertTrue($validator->isValid('529.982.247-25'));
        $this->assertTrue($validator->isValid('52998224725'));
        $this->assertFalse($validator->isValid('529.982.247-26'));
        $this->assertFalse($validator->isValid('111.111.111-11'));
    }

    public function test_it_validates_cnpjs_with_or_without_punctuation(): void
    {
        $validator = new BrazilianDocumentValidator;

        $this->assertTrue($validator->isValid('11.222.333/0001-81'));
        $this->assertTrue($validator->isValid('11222333000181'));
        $this->assertFalse($validator->isValid('11.222.333/0001-82'));
        $this->assertFalse($validator->isValid('00.000.000/0000-00'));
    }

    public function test_it_rejects_documents_with_invalid_length(): void
    {
        $validator = new BrazilianDocumentValidator;

        $this->assertFalse($validator->isValid('123456'));
        $this->assertFalse($validator->isValid(''));
    }
}
