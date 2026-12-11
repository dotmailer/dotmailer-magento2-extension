<?php

declare(strict_types=1);

namespace Dotdigitalgroup\Email\Observer\Sales;

use Dotdigitalgroup\Email\Helper\Config;
use Dotdigitalgroup\Email\Helper\Data;
use Dotdigitalgroup\Email\Logger\Logger;
use Dotdigitalgroup\Email\Model\AutomationFactory;
use Dotdigitalgroup\Email\Model\Contact;
use Dotdigitalgroup\Email\Model\OrderFactory;
use Dotdigitalgroup\Email\Model\Queue\Data\SubscriptionDataFactory;
use Dotdigitalgroup\Email\Model\Queue\Sales\GuestListAdditionPublisher;
use Dotdigitalgroup\Email\Model\Sales\GuestListAdditionService;
use Dotdigitalgroup\Email\Model\Queue\Sync\Automation\AutomationPublisher;
use Dotdigitalgroup\Email\Model\ResourceModel\Automation;
use Dotdigitalgroup\Email\Model\ResourceModel\Automation\CollectionFactory;
use Dotdigitalgroup\Email\Model\StatusInterface;
use Dotdigitalgroup\Email\Model\Subscriber as DotdigitalSubscriber;
use Dotdigitalgroup\Email\Model\Sync\Automation\AutomationTypeHandler;
use Exception;
use InvalidArgumentException;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\MessageQueue\PublisherInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Trigger Order automation based on order state.
 */
class OrderSaveAfter implements ObserverInterface
{
    /**
     * @var Logger
     */
    private $logger;

    /**
     * @var Automation
     */
    private $automationResource;

    /**
     * @var \Dotdigitalgroup\Email\Model\ResourceModel\Order
     */
    private $orderResource;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var OrderFactory
     */
    private $emailOrderFactory;

    /**
     * @var AutomationFactory
     */
    private $automationFactory;

    /**
     * @var \Magento\Sales\Model\ResourceModel\Order\CollectionFactory
     */
    private $orderCollectionFactory;

    /**
     * @var Data
     */
    private $helper;

    /**
     * @var SerializerInterface
     */
    private $serializer;

    /**
     * @var \Dotdigitalgroup\Email\Model\ResourceModel\Contact
     */
    private $contactResource;

    /**
     * @var \Dotdigitalgroup\Email\Model\ResourceModel\Contact\CollectionFactory
     */
    private $contactCollectionFactory;

    /**
     * @var CollectionFactory
     */
    private $emailAutomationFactory;

    /**
     * @var SubscriptionDataFactory
     */
    private $subscriptionDataFactory;

    /**
     * @var AutomationPublisher
     */
    private $automationPublisher;

    /**
     * @var PublisherInterface
     */
    private $publisher;

    /**
     * @var GuestListAdditionPublisher
     */
    private $guestListAdditionPublisher;

    /**
     * @var GuestListAdditionService
     */
    private $guestListAdditionService;

    /**
     * @param Logger $logger
     * @param AutomationFactory $automationFactory
     * @param Automation $automationResource
     * @param \Dotdigitalgroup\Email\Model\ResourceModel\Order $orderResource
     * @param OrderFactory $emailOrderFactory
     * @param SerializerInterface $serializer
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManagerInterface
     * @param \Magento\Sales\Model\ResourceModel\Order\CollectionFactory $orderCollectionFactory
     * @param Data $data
     * @param \Dotdigitalgroup\Email\Model\ResourceModel\Contact $contactResource
     * @param \Dotdigitalgroup\Email\Model\ResourceModel\Contact\CollectionFactory $contactCollectionFactory
     * @param CollectionFactory $emailAutomationFactory
     * @param SubscriptionDataFactory $subscriptionDataFactory
     * @param AutomationPublisher $automationPublisher
     * @param PublisherInterface $publisher
     * @param GuestListAdditionPublisher $guestListAdditionPublisher
     * @param GuestListAdditionService $guestListAdditionService
     */
    public function __construct(
        Logger $logger,
        AutomationFactory $automationFactory,
        Automation $automationResource,
        \Dotdigitalgroup\Email\Model\ResourceModel\Order $orderResource,
        OrderFactory $emailOrderFactory,
        SerializerInterface $serializer,
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManagerInterface,
        \Magento\Sales\Model\ResourceModel\Order\CollectionFactory $orderCollectionFactory,
        Data $data,
        \Dotdigitalgroup\Email\Model\ResourceModel\Contact $contactResource,
        \Dotdigitalgroup\Email\Model\ResourceModel\Contact\CollectionFactory $contactCollectionFactory,
        CollectionFactory $emailAutomationFactory,
        SubscriptionDataFactory $subscriptionDataFactory,
        AutomationPublisher $automationPublisher,
        PublisherInterface $publisher,
        GuestListAdditionPublisher $guestListAdditionPublisher,
        GuestListAdditionService $guestListAdditionService
    ) {
        $this->logger = $logger;
        $this->serializer = $serializer;
        $this->orderResource = $orderResource;
        $this->automationResource = $automationResource;
        $this->automationFactory = $automationFactory;
        $this->emailOrderFactory = $emailOrderFactory;
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManagerInterface;
        $this->orderCollectionFactory = $orderCollectionFactory;
        $this->helper = $data;
        $this->contactResource = $contactResource;
        $this->contactCollectionFactory = $contactCollectionFactory;
        $this->emailAutomationFactory = $emailAutomationFactory;
        $this->subscriptionDataFactory = $subscriptionDataFactory;
        $this->automationPublisher = $automationPublisher;
        $this->publisher = $publisher;
        $this->guestListAdditionPublisher = $guestListAdditionPublisher;
        $this->guestListAdditionService = $guestListAdditionService;
    }

