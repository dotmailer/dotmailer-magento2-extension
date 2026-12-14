<?php

namespace Dotdigitalgroup\Email\Test\Integration\Model\Sync\Review;

use Dotdigitalgroup\Email\Helper\Config;
use Dotdigitalgroup\Email\Model\Importer;
use Dotdigitalgroup\Email\Model\Sync\Review;
use Dotdigitalgroup\Email\Test\Integration\MocksApiResponses;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Review\Model\Review as MagentoReview;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Workaround\Override\Fixture\Resolver;

/**
 * @magentoDataFixtureBeforeTransaction Magento/Store/_files/second_website_with_store_group_and_store.php
 */
class ReviewTest extends \PHPUnit\Framework\TestCase
{
    use MocksApiResponses;

    private const BASE_WEBSITE_CODE = 'base';
    private const SECOND_WEBSITE_CODE = 'test';

    /**
     * @var Review
     */
    private $reviewSync;

    /**
     * @var \Magento\Framework\ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @var SerializerInterface
     */
    private $serializer;

    /**
     * @var CustomerRepositoryInterface
     */
    private $customerRepository;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    public function setUp() :void
    {
        $this->objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();

        $this->serializer = $this->objectManager->get(SerializerInterface::class);
        $this->customerRepository = $this->objectManager->get(CustomerRepositoryInterface::class);
        $this->storeManager = $this->objectManager->create(StoreManagerInterface::class);
        $this->reviewSync = $this->objectManager->create(Review::class);
    }

    private function runSyncs($configurations)
    {
        foreach ($configurations as $websiteCode => $reviewSyncEnabled) {
            $this->setApiConfigFlags([
                Config::XML_PATH_CONNECTOR_SYNC_REVIEW_ENABLED => $reviewSyncEnabled,
            ], $websiteCode, \Magento\Store\Model\ScopeInterface::SCOPE_WEBSITES);
        }

        $this->reviewSync->sync();
    }

    private function getMagentoReview(string $title): MagentoReview
    {
        $review = $this->objectManager->create(
            \Magento\Review\Model\ResourceModel\Review\Collection::class
        )->addFieldToFilter('title', $title)->getFirstItem();

        $this->assertNotEmpty($review->getId(), sprintf('Fixture review "%s" was not created.', $title));

        return $review;
    }

    private function getEmailReview(MagentoReview $mageReview)
    {
        $emailReview = $this->objectManager->create(
            \Dotdigitalgroup\Email\Model\ResourceModel\Review\Collection::class
        )->addFieldToFilter('review_id', $mageReview->getReviewId())->getFirstItem();

        $this->assertNotEmpty(
            $emailReview->getId(),
            sprintf('Connector review was not created for Magento review %s.', $mageReview->getReviewId())
        );

        return $emailReview;
    }

    private function getImportedReviewData(MagentoReview $mageReview, int $websiteId): array
    {
        $importerCollection = $this->objectManager->create(
            \Dotdigitalgroup\Email\Model\ResourceModel\Importer\Collection::class
        )->addFieldToFilter('website_id', $websiteId)
            ->addFieldToFilter('import_type', Importer::IMPORT_TYPE_REVIEWS);

        foreach ($importerCollection as $importer) {
            if (!$importer->getImportData()) {
                continue;
            }

            $importedData = $this->serializer->unserialize($importer->getImportData());
            $reviewData = $importedData[$mageReview->getReviewId()] ?? null;
            if (is_array($reviewData)) {
                return [
                    'importer' => $importer,
                    'review' => $reviewData,
                ];
            }
        }

        $this->fail(sprintf(
            'No review import was queued for Magento review %s on website %s.',
            $mageReview->getReviewId(),
            $websiteId
        ));
    }

