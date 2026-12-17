# Payments: the record of every dollar

Everything the club takes in or gives back is a payment. A membership paid by card, a cheque handed
over at the pool, a refund, a chargeback the bank imposed — all of them are rows in the same place,
and the season's books are built by adding them up.

*Admin → Finance → All Payments.*

> **Who can do this:** club executives and administrators.

Most of the time you never come here. Money arrives through registration or the store and records
itself. You come here when you need to answer a question about one particular payment — what did it
cost us, was it refunded, why does this member say they paid.

## What a payment holds

![A payment, and what each figure means.](figures/payment-anatomy.svg)

**Amount** is what changed hands. **Processing fee** is the card processor's cut, which is only
knowable from the processor and arrives a second or two after the payment itself. **Net received**
is the difference — what actually reached the bank.

**Type** is how it was paid: cash, cheque, e-Transfer, card, PayPal, or `staff` for money going the
other way to a coach. **Provider reference** is the processor's own identifier for the transaction,
which is what you quote when you telephone them.

**Handled by** is the person who recorded it, for anything entered by hand.

## Refunds against a payment

A payment's page lists every refund raised against it, what is **still refundable**, and — in its
own red block — anything **charged back**.

Those last two are different things and the page keeps them apart deliberately. A refund is the club
deciding to return money. A chargeback is the cardholder's bank taking it, whether the club agrees
or not, and it costs more than the payment did because the processor charges a dispute fee on top.

## When the processor knows something the books do not

This is the one thing worth understanding here, because it is silent when it goes wrong.

![The two sides, and the buttons that make them agree.](figures/provider-vs-books.svg)

Money can move at the processor without anything here being told. A refund issued from the
processor's own dashboard, a fee that settles after the payment, a refund the bank later rejects —
each reaches the books through the processor's notifications or not at all.

Two controls close the gap by asking rather than waiting:

**Record a refund made elsewhere**, on a payment's own page. It asks the processor what it actually
holds against that charge and writes only the difference. Press it on a payment nobody refunded and
it says so and changes nothing; press it twice and the second press does nothing. Use it when a
refund was issued outside this site — including one this site tried and was told had already
happened.

**Reconcile fees**, on the payments list. It asks the processor what each payment cost and records
it. Opening it reports what would change and writes nothing; applying it needs a deliberate press,
because it makes one call per payment and can clear a fee it cannot confirm.

Neither invents anything. Both ask the processor and write down the answer.

## Keeping it automatic

The reason those buttons are usually unnecessary is that the processor notifies this site as things
happen. That connection has to be set up, and when it is not, the failure is silent — money moves
and the books never hear.

It also finishes purchases. Somebody who pays and then closes the page before coming back here still
gets what they paid for, because the processor says so a moment later. Without the connection, their
card is charged and nothing is confirmed.

*Admin → Site → Site Settings* has a **Webhook check** card that tests it against the processor and
offers to repair it. If the admin panel is showing a warning about payment notifications, that card
is where it is fixed. A club whose notifications have never included refunds will have refunds
missing from its books for as long as that has been true — the two controls above are how you catch
up.

## Recording a payment by hand

**New Payment** exists for money that arrived outside the site entirely. In practice it is better to
record a payment from the thing it pays for — a membership's own page, the store order — because
that ties the money to what it bought. A payment recorded here with nothing attached is revenue the
season cannot attribute.

## Deleting

Don't, except to remove something recorded in error moments ago. A payment is a record of something
that happened; if it needs reversing, reverse it with a refund so both facts survive.

See also *Rebates and refunds* and *Managing a season's revenues and expenses*.
