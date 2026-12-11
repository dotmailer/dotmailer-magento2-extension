<?php

declare(strict_types=1);

namespace Dotdigitalgroup\Email\Setup\Patch\Data;

use Dotdigitalgroup\Email\Model\ResourceModel\Order as OrderResource;
use Dotdigitalgroup\Email\Setup\SchemaInterface as Schema;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Backfills email_order.customer_email and moves orders that cannot sync yet
 * (their contact has no contact id) from "not processed" to "not eligible".
 *
 * Works in chunks of email_order_id, so it is safe to re-run after an interruption.
 */
class MigrateOrdersToNotEligibleState implements DataPatchInterface
{
    private const CHUNK_SIZE = 5000;

    /**
     * @var ModuleDataSetupInterface
     */
    private $moduleDataSetup;

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     */
    public function __construct(ModuleDataSetupInterface $moduleDataSetup)
    {
        $this->moduleDataSetup = $moduleDataSetup;
    }

    /**
     * Apply patch.
     *
     * @return void
     */
    public function apply()
    {
        $connection = $this->moduleDataSetup->getConnection();
        $connection->startSetup();

        $orderTable = $this->moduleDataSetup->getTable(Schema::EMAIL_ORDER_TABLE);
        $range = $connection->fetchRow(
            $connection->select()->from(
                $orderTable,
                ['min_id' => 'MIN(email_order_id)', 'max_id' => 'MAX(email_order_id)']
            )
        );

        if (!empty($range['max_id'])) {
            for ($from = (int) $range['min_id']; $from <= (int) $range['max_id']; $from += self::CHUNK_SIZE) {
                $this->migrateChunk($connection, $from, $from + self::CHUNK_SIZE - 1);
            }
        }

        $connection->endSetup();
    }

    /**
     * Migrate a range of email_order rows.
     *
     * @param AdapterInterface $connection
     * @param int $fromId
     * @param int $toId
     * @return void
     */
    private function migrateChunk(AdapterInterface $connection, int $fromId, int $toId): void
    {
        $orderTable = $this->moduleDataSetup->getTable(Schema::EMAIL_ORDER_TABLE);
        $range = [
            'email_order_id >= ?' => $fromId,
            'email_order_id <= ?' => $toId,
        ];

        $backfill = $connection->select()
            ->from(
                ['so' => $this->moduleDataSetup->getTable('sales_order')],
                ['customer_email' => new \Zend_Db_Expr("COALESCE(so.customer_email, '')")]
            )
            ->where('so.entity_id = eo.order_id')
            ->where('eo.email_order_id >= ?', $fromId)
            ->where('eo.email_order_id <= ?', $toId)
            ->where('eo.customer_email IS NULL');
        $connection->query($connection->updateFromSelect($backfill, ['eo' => $orderTable]));

        $hasContactId = $this->getHasContactIdSelect($connection, $orderTable);

        $connection->update(
            $orderTable,
            ['processed' => OrderResource::PROCESSED_NOT_ELIGIBLE],
            $range + [
                'processed = ?' => OrderResource::PROCESSED_NO,
                'NOT EXISTS (?)' => $hasContactId,
            ]
        );

        $connection->update(
            $orderTable,
            ['processed' => OrderResource::PROCESSED_NO],
            $range + [
                'processed = ?' => OrderResource::PROCESSED_NOT_ELIGIBLE,
                'EXISTS (?)' => $hasContactId,
            ]
        );
    }

    /**
     * Subselect: the order's contact has a contact id in any store of the order's website.
     *
     * Same eligibility rule as the sync. Correlated to the unaliased email_order table.
     *
     * @param AdapterInterface $connection
     * @param string $orderTable
     * @return \Magento\Framework\DB\Select
     */
    private function getHasContactIdSelect(AdapterInterface $connection, string $orderTable)
    {
        $storeTable = $this->moduleDataSetup->getTable('store');

        return $connection->select()
            ->from(['ec' => $this->moduleDataSetup->getTable(Schema::EMAIL_CONTACT_TABLE)], [new \Zend_Db_Expr('1')])
            ->join(['contact_store' => $storeTable], 'contact_store.store_id = ec.store_id', [])
            ->join(
                ['order_store' => $storeTable],
                "order_store.store_id = {$orderTable}.store_id AND order_store.website_id = contact_store.website_id",
                []
            )
            ->where("ec.email = {$orderTable}.customer_email")
            ->where('ec.contact_id IS NOT NULL')
            ->where('ec.contact_id != 0');
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [];
    }
}
