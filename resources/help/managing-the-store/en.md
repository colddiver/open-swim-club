# Managing the store

The store sells club kit — suits, caps, shirts. What makes it slightly more than a shop is that
people can buy from it in three different places, and all three land in the same queue.

> **Who can do this:** club executives and administrators.

## Where orders come from

- **The storefront**, where a member browses and buys.
- **Season registration**, where store items are offered alongside the membership package.
- **Meet entry**, where a meet shirt is offered alongside the entry.

Wherever it started, it arrives in the store manager as an order to be handed over. The buyer may
not even have an account — a swimmer can enter a meet without one — so an order is not always
attached to a member.

Every order belongs to a season, because revenue is reported per season. A purchase made outside any
registration is attributed to the current season; if the club has no current season, the storefront
is closed rather than taking money that could not be accounted for.

## Stock, reserved, and available

This is the part worth understanding before anything else, because it explains numbers that
otherwise look wrong.

![On hand minus reserved is what the shop may sell.](figures/stock-model.svg)

**On hand** is what is physically in the cupboard. **Reserved** is what has been bought but not yet
handed over. **Available** is on hand minus reserved, and it is what the shop will let anyone buy.

Stock moves when goods are handed over — not when they are paid for. Somebody who orders a cap on
Monday and collects it on Thursday leaves the count unchanged until Thursday, when it drops by one.
Between those days the cap is on hand and reserved, so nobody else can buy it.

This is why a count can look untouched after a busy week of orders: nothing has been collected yet.

While somebody is paying by card, what they are paying for is kept for them for 15 minutes, so that
two people cannot both pay for the last one. The shop may say something is sold out during that time
although this screen still counts one available. If they do not pay, it is for sale again.

## Fulfilling orders

*Admin → Store → Store Manager.* **Active Orders** is the queue.

![The store manager: active orders, group orders, and what is waiting.](figures/store-manager.svg)

Regular orders list the buyer, the season, what they bought, and whether it is paid. Payment is
worked out rather than assumed: money recorded against the order, or the membership it was bought
with ("paid with registration"), or failing both, the order's own status.

Press **Fulfil** when the member has the goods in hand. Stock moves, and the buyer is emailed.
**Cancel** does the reverse and also emails them; if the order was paid by card, cancelling offers
the refund.

Goods go back on the shelf once. If an order is refunded in two parts, or refunded and then cancelled,
they are counted back in the first time only.

## Group orders

A group order is one bulk purchase with a deadline — the September suit order, a meet shirt. Members
add their sizes until the deadline, then the club places one order with the supplier.

Each member's line is fulfilled individually as the goods are distributed, so a group order empties
gradually rather than all at once. Marking a line picked up takes it out of stock, and unmarking it
puts it back. Only paid lines count toward what the club orders.

From a group order you can raise the club's own supplier order, prefilled with the paid quantities.
That is the link between what members asked for and what the club buys.

## Restocking

*Admin → Store → Restocking.* Purchase orders to suppliers. Receiving one adds to stock on hand.

A purchase order raised from a group order stays linked to it, so the question "what was this box of
suits for?" has an answer months later.

## The money

*Admin → Store → Store Finances.* What the store took in and what restocking cost, for the
season. The figures are the ones on the season's Finances tab.

Store revenue also appears on the season's own Finances tab, because a store order is season revenue
like any other. It is counted there from the ledger — money received less money refunded — so a
refunded order is already accounted for and is not subtracted twice.

## Products and variants

*Admin → Store → Products.* A product is the thing ("club cap"); a variant is the version somebody
actually buys ("club cap, navy, adult"). Stock is held per variant, because that is the level at
which the cupboard runs out.

Discontinuing a product hides it from the storefront without deleting it, so past orders keep
meaning something.

<!-- requires: ai:drafting -->
If your club has connected a model for writing (see [AI assistance](/help/ai-assistance)), the
product form has a **Draft with AI** box above the description. Write a few words — *technical suit
for racing, fits snug, sizes run small* — and **Write the draft** fills the description in every
language. On a saved product it also knows the product's name and the sizes and colours of its
variants, so it can list them; it never sends prices, stock or orders. The description is filled,
not saved, until you press Save.
<!-- /requires -->

Each photo can carry **alt text**: under the photos on a product or a variant, **Alt text** lists
them, ticked where it is written, and opens one photo's page. The storefront reads it to a member
who cannot see the photo; without it, the product's name is read.

<!-- requires: ai:drafting -->
With a model for writing that reads images (see [AI assistance](/help/ai-assistance)), that page has a
**Draft with AI** box that describes the saved photo in every language — its colour, its logo, how
the item is shown. Only the photo is sent. Read it against the photo, then press Save.
<!-- /requires -->

See also *Managing a season's revenues and expenses*.
