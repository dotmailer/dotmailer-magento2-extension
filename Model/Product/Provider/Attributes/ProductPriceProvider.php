<?php

declare(strict_types=1);

namespace Dotdigitalgroup\Email\Model\Product\Provider\Attributes;

use Dotdigitalgroup\Email\Api\Model\Product\Provider\Attributes\ProductPriceProviderInterface;
use Dotdigitalgroup\Email\Api\Model\Product\Provider\ProductProviderInterface;
use Dotdigitalgroup\Email\Model\Tax\TaxCalculator;
use Dotdigitalgroup\Email\Model\Tracking\TrackingCurrencyResolver;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Catalog\Model\Product;
use Magento\Store\Model\StoreManagerInterface;

class ProductPriceProvider implements ProductPriceProviderInterface
{
    /**
     * @var ProductProviderInterface
     */
    private $productProvider;

    /**
     * @var ProductProviderInterface
     */
    private $productSaleProvider;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var TaxCalculator
     */
    private $taxCalculator;

    /**
     * @var CustomerSession
     */
    private $customerSession;

    /**
     * @var TrackingCurrencyResolver
     */
    private $currencyResolver;

    /**
     * @param ProductProviderInterface $productProvider
     * @param ProductProviderInterface $productSaleProvider
     * @param StoreManagerInterface $storeManager
     * @param TaxCalculator $taxCalculator
     * @param CustomerSession $customerSession
     * @param TrackingCurrencyResolver $currencyResolver
     */
    public function __construct(
        ProductProviderInterface $productProvider,
        ProductProviderInterface $productSaleProvider,
        StoreManagerInterface $storeManager,
        TaxCalculator $taxCalculator,
        CustomerSession $customerSession,
        TrackingCurrencyResolver $currencyResolver
    ) {
        $this->productProvider = $productProvider;
        $this->productSaleProvider = $productSaleProvider;
        $this->storeManager = $storeManager;
        $this->taxCalculator = $taxCalculator;
        $this->customerSession = $customerSession;
        $this->currencyResolver = $currencyResolver;
    }

    /**
     * @inheritDoc
     */
    public function getPrice(): float
    {
        /** @var Product $product */
        $product = $this->productProvider->getProduct();
        if (!$product) {
            return 0.0;
        }

        return $this->currencyResolver->convert((float) $product->getPrice());
    }

    /**
     * @inheritDoc
     */
    public function getPriceInclTax(): float
    {
        /** @var Product $product */
        $product = $this->productProvider->getProduct();
        if (!$product) {
            return 0.0;
        }

        $price = $product->getPrice();

        return $this->currencyResolver->convert($this->taxCalculator->calculatePriceInclTax(
            $product,
            (float)$price,
            $this->getStoreId(),
            $this->getCustomerId()
        ));
    }

    /**
     * @inheritDoc
     */
    public function getSalePrice(): float
    {
        /** @var Product $product */
        $product = $this->productSaleProvider->getProduct();
        if (!$product) {
            return 0.0;
        }
        if ($product->getPrice() <= $product->getFinalPrice()) {
            return 0.0;
        }
        return $this->currencyResolver->convert((float) $product->getFinalPrice());
    }

    /**
     * @inheritDoc
     */
    public function getSalePriceInclTax(): float
    {
        /** @var Product $product */
        $product = $this->productSaleProvider->getProduct();
        if (!$product) {
            return 0.0;
        }
        if ($product->getPrice() <= $product->getFinalPrice()) {
            return 0.0;
        }

        $price = $product->getFinalPrice();

        return $this->currencyResolver->convert($this->taxCalculator->calculatePriceInclTax(
            $product,
            (float)$price,
            $this->getStoreId(),
            $this->getCustomerId()
        ));
    }

    /**
     * @inheritDoc
     */
    public function getCurrencyCode(): string
    {
        return $this->currencyResolver->getCurrencyCode();
    }

    /**
     * Get current store ID
     *
     * @return int
     */
    private function getStoreId(): int
    {
        return (int)$this->storeManager->getStore()->getId();
    }

    /**
     * Get current customer ID if available
     *
     * @return int|null
     */
    private function getCustomerId(): ?int
    {
        return $this->customerSession->isLoggedIn() ? (int)$this->customerSession->getCustomerId() : null;
    }
}
