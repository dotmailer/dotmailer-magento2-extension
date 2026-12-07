<?php

namespace Dotdigitalgroup\Email\Test\Unit\Model\AbandonedCart;

use Dotdigitalgroup\Email\Model\AbandonedCart\BasketLinkSigner;
use Magento\Framework\App\DeploymentConfig;
use PHPUnit\Framework\TestCase;

class BasketLinkSignerTest extends TestCase
{
    /**
     * @var BasketLinkSigner
     */
    private $signer;

    protected function setUp(): void
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->with('crypt/key')->willReturn('secret');
        $this->signer = new BasketLinkSigner($deploymentConfig);
    }

    public function testAcceptsOwnSignature(): void
    {
        $this->assertTrue($this->signer->isValid(5, 1, $this->signer->sign(5, 1)));
    }

    public function testSignatureIsBoundToQuoteAndStore(): void
    {
        $signature = $this->signer->sign(5, 1);

        $this->assertFalse($this->signer->isValid(6, 1, $signature));
        $this->assertFalse($this->signer->isValid(5, 2, $signature));
    }

    public function testRejectsMissingOrMalformedSignature(): void
    {
        $this->assertFalse($this->signer->isValid(5, 1, null));
        $this->assertFalse($this->signer->isValid(5, 1, ''));
        $this->assertFalse($this->signer->isValid(5, 1, ['x']));
    }
}