    private function assertReviewWasSyncedForWebsite(string $reviewTitle, string $websiteCode): void
    {
        $mageReview = $this->getMagentoReview($reviewTitle);
        $website = $this->storeManager->getWebsite($websiteCode);
        $import = $this->getImportedReviewData($mageReview, (int)$website->getId());
        $importer = $import['importer'];
        $importedData = $import['review'];
        $emailReview = $this->getEmailReview($mageReview);
        $store = $this->storeManager->getStore((int)$emailReview->getStoreId());
        $customer = $this->customerRepository->getById((int)$mageReview->getCustomerId());
        $product = $this->objectManager->get(ProductRepositoryInterface::class)->getById(
            (int)$mageReview->getEntityPkValue(),
            false,
            (int)$store->getId()
        );

        $this->assertEquals(Importer::IMPORT_TYPE_REVIEWS, $importer->getImportType());
        $this->assertEquals(Importer::MODE_BULK, $importer->getImportMode());
        $this->assertEquals(Importer::NOT_IMPORTED, $importer->getImportStatus());
        $this->assertEquals($mageReview->getReviewId(), $importedData['id']);
        $this->assertEquals($mageReview->getCustomerId(), $importedData['customerId']);
        $this->assertEquals($customer->getEmail(), $importedData['email']);
        $this->assertEquals($product->getName(), $importedData['productName']);
        $this->assertEquals($product->getSku(), $importedData['productSku']);
        $this->assertEquals($website->getName(), $importedData['websiteName']);
        $this->assertEquals($store->getName(), $importedData['storeName']);
    }

    /**
     * @magentoAppIsolation enabled
     * @magentoDbIsolation enabled
     * @magentoDataFixture loadFixture
     */
    public function testThatInTwoWebsiteInstanceWeAreSyncingTheCorrectDataForBaseWebsite()
    {
        $configurations = [
            self::BASE_WEBSITE_CODE => 1,
            self::SECOND_WEBSITE_CODE => 1
        ];

        $this->runSyncs($configurations);

        $this->assertReviewWasSyncedForWebsite('Review Summary', self::BASE_WEBSITE_CODE);
    }

    public static function loadFixture()
    {
        Resolver::getInstance()->requireDataFixture(
            'Magento/Review/_files/customer_review_with_rating.php'
        );
        Resolver::getInstance()->requireDataFixture(
            'Dotdigitalgroup_Email::Test/Integration/_files/customer_review_with_rating_second_website.php'
        );
    }

    /**
     * @magentoAppIsolation enabled
     * @magentoDbIsolation enabled
     * @magentoDataFixture loadFixture
     */
    public function testThatInTwoWebsiteInstanceWeAreSyncingTheCorrectDataForSecondWebsite()
    {
        $configurations = [
            self::BASE_WEBSITE_CODE => 1,
            self::SECOND_WEBSITE_CODE => 1
        ];

        $this->runSyncs($configurations);

        $this->assertReviewWasSyncedForWebsite(
            'Review Summary second website',
            self::SECOND_WEBSITE_CODE
        );
    }

    /**
     * @magentoAppIsolation enabled
     * @magentoDbIsolation enabled
     * @magentoDataFixture loadFixture
     */
    public function testThatGivenASingleReviewWhenSyncedTheEmailReviewHasTheCorrectCustomerId()
    {
        $mageReview = $this->getMagentoReview('Review Summary');

        $configurations = [
            self::BASE_WEBSITE_CODE => 1,
            self::SECOND_WEBSITE_CODE => 0
        ];

        $this->runSyncs($configurations);

        $emailReview = $this->getEmailReview($mageReview);
        $this->assertEquals($mageReview->getCustomerId(), $emailReview->getCustomerId());
    }

    /**
     * @magentoAppIsolation enabled
     * @magentoDbIsolation enabled
     * @magentoDataFixture loadFixture
     */
    public function testThatGivenASingleReviewWhenSyncedTheEmailReviewIsMarkedAsImported()
    {
        $mageReview = $this->getMagentoReview('Review Summary');

        $configurations = [
            self::BASE_WEBSITE_CODE => 1,
            self::SECOND_WEBSITE_CODE => 0
        ];

        $this->runSyncs($configurations);

        $emailReview = $this->getEmailReview($mageReview);
        $this->assertEquals(1, $emailReview->getReviewImported());
    }
}
