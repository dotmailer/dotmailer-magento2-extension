<?php

namespace Dotdigitalgroup\Email\Model\ResourceModel;

use Dotdigitalgroup\Email\Setup\SchemaInterface as Schema;

class Order extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    public const PROCESSED_NO = 0;
    public const PROCESSED_YES = 1;
    public const PROCESSED_NOT_ELIGIBLE = 2;

    /**
     * Initialize resource.
     *
     * @return void
     */
    public function _construct()
    {
        $this->_init(Schema::EMAIL_ORDER_TABLE, 'email_order_id');
    }

    /**
     * Reset the email order for re-import.
     *
     * @param string|null $from
     * @param string|null $to
     *
     * @return int
     */
    public function resetOrders($from = null, $to = null)
    {
        $conn = $this->getConnection();
        if ($from && $to) {
            $where = [
                'created_at >= ?' => $from . ' 00:00:00',
                'created_at <= ?' => $to . ' 23:59:59',
                'processed IN (?)' => [self::PROCESSED_YES, self::PROCESSED_NOT_ELIGIBLE]
            ];
        } else {
            $where = ['processed IN (?)' => [self::PROCESSED_YES, self::PROCESSED_NOT_ELIGIBLE]];
        }
        $num = $conn->update(
            $this->getTable(Schema::EMAIL_ORDER_TABLE),
            [
                'processed' => 0,
            ],
            $where
        );

        return $num;
    }

    /**
     * Update orders.
     *
     * @param array $ids
     * @return void
     */
    public function setProcessed(array $ids)
    {
        if (empty($ids)) {
            return;
        }
        $connection = $this->getConnection();
        $tableName = $this->getTable(Schema::EMAIL_ORDER_TABLE);
        $connection->update(
            $tableName,
            [
                'processed' => 1,
            ],
            ["order_id IN (?)" => $ids]
        );
    }

    /**
     * Update orders.
     *
     * @param array $ids
     * @return void
     */
    public function setUnProcessed(array $ids)
    {
        if (empty($ids)) {
            return;
        }
        $connection = $this->getConnection();
        $tableName = $this->getTable(Schema::EMAIL_ORDER_TABLE);
        $connection->update(
            $tableName,
            [
                'processed' => 0,
            ],
            ["order_id IN (?)" => $ids]
        );
    }

    /**
     * Mark orders as not eligible for sync (their contact has no contact id yet).
     *
     * @param array $ids
     * @return void
     */
    public function setNotEligible(array $ids)
    {
        if (empty($ids)) {
            return;
        }
        $this->getConnection()->update(
            $this->getTable(Schema::EMAIL_ORDER_TABLE),
            ['processed' => self::PROCESSED_NOT_ELIGIBLE],
            ["order_id IN (?)" => $ids]
        );
    }

    /**
     * Make not eligible orders for the given emails eligible for sync again.
     *
     * @param array $emails
     * @param array $storeIds
     * @return int
     */
    public function resetNotEligibleByEmails(array $emails, array $storeIds): int
    {
        if (empty($emails) || empty($storeIds)) {
            return 0;
        }
        return (int) $this->getConnection()->update(
            $this->getTable(Schema::EMAIL_ORDER_TABLE),
            ['processed' => self::PROCESSED_NO],
            [
                'customer_email IN (?)' => $emails,
                'store_id IN (?)' => $storeIds,
                'processed = ?' => self::PROCESSED_NOT_ELIGIBLE,
            ]
        );
    }

    /**
     * Set imported date.
     *
     * @param array $ids
     *
     * @return void
     */
    public function setImportedDateByIds(array $ids)
    {
        try {
            $coreResource = $this->getConnection();
            $tableName = $this->getTable(Schema::EMAIL_ORDER_TABLE);

            $coreResource->update(
                $tableName,
                [
                    'last_imported_at' => gmdate('Y-m-d H:i:s'),
                ],
                ["order_id IN (?)" => $ids]
            );
        } catch (\Exception $e) {
            $this->_logger->debug((string)$e, []);
        }
    }
}
