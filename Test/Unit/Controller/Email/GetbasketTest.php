<?php

namespace Dotdigitalgroup\Email\Test\Unit\Controller\Email;

use Dotdigitalgroup\Email\Controller\Email\Getbasket;
use Dotdigitalgroup\Email\Model\AbandonedCart\BasketLinkSigner;
use Dotdigitalgroup\Email\Model\Frontend\PwaUrlConfig;
use Dotdigitalgroup\Email\Test\Unit\Traits\MockBuilderCompatibilityTrait;
use Magento\Checkout\Model\Session;
use Magento\Checkout\Model\SessionFactory as CheckoutSessionFactory;
use Magento\Customer\Model\SessionFactory as CustomerSessionFactory;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class GetbasketTest extends TestCase
{
    use MockBuilderCompatibilityTrait;

    private const QUOTE_ID = 5;
    private const STORE_ID = 1;

    /**
     * @var RequestInterface|MockObject
     */
    private $requestMock;

    /**
     * @var BasketLinkSigner|MockObject
     */
    private $signerMock;

    /**
     * @var ScopeConfigInterface|MockObject
     */
    private $scopeConfigMock;

    /**
     * @var Session|MockObject
     */
    private $checkoutSessionMock;

    /**
     * @var Redirect|MockObject
     */
    private $redirectMock;

    /**
     * @var Getbasket
     */
    private $controller;

    protected function setUp(): void
    {
        $this->requestMock = $this->createMock(RequestInterface::class);
        $this->signerMock = $this->createMock(BasketLinkSigner::class);
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->checkoutSessionMock = $this->getMockBuilder(
            $this->classWithAddedMethods(Session::class, ['getQuoteId', 'setQuoteId'])
        )
            ->disableOriginalConstructor()
            ->onlyMethods(['getQuoteId', 'setQuoteId'])
            ->getMock();
        $this->redirectMock = $this->createMock(Redirect::class);

        $websiteMock = $this->createMock(Website::class);
        $websiteMock->method('getId')->willReturn(1);
        $websiteMock->method('getConfig')->willReturn('checkout/cart');

        $storeMock = $this->createMock(Store::class);
        $storeMock->method('getWebsite')->willReturn($websiteMock);
        $storeMock->method('getWebsiteId')->willReturn(1);
        $storeMock->method('getUrl')->willReturn('https://example.com/checkout/cart');

        $quoteMock = $this->getMockBuilder(
            $this->classWithAddedMethods(Quote::class, ['getCustomerEmail', 'getCustomerId', 'getStoreId'])
        )
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getStoreId', 'getStore', 'getCustomerEmail', 'getCustomerId'])
            ->getMock();
        $quoteMock->method('getId')->willReturn(self::QUOTE_ID);
        $quoteMock->method('getStoreId')->willReturn(self::STORE_ID);
        $quoteMock->method('getStore')->willReturn($storeMock);
        $quoteMock->method('getCustomerEmail')->willReturn('guest@example.com');
        $quoteMock->method('getCustomerId')->willReturn(null);

        $quoteFactoryMock = $this->createMock(QuoteFactory::class);
        $quoteFactoryMock->method('create')->willReturn($quoteMock);

        $checkoutSessionFactoryMock = $this->createMock(CheckoutSessionFactory::class);
        $checkoutSessionFactoryMock->method('create')->willReturn($this->checkoutSessionMock);

        $redirectFactoryMock = $this->createMock(RedirectFactory::class);
        $redirectFactoryMock->method('create')->willReturn($this->redirectMock);

        $contextMock = $this->createMock(Context::class);
        $contextMock->method('getRequest')->willReturn($this->requestMock);

        $storeManagerMock = $this->createMock(StoreManagerInterface::class);
        $storeManagerMock->method('getWebsite')->willReturn($websiteMock);

        $pwaUrlConfigMock = $this->createMock(PwaUrlConfig::class);
        $pwaUrlConfigMock->method('getPwaUrl')->willReturn(null);

        $this->controller = new Getbasket(
            $this->createMock(QuoteResource::class),
            $checkoutSessionFactoryMock,
            $redirectFactoryMock,
            $quoteFactoryMock,
            $contextMock,
            $this->createMock(CustomerSessionFactory::class),
            $this->scopeConfigMock,
            $pwaUrlConfigMock,
            $storeManagerMock,
            $this->signerMock
        );
    }

    /**
     * @param bool $signatureValid
     * @param bool $allowUnsigned
     * @param bool $expectAdopted
     */
    #[DataProvider('guestBasketProvider')]
    public function testGuestBasketRestoredOnlyWhenPermitted(
        bool $signatureValid,
        bool $allowUnsigned,
        bool $expectAdopted
    ): void {
        $this->requestMock->method('getParam')->willReturnMap([
            ['quote_id', null, (string) self::QUOTE_ID],
            ['sig', null, 'signature'],
        ]);
        $this->requestMock->method('getParams')->willReturn(['quote_id' => self::QUOTE_ID, 'sig' => 'signature']);
        $this->signerMock->method('isValid')
            ->with(self::QUOTE_ID, self::STORE_ID, 'signature')
            ->willReturn($signatureValid);
        $this->scopeConfigMock->method('isSetFlag')->willReturn($allowUnsigned);
        $this->checkoutSessionMock->method('getQuoteId')->willReturn(null);
        $this->checkoutSessionMock->expects($expectAdopted ? $this->once() : $this->never())
            ->method('setQuoteId')
            ->with(self::QUOTE_ID);
        $this->redirectMock->expects($this->once())
            ->method('setPath')
            ->with('https://example.com/checkout/cart')
            ->willReturnSelf();

        $this->controller->execute();
    }

    /**
     * @return array
     */
    public static function guestBasketProvider(): array
    {
        return [
            'valid signature, unsigned allowed' => [true, true, true],
            'valid signature, unsigned blocked' => [true, false, true],
            'invalid signature, unsigned allowed' => [false, true, true],
            'invalid signature, unsigned blocked' => [false, false, false],
        ];
    }
}