    /**
     * Save/reset the order as transactional data.
     *
     * @param Observer $observer
     *
     * @return $this
     */
    public function execute(Observer $observer)
    {
        try {
            $order = $observer->getEvent()->getOrder();
            $origEmail = $order->getOrigData('customer_email');
            $customerEmail = $order->getCustomerEmail();

            $status = $order->getStatus();
            $storeId = $order->getStoreId();
            $store = $this->storeManager->getStore($storeId);
            $storeName = $store->getName();
            $websiteId = $store->getWebsiteId();
            if (empty($storeId)) {
                $storeId = $store->getId();
            }

            $emailOrder = $this->emailOrderFactory->create()
                ->loadOrCreateOrder($order->getEntityId(), $order->getQuoteId());
            //reimport email order
            $emailOrder->setUpdatedAt($order->getUpdatedAt())
                ->setCreatedAt($order->getUpdatedAt())
                ->setStoreId($storeId)
                ->setCustomerEmail((string) $customerEmail)
                ->setProcessed(0)
                ->setOrderStatus($status);

            $this->orderResource->save($emailOrder);

            if (!$this->helper->isEnabled($websiteId)) {
                return $this;
            }

            if ($origEmail && $origEmail !== $customerEmail) {
                $this->logger->info(
                    'Exiting OrderSaveAfter observer - email change in progress.'
                );
                return $this;
            }

            $automationQueued = $this->statusCheckAutomationEnrolment(
                $order,
                $status,
                $customerEmail,
                $websiteId,
                $storeId,
                $storeName
            );

            // If customer's first order
            if ($order->getCustomerId()) {
                $orders = $this->orderCollectionFactory->create()
                    ->addFieldToFilter('customer_id', $order->getCustomerId());
                if ($orders->getSize() == 1) {
                    $automationTypeNewOrder = AutomationTypeHandler::AUTOMATION_TYPE_CUSTOMER_FIRST_ORDER;
                    $programIdNewOrder = $this->helper->getAutomationIdByType(
                        'XML_PATH_CONNECTOR_AUTOMATION_STUDIO_FIRST_ORDER',
                        $storeId
                    );
                    if ($programIdNewOrder) {
                        $automationQueued = $this->doAutomationEnrolment(
                            [
                                'programId' => $programIdNewOrder,
                                'automationType' => $automationTypeNewOrder,
                                'email' => $customerEmail,
                                'order_id' => $order->getIncrementId(),
                                'website_id' => $websiteId,
                                'store_id' => $storeId,
                                'store_name' => $storeName
                            ]
                        ) || $automationQueued;
                    }
                }
            }

            $this->resetContactByEmailAndWebsiteId($customerEmail, $websiteId, $automationQueued);

            // A queued automation enrolment (new guest order or order status) already adds the guest to
            // the list. Publishing both would race to create the same contact (contacts:identifierConflict).
            $incrementId = (string) $order->getIncrementId();
            $guestOrderAutomationQueued = $this->guestListAdditionService->isAutomationQueued($incrementId);
            if ($this->guestListAdditionService->consumePlaced($incrementId) &&
                !$automationQueued &&
                !$guestOrderAutomationQueued
            ) {
                $this->queueGuestListAddition($order, (int) $websiteId, (int) $storeId);
            }
        } catch (\Exception $e) {
            $this->logger->error('Error in OrderSaveAfter observer', [(string) $e]);
        }

        return $this;
    }

