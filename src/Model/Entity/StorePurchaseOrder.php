<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * StorePurchaseOrder Entity
 *
 * @property string $id
 * @property string|null $store_group_order_id
 * @property string|null $supplier
 * @property string|null $reference
 * @property \Cake\I18n\Date $ordered_on
 * @property \Cake\I18n\Date|null $received_on
 * @property float|string $tax_amount
 * @property float|string $shipping_amount
 * @property string|null $notes
 * @property int|null $club_expense_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\StorePurchaseOrderItem[] $store_purchase_order_items
 * @property \App\Model\Entity\ClubExpense $club_expense
 * @property \App\Model\Entity\StoreGroupOrder $store_group_order
 */
class StorePurchaseOrder extends Entity
{
    protected array $_accessible = [
        'supplier'                   => true,
        'reference'                  => true,
        'ordered_on'                 => true,
        'received_on'                => true,
        'tax_amount'                 => true,
        'shipping_amount'            => true,
        'notes'                      => true,
        'store_purchase_order_items' => true,
        'store_group_order_id'       => true,
        // Set when the order is received, never by a form.
        'club_expense_id' => false,
        'created_by'      => false,
        'modified_by'     => false,
    ];

    /** Stock that has arrived cannot be edited without the books disagreeing. */
    protected function _getIsReceived(): bool
    {
        return $this->get('received_on') !== null;
    }
}
