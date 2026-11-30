<?php

declare(strict_types=1);

namespace Dotdigitalgroup\Email\Test\Unit\Model\Tracking;

use Dotdigitalgroup\Email\Helper\Config;
use Dotdigitalgroup\Email\Model\Tracking\TrackingCurrencyResolver;
use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TrackingCurrencyResolverTest extends TestCase
{
    /**
     * @var ScopeConfigInterface|MockObject
     */
    private $scopeConfig;

    /**
     * @var PriceCurrencyInterface|MockObject
     */
    private $priceCurrency;

    /**
     * @var Store|MockObject
     */
    private $store;

    /**
     * @var Currency|MockObject
     */
    private $baseCurrency;

    /**
     * @var TrackingCurrencyResolver
     */
    private $resolver;

    protected function setUp(): void
    {
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->priceCurrency = $this->createMock(PriceCurrencyInterface::class);
        $this->baseCurrency = $this->createMock(Currency::class);
        $this->store = $this->createMock(Store::class);
        $this->store->method('getId')->willReturn(1);
        $this->store->method('getBaseCurrencyCode')->willReturn('USD');
        $this->store->method('getBaseCurrency')->willReturn($this->baseCurrency);

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($this->store);

        $this->resolver = new TrackingCurrencyResolver($storeManager, $this->scopeConfig, $this->priceCurrency);
    }

    public function testUsesDisplayCurrencyAndConvertsWhenEnabledAndRateExists(): void
    {
        $this->enableDisplayCurrency(true);
        $this->store->method('getCurrentCurrencyCode')->willReturn('PLN');
        $this->baseCurrency->method('getRate')->with('PLN')->willReturn(4.0);
        $this->priceCurrency->expects($this->once())
            ->method('convertAndRound')
            ->with(10.0, $this->store, 'PLN')
            ->willReturn(40.0);

        $this->assertSame('PLN', $this->resolver->getCurrencyCode());
        $this->assertSame(40.0, $this->resolver->convert(10.0));
    }

    public function testUsesBaseCurrencyWhenSettingDisabled(): void
    {
        $this->enableDisplayCurrency(false);
        $this->store->method('getCurrentCurrencyCode')->willReturn('PLN');
        $this->priceCurrency->expects($this->never())->method('convertAndRound');

        $this->assertSame('USD', $this->resolver->getCurrencyCode());
        $this->assertSame(10.0, $this->resolver->convert(10.0));
    }

    public function testFallsBackToBaseCurrencyWhenRateIsMissing(): void
    {
        $this->enableDisplayCurrency(true);
        $this->store->method('getCurrentCurrencyCode')->willReturn('PLN');
        $this->baseCurrency->method('getRate')->willReturn(false);
        $this->priceCurrency->expects($this->never())->method('convertAndRound');

        $this->assertSame('USD', $this->resolver->getCurrencyCode());
        $this->assertSame(10.0, $this->resolver->convert(10.0));
    }

    private function enableDisplayCurrency(bool $enabled): void
    {
        $this->scopeConfig->method('isSetFlag')
            ->with(Config::XML_PATH_CONNECTOR_TRACKING_USE_DISPLAY_CURRENCY, ScopeInterface::SCOPE_STORE, 1)
            ->willReturn($enabled);
    }
}
