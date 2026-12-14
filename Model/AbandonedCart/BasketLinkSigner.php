<?php

namespace Dotdigitalgroup\Email\Model\AbandonedCart;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\Store;

class BasketLinkSigner
{
    /**
     * Basket path for restoring stored quotes.
     */
    public const BASKET_PATH = 'connector/email/getbasket';

    /**
     * Name of the request parameter carrying the signature.
     */
    public const SIGNATURE_PARAM = 'sig';

    private const CRYPT_KEY_PATH = 'crypt/key';

    /**
     * @var DeploymentConfig
     */
    private $deploymentConfig;

    /**
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(
        DeploymentConfig $deploymentConfig
    ) {
        $this->deploymentConfig = $deploymentConfig;
    }

    /**
     * Build a signed basket URL.
     *
     * @param Store $store
     * @param int|string $quoteId
     * @return string
     * @throws NoSuchEntityException
     */
    public function getSignedUrl($store, $quoteId): string
    {
        return $store->getUrl(
            self::BASKET_PATH,
            [
                'quote_id' => $quoteId,
                self::SIGNATURE_PARAM => $this->sign($quoteId, $store->getId())
            ]
        );
    }

    /**
     * Sign a quote id for a store.
     *
     * @param int|string $quoteId
     * @param int|string $storeId
     * @return string
     */
    public function sign($quoteId, $storeId): string
    {
        return hash_hmac(
            'sha256',
            sprintf('getbasket|%d|%d', $quoteId, $storeId),
            (string) $this->deploymentConfig->get(self::CRYPT_KEY_PATH)
        );
    }

    /**
     * Check a signature in constant time.
     *
     * @param int|string $quoteId
     * @param int|string $storeId
     * @param mixed $signature
     * @return bool
     */
    public function isValid($quoteId, $storeId, $signature): bool
    {
        return is_string($signature)
            && $signature !== ''
            && hash_equals($this->sign($quoteId, $storeId), $signature);
    }
}
