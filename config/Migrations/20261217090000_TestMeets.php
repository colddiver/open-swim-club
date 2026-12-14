<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * A test meet: the whole entry workflow tried end to end, on the card processor's sandbox, before
 * a real meet depends on it.
 *
 * - `meets.is_test`: only executives see it on the home page, only they can register, and it is
 *   left out of everything members and the public see. Ending the test deletes it with everything
 *   attached.
 * - `payments.is_test`: a payment made for a test meet, by the sandbox card or by hand. It is
 *   recorded the way a real one is, so the test is real, and every money figure leaves it out.
 */
class TestMeets extends BaseMigration
{
    public function change(): void
    {
        $this->table('meets')
            ->addColumn('is_test', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'is_published',
                'comment' => 'A meet for trying the entry workflow; sandbox payments, hidden from members',
            ])
            ->update();

        $this->table('payments')
            ->addColumn('is_test', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'status',
                'comment' => 'Made for a test meet; left out of every money figure',
            ])
            ->update();
    }
}
