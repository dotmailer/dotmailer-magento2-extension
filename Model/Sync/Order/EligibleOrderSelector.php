<?php

declare(strict_types=1);

namespace Dotdigitalgroup\Email\Model\Sync\Order;

use Dotdigitalgroup\Email\Model\ResourceModel\Contact\CollectionFactory as ContactCollectionFactory;
use Dotdigitalgroup\Email\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Dotdigitalgroup\Email\Model\ResourceModel\OrderFactory as OrderResourceFactory;

class EligibleOrderSelector
{
    /**
     * @var OrderCollectionFactory
     */
    private $orderCollectionFactory;

    /**
     * @var ContactCollectionFactory
     */
    private $contactCollectionFactory;

    /**
     * @var OrderResourceFactory
     */
    private $orderResourceFactory;

    /**
     * @param OrderCollectionFactory $orderCollectionFactory
     * @param ContactCollectionFactory $contactCollectionFactory
     * @param OrderResourceFactory $orderResourceFactory
     */
    public function __construct(
        OrderCollectionFactory $orderCollectionFactory,
        ContactCollectionFactory $contactCollectionFactory,
        OrderResourceFactory $orderResourceFactory
    ) {
        $this->orderCollectionFactory = $orderCollectionFactory;
        $this->contactCollectionFactory = $contactCollectionFactory;
        $this->orderResourceFactory = $orderResourceFactory;
    }

    /**
     * Fetch a bounded batch of unprocessed orders and split it by eligibility for sync.
     *
     * Orders whose contact has no contact id are marked as not eligible, so that
     * they are not selected again until their contact is imported.
     *
     * @param int $limit
     * @param array $storeIds
     * @return array{eligible: int[], fetched: int}
     */
    public function select(int $limit, array $storeIds): array
    {
        $batch = $this->orderCollectionFactory->create()
            ->getUnprocessedOrdersBatch($limit, $storeIds);

        if (empty($batch)) {
            return ['eligible' => [], 'fetched' => 0];
        }

        $emails = array_values(array_unique(array_filter(array_map('strval', $batch))));
        $emailsWithContactId = empty($emails)
            ? []
            : array_map(
                'strtolower',
                $this->contactCollectionFactory->create()->getEmailsWithContactId($emails, $storeIds)
            );
        $emailsWithContactId = array_flip($emailsWithContactId);

        $eligible = [];
        $notEligible = [];
        foreach ($batch as $orderId => $email) {
            if (isset($emailsWithContactId[strtolower((string) $email)])) {
                $eligible[] = (int) $orderId;
            } else {
                $notEligible[] = (int) $orderId;
            }
        }

        $this->orderResourceFactory->create()->setNotEligible($notEligible);

        return ['eligible' => $eligible, 'fetched' => count($batch)];
    }
}
