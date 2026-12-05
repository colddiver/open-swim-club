# Rebates and refunds

Two ways of charging somebody less, and the difference between them is not a detail:

- A **rebate** lowers what a member owes. It changes the fee.
- A **refund** returns money the club has already taken. It moves money.

They meet when a rebate is applied to somebody who has already paid — the fee drops below what they
handed over, and the difference has to go back. The site notices and says so.

> **Who can do this:** club executives and administrators. Apart from a manual payment entered by
> mistake (see below), only a superuser may delete anything.

![A membership: applying a rebate, and the refund it may call for.](figures/rebate-and-refund.svg)

## Rebates

### Setting up the kinds of rebate

A rebate is applied by **type**, not typed in freehand, so the year-end figures mean something.
Types live under **Admin → Membership Setup → Rebate Types**, and each is either a **fixed amount**
or a **percentage** of the fee.

The usual set is a second swimmer in a family, a mid-season join, and a club-executive rebate. Add
what your club actually gives rather than inventing possibilities.

### Applying one

1. Open the member's registration — **Season Manager → Registrations**, then the member.
2. In **Apply a Rebate**, choose the type.
3. The line beside it shows the arithmetic before you commit: *Rebate $40.00 — new total $160.00*.
4. **Apply Rebate & Notify Member**.

A rebate cannot exceed what the fee still carries; the form refuses and tells you the ceiling. More
than one rebate can apply to one membership, and they stack.

**Before or after payment both work, and they behave differently.**

- **Before** — the amount due simply drops. The member pays the reduced figure at the payment step,
  and nothing else needs doing.
- **After** — the fee falls below what they paid, and the page shows an overpayment notice:
  *"A refund of $40.00 may be required — the member paid $200.00 but the current total is
  $160.00."* Applying the rebate does **not** move the money. Read on.

## Refunds

### What refunding here actually does

**It really sends the money back to the card**, through the payment provider, when the payment came
in that way. That is not a bookkeeping entry — it is a real transaction and it is not undone by
deleting anything afterwards.

Two situations where it cannot:

- **A payment taken outside the site** — cash, cheque, e-transfer. There is nothing for the provider
  to reverse.
- **A card payment older than the provider will reverse.** The page says so and gives the age limit.

In both cases the site offers to **record** a refund instead: you send the money back yourself, and
the record keeps the books honest. The confirmation is explicit that this moves no money on its own.

### Issuing one

1. On the membership, find the payment in the payments list. Only **settled** payments count toward
   the balance and can be refunded.
2. Press **Issue Refund**. You can refund all of a payment or part of it — **All of it ($x)** fills
   the amount for you.
3. Choose a **reason**. This is required, and it is not bureaucracy: it is what the year-end figures
   are grouped by, and what the provider is told.
4. Confirm. The confirmation states plainly what will happen, and it differs depending on whether
   real money will move.

A payment already partly refunded says how much has gone, and offers only what is left.

**The member is emailed** about every refund — card or by hand — with the amount, the reason and how
it is coming back, as long as the club has the *Refund issued* notice switched on under the email
settings.

The payments list, and the refund and delete buttons in it, are on both the membership's page and
its **Edit** screen.

## Deleting a payment entered by mistake

A refund and a delete both take a payment off the balance, and they are not interchangeable:

- **Refund** when the member really paid and is getting money back. Both the payment and the refund
  stay on record, and the member is told.
- **Delete** only a payment **recorded by hand in error** — money that never arrived, a cheque typed
  in twice, a payment entered on the wrong member. It disappears from the payments list as though it
  had never been typed in, and **the member is not told**: nothing happened to their money.

The **Delete** button appears only beside manual payments, and it is refused — with the reason shown
beside the button — for:

- **A card payment.** The payment provider still has its record of it; give it back with a refund.
- **A payment that has been refunded, in part or in full.** The refund is recorded against it, so
  deleting it would leave a refund of nothing and a balance that no longer adds up.
- **A payment that also covers something else**, such as a store order, since deleting it would take
  that money off the other record too.

After a delete the membership's *paid* status is worked out again, so a member whose only payment was
the mistaken one shows as owing. The deletion is listed in **Change History**. If the payment was real
but for the wrong amount, delete it and record the right one.

### Refund reasons

**Admin → Membership Setup → Refund Reasons.** Each has the club's own wording and a mapping to one
of the three the payment provider accepts — *requested by customer*, *duplicate*, *fraudulent*. Most
are "requested by customer".

Some reasons are **built in**: other parts of the application look them up by code, so the code
cannot change and they cannot be deleted. Their wording and their mapping are yours to edit.

## The order to do things in

For a member who has paid in full and is owed money — a family rebate applied late, a mid-season
withdrawal:

1. **Apply the rebate** so the fee is right. The books should say what the member owes.
2. **Read the overpayment notice** to get the figure. Do not work it out yourself.
3. **Issue the refund** for that amount, with a reason.

Doing it the other way round — refunding first — leaves a membership whose fee still says the full
amount and whose payments do not add up to it, which reads as an unpaid member for the rest of the
season.

## What this does to the season's books

Both show up on the **Finances** tab without any further entry:

- Membership revenue is **net of refunds** — the *Actual Revenue* card already has them taken off.
- A rebate lowers the fee, so it lowers what the season expects: it shows in *Projected Revenue*.

One thing worth knowing, because it surprises people: **a refund usually does not bring the payment
processing fee back**. The club returns the member's money but not the cost of having collected it.
The Finances tab's walk from "charged" to "reached the bank" shows this, and it is why a fully
refunded payment can still leave the club slightly out of pocket.

## When the season is closed

If the season's accounts have been closed, payments, refunds and deletions are read-only and the
buttons are gone. An administrator can reopen the season from its Finances tab; the reopening is recorded. See
*Managing a season's revenues and expenses*.
