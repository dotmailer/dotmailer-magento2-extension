<?php

namespace Dotdigitalgroup\Email\Test\Unit\Model\Sync\Order;

use Dotdigitalgroup\Email\Model\ResourceModel\Contact\Collection as ContactCollection;
use Dotdigitalgroup\Email\Model\ResourceModel\Contact\CollectionFactory as ContactCollectionFactory;
use Dotdigitalgroup\Email\Model\ResourceModel\Order as OrderResource;
use Dotdigitalgroup\Email\Model\ResourceModel\Order\Collection as OrderCollection;
use Dotdigitalgroup\Email\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Dotdigitalgroup\Email\Model\ResourceModel\OrderFactory as OrderResourceFactory;
use Dotdigitalgroup\Email\Model\Sync\Order\EligibleOrderSelector;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class EligibleOrderSelectorTest extends TestCase
{
    /**
     * @var OrderCollection|MockObject
     */
    private $orderCollectionMock;

    /**
     * @var ContactCollection|MockObject
     */
    private $contactCollectionMock;

    /**
     * @var OrderResource|MockObject
     */
    private $orderResourceMock;

    /**
     * @var EligibleOrderSelector
     */
    private $selector;

    protected function setUp(): void
    {
        $this->orderCollectionMock = $this->createMock(OrderCollection::class);
        $this->contactCollectionMock = $this->createMock(ContactCollection::class);
        $this->orderResourceMock = $this->createMock(OrderResource::class);

        $orderCollectionFactory = $this->createMock(OrderCollectionFactory::class);
        $orderCollectionFactory->method('create')->willReturn($this->orderCollectionMock);
        $contactCollectionFactory = $this->createMock(ContactCollectionFactory::class);
        $contactCollectionFactory->method('create')->willReturn($this->contactCollectionMock);
        $orderResourceFactory = $this->createMock(OrderResourceFactory::class);
        $orderResourceFactory->method('create')->willReturn($this->orderResourceMock);

        $this->selector = new EligibleOrderSelector(
            $orderCollectionFactory,
            $contactCollectionFactory,
            $orderResourceFactory
        );
    }

    public function testSplitsBatchAndMarksOrdersWithoutContactIdAsNotEligible()
    {
        $this->orderCollectionMock->method('getUnprocessedOrdersBatch')
            ->with(500, [1, 2])
            ->willReturn([10 => 'has@example.com', 11 => 'none@example.com', 12 => 'HAS@example.com', 13 => null]);
        $this->contactCollectionMock->method('getEmailsWithContactId')
            ->with(['has@example.com', 'none@example.com', 'HAS@example.com'], [1, 2])
            ->willReturn(['has@example.com']);

        $this->orderResourceMock->expects($this->once())
            ->method('setNotEligible')
            ->with([11, 13]);

        $this->assertSame(
            ['eligible' => [10, 12], 'fetched' => 4],
            $this->selector->select(500, [1, 2])
        );
    }

    public function testEmptyBatchTouchesNothing()
    {
        $this->orderCollectionMock->method('getUnprocessedOrdersBatch')->willReturn([]);
        $this->contactCollectionMock->expects($this->never())->method('getEmailsWithContactId');
        $this->orderResourceMock->expects($this->never())->method('setNotEligible');

        $this->assertSame(['eligible' => [], 'fetched' => 0], $this->selector->select(500, [1]));
    }
}
