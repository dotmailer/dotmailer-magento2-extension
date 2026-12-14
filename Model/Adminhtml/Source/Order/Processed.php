<?php

namespace Dotdigitalgroup\Email\Model\Adminhtml\Source\Order;

use Dotdigitalgroup\Email\Model\ResourceModel\Order;

class Processed implements \Magento\Framework\Data\OptionSourceInterface
{
    /**
     * Order processed field options.
     *
     * @return array
     */
    public function toOptionArray()
    {
        return [
            [
                'value' => (string) Order::PROCESSED_NO,
                'label' => 'Not processed',
            ],
            [
                'value' => (string) Order::PROCESSED_YES,
                'label' => 'Processed',
            ],
            [
                'value' => (string) Order::PROCESSED_NOT_ELIGIBLE,
                'label' => 'Not eligible',
            ],
        ];
    }
}
