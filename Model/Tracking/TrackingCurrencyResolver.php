<?php

declare(strict_types=1);

namespace Dotdigitalgroup\Email\Model\Tracking;

use Dotdigitalgroup\Email\Helper\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Resolves the currency (and converted amounts) sent in Dotdigital Tag calls.
 */
class TrackingCurrencyResolver
{
    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var PriceCurrencyInterface
     */
    private $priceCurrency;

    /**
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param PriceCurrencyInterface $priceCurrency
     */
    public function __construct(
        StoreManagerInterface $storeManager,
        ScopeConfigInterface $scopeConfig,
        PriceCurrencyInterface $priceCurrency
    ) {
        $this->storeManager = $storeManager;
        $this->scopeConfig = $scopeConfig;
        $this->priceCurrency = $priceCurrency;
    }

    /**
     * Get the currency code the Tag should report.
     *
     * @return string
     */
    public function getCurrencyCode(): string
    {
        /** @var Store $store */
        $store = $this->storeManager->getStore();

        return $this->isDisplayCurrencyActive($store)
            ? (string) $store->getCurrentCurrencyCode()
            : (string) $store->getBaseCurrencyCode();
    }

    /**
     * Convert a base currency amount into the reported currency.
     *
     * @param float $amount
     * @return float
     */
    public function convert(float $amount): float
    {
        /** @var Store $store */
        $store = $this->storeManager->getStore();
        if (!$this->isDisplayCurrencyActive($store)) {
            return $amount;
        }

        return (float) $this->priceCurrency->convertAndRound(
            $amount,
            $store,
            $store->getCurrentCurrencyCode()
        );
    }

    /**
     * Display currency is used when enabled and a rate exists for it, so code and amounts never disagree.
     *
     * @param Store $store
     * @return bool
     */
    private function isDisplayCurrencyActive(Store $store): bool
    {
        if (!$this->scopeConfig->isSetFlag(
            Config::XML_PATH_CONNECTOR_TRACKING_USE_DISPLAY_CURRENCY,
            ScopeInterface::SCOPE_STORE,
            $store->getId()
        )) {
            return false;
        }

        $displayCode = $store->getCurrentCurrencyCode();
        if ($displayCode === $store->getBaseCurrencyCode()) {
            return false;
        }

        return (bool) $store->getBaseCurrency()->getRate($displayCode);
    }
}
