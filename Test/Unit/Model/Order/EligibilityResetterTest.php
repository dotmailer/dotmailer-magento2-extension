<?php

namespace Dotdigitalgroup\Email\Test\Unit\Model\Order;

use Dotdigitalgroup\Email\Model\Order\EligibilityResetter;
use Dotdigitalgroup\Email\Model\ResourceModel\Order as OrderResource;
use Dotdigitalgroup\Email\Model\ResourceModel\OrderFactory as OrderResourceFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class EligibilityResetterTest extends TestCase
{
    /**
     * @var OrderResource|MockObject
     */
    private $orderResourceMock;

    /**
     * @var StoreManagerInterface|MockObject
     */
    private $storeManagerMock;

    /**
     * @var EligibilityResetter
     */
    private $resetter;

    protected function setUp(): void
    {
        $this->orderResourceMock = $this->createMock(OrderResource::class);
        $orderResourceFactory = $this->createMock(OrderResourceFactory::class);
        $orderResourceFactory->method('create')->willReturn($this->orderResourceMock);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);

        $this->resetter = new EligibilityResetter($orderResourceFactory, $this->storeManagerMock);
    }

    public function testResetsAcrossAllStoresOfTheWebsiteInBatches()
    {
        $website = $this->createMock(Website::class);
        $website->method('getStoreIds')->willReturn([1 => 1, 2 => 2]);
        $this->storeManagerMock->method('getWebsite')->with(1)->willReturn($website);

        $emails = [];
        for ($i = 0; $i < 501; $i++) {
            $emails[] = "user$i@example.com";
        }

        $this->orderResourceMock->expects($this->exactly(2))
            ->method('resetNotEligibleByEmails')
            ->with($this->anything(), [1, 2]);

        $this->resetter->resetForEmails($emails, 1);
    }

    public function testNoEmailsDoesNothing()
    {
        $this->storeManagerMock->expects($this->never())->method('getWebsite');
        $this->orderResourceMock->expects($this->never())->method('resetNotEligibleByEmails');

        $this->resetter->resetForEmails(['', ''], 1);
    }
}