    /**
     * Reset contact based on email and website_id.
     *
     * Reset any customers, guest or subscribers after automation checks.
     * For guest subscribers, if an automation has already been queued,
     * defer subscriber sync to cron.
     *
     * @param string $email
     * @param int $websiteId
     * @param bool $automationQueued
     *
     * @throws AlreadyExistsException
     */
    private function resetContactByEmailAndWebsiteId($email, $websiteId, bool $automationQueued = false)
    {
        $contact = $this->contactCollectionFactory->create()
            ->loadByCustomerEmail($email, $websiteId);

        if (!$contact) {
            return;
        }

        $contact->setEmailImported(Contact::EMAIL_CONTACT_NOT_IMPORTED);
        $this->contactResource->save($contact);

        if (!$contact->getCustomerId() && $contact->getIsSubscriber()) {
            if ($automationQueued) {
                // Defer subscriber sync to cron to avoid racing automation-triggered contact upserts.
                $contact->setSubscriberImported(Contact::EMAIL_CONTACT_NOT_IMPORTED);
                $this->contactResource->save($contact);
                return;
            }

            // The queue will do the sync so mark as imported now.
            $contact->setSubscriberImported(Contact::EMAIL_CONTACT_IMPORTED);
            $this->contactResource->save($contact);

            $subscriptionData = $this->subscriptionDataFactory->create();
            $subscriptionData->setId($contact->getId());
            $subscriptionData->setEmail($contact->getEmail());
            $subscriptionData->setWebsiteId($contact->getWebsiteId());
            $subscriptionData->setStoreId($contact->getStoreId());
            $subscriptionData->setType('subscribe');
            $this->publisher->publish(DotdigitalSubscriber::TOPIC_NEWSLETTER_SUBSCRIPTION, $subscriptionData);
        }
    }

    /**
     * Queue the addition of a guest to the guest list of the order store.
     *
     * Runs once the order is committed. A publish failure is logged and must not affect the order.
     *
     * @param Order $order
     * @param int $websiteId
     * @param int $storeId
     *
     * @return void
     */
    private function queueGuestListAddition($order, int $websiteId, int $storeId)
    {
        if (!$this->helper->isGuestSyncEnabled($websiteId) ||
            !$this->helper->getGuestListByStoreId($storeId)
        ) {
            return;
        }

        $email = (string) $order->getCustomerEmail();
        $contact = $this->contactCollectionFactory->create()->loadByCustomerEmail($email, $websiteId);
        if (!$contact || !$contact->getId()) {
            $this->logger->error(
                'Guest list addition not queued: guest contact was not recorded',
                ['order' => $order->getIncrementId()]
            );
            return;
        }

        try {
            $this->guestListAdditionPublisher->publish(
                $websiteId,
                $storeId,
                (int) $contact->getId(),
                $email,
                (string) $order->getIncrementId()
            );
        } catch (Exception $e) {
            $this->logger->error(
                'Guest list addition publish failed',
                ['order' => $order->getIncrementId(), 'exception' => (string) $e]
            );
        }
    }

    /**
     * Save enrolment to queue for cron automation enrolment.
     *
     * @param array $data
     *
     * @return bool
     */
    private function doAutomationEnrolment($data)
    {
        if ($data['programId']) {
            try {
                $typeId = $data['order_id'];
                $automationTypeId = $data['automationType'];
                $exists = $this->emailAutomationFactory->create()
                    ->addFieldToFilter('type_id', $typeId)
                    ->addFieldToFilter('automation_type', $automationTypeId)
                    ->setPageSize(1);

                if (!$exists->getSize()) {
                    $automation = $this->automationFactory->create()
                        ->setEmail($data['email'])
                        ->setAutomationType($data['automationType'])
                        ->setEnrolmentStatus(StatusInterface::PENDING)
                        ->setTypeId($data['order_id'])
                        ->setWebsiteId($data['website_id'])
                        ->setStoreId($data['store_id'])
                        ->setStoreName($data['store_name'])
                        ->setProgramId($data['programId']);
                    $this->automationResource->save($automation);

                    $this->automationPublisher->publish($automation);
                }

                return true;
            } catch (Exception $e) {
                $this->logger->debug((string) $e, []);
                return false;
            }
        }

        $this->logger->info('automation type : ' . $data['automationType'] . ' program id not found');
        return false;
    }

    /**
     * Enrol into automation if order status matches selected statuses.
     *
     * @param Order $order
     * @param string $status
     * @param string $customerEmail
     * @param int $websiteId
     * @param int $storeId
     * @param string $storeName
     *
     * @return bool
     */
    private function statusCheckAutomationEnrolment($order, $status, $customerEmail, $websiteId, $storeId, $storeName)
    {
        $orderStatusAutomations = $this->scopeConfig->getValue(
            Config::XML_PATH_CONNECTOR_AUTOMATION_STUDIO_ORDER_STATUS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        if (null === $orderStatusAutomations) {
            return false;
        }

        $automationQueued = false;

        try {
            $configStatusAutomationMap = $this->serializer->unserialize($orderStatusAutomations);
            if (!is_array($configStatusAutomationMap)) {
                return false;
            }
            foreach ($configStatusAutomationMap as $configMap) {
                if ($configMap['status'] == $status) {
                    // Send to automation queue.
                    $automationQueued = $this->doAutomationEnrolment(
                        [
                            'programId' => $configMap['automation'],
                            'automationType' => 'order_automation_' . $status,
                            'email' => $customerEmail,
                            'order_id' => $order->getIncrementId(),
                            'website_id' => $websiteId,
                            'store_id' => $storeId,
                            'store_name' => $storeName
                        ]
                    ) || $automationQueued;
                }
            }
        } catch (InvalidArgumentException $e) {
            $this->logger->debug((string) $e, []);
            return false;
        }

        return $automationQueued;
    }
}
