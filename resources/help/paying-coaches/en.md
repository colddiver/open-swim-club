# Paying coaches

Coaches are paid per practice. The club owes for a practice once it has been coached — so what is
payable is a question with a precise answer, and this screen works it out rather than asking you to.

*Admin → Finance → Staff Payouts.*

> **Who can do this:** club executives and administrators.

## What counts as payable

![Three conditions, and the one that used to be missed.](figures/payable-practices.svg)

A practice is payable when all three are true:

- **It has happened.** A season is generated months ahead, so a coach assigned to Tuesdays has
  practices on the books until June. Nobody is owed for work not yet done.
- **It went ahead.** A cancelled practice was never coached.
- **It has not been paid.**

That first condition is the one worth knowing about. Counted without it, a coach who is owed nothing
and a coach with thirty practices still to come are both "thirty practices, none paid" — which is
why the screens work out the payable figure and show that instead, and why **Pay** is available only
when something is genuinely owing.

Choose a season, and the screen lists each coach with what they are owed.

**The same Pay button is on the season's Roles tab** — *Admin → Season Management → Current
Season → Roles*, in the Coaches section — next to each coach, because that is where you already
are when you notice somebody has not been paid. Either route opens the same payment screen.

Both places print the payable count beside the button, so a disabled Pay explains itself: either
nothing has been coached yet, or nothing is owing. That section also shows when each coach was
last paid, which is what tells you whether one outstanding practice is this week's or has been
waiting since the autumn.

## The payment screen

Press **Pay** for a coach and you get everything for one payment in one place.

**Which practices.** Grouped by month, because coaches are paid monthly far more often than by the
practice. Select all, select none, or tick a month's worth. Their rate and the running total are
shown as you go.

**Expense type**, so the payment lands in the right place in the season's books, and optional
**notes**.

## The two ways to pay, and the difference

![One button moves money. The other writes it down.](figures/pay-or-record.svg)

This is the distinction the screen is built around, and it is stated on the button itself.

**Send it now through the payment provider.** The button reads **Pay $X** and it means it: the money
leaves for the coach's bank account and cannot be undone from here. This needs the coach to be set
up with the provider first.

**Record a payment you are making yourself** — e-Transfer, cheque, or cash. The button reads
**Record payment of $X** and moves nothing. You still send the e-Transfer or write the cheque; this
writes down that you did, marks those practices paid, and puts the expense in the season's books.

Either way the practices are marked paid and the books are updated. The only difference is whether
this site moved the money.

**If the provider does not answer**, nobody knows yet whether the money went. The payment is kept as
*pending* and its practices count as paid, so that nobody pays them again. Open it under *Staff
Payouts* a few minutes later and press **Finish this payment**: if the money went, that is recorded,
and if it did not, it is sent then. It cannot be sent twice.

## Setting a coach up for direct payment

Only needed if the club wants to pay coaches straight from the site.

1. On the coach's payment screen, press **Invite … to set this up**. The site emails them a link.
2. The coach opens it, signs in, and presses **Set it up with Stripe**. The site asks for their
   password once more, because this decides where their money goes.
3. They enter their own banking and tax details with the provider. **The club never sees them**, and
   nobody else can enter them in the coach's place.
4. Until they finish, the club pays them by any other method. Nothing is blocked.

The screen shows what this costs the club before you start, when the coach was last invited, and
whether they have started. **Send the invitation again** sends another email. The same link also
takes a coach who stopped part way back to where they were.

If the site says the email is switched off, turn *Coach payouts — invitation to set them up* on under
*Admin → Email → Triggers*, or give the coach the address shown.

If the payment provider is not configured for the site, this cannot be set up and the screen says
so. Cheques and e-Transfers still work.

## Afterwards

A recorded payout is a payment like any other and appears under *Admin → Finance → All Payments*,
typed `staff`, with the coach as payee. It counts as an expense in the season it belongs to.

See also *Assigning coaches to practices* and *Managing a season's revenues and expenses*.
