<?php

declare(strict_types=1);

namespace Dotdigitalgroup\Email\Model\Order;

use Dotdigitalgroup\Email\Model\ResourceModel\OrderFactory as OrderResourceFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Makes orders that were marked as not eligible for sync eligible again,
 * once their contact has been given a contact id.
 */
class EligibilityResetter
{
    private const EMAIL_BATCH_SIZE = 500;

    /**
     * @var OrderResourceFactory
     */
    private $orderResourceFactory;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @param OrderResourceFactory $orderResourceFactory
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        OrderResourceFactory $orderResourceFactory,
        StoreManagerInterface $storeManager
    ) {
        $this->orderResourceFactory = $orderResourceFactory;
        $this->storeManager = $storeManager;
    }

    /**
     * Reset not eligible orders for the given emails, across all stores of the website.
     *
     * @param string[] $emails
     * @param int $websiteId
     * @return void
     */
    public function resetForEmails(array $emails, int $websiteId): void
    {
        $emails = array_values(array_unique(array_filter(array_map('strval', $emails))));
        if (empty($emails)) {
            return;
        }

        try {
            /** @var \Magento\Store\Model\Website $website */
            $website = $this->storeManager->getWebsite($websiteId);
            $storeIds = $website->getStoreIds();
        } catch (NoSuchEntityException $e) {
            return;
        }

        $orderResource = $this->orderResourceFactory->create();
        foreach (array_chunk($emails, self::EMAIL_BATCH_SIZE) as $emailBatch) {
            $orderResource->resetNotEligibleByEmails($emailBatch, array_values($storeIds));
        }
    }
}
