# Managing a season's revenues and expenses

The **Finances** tab of the season manager is the club's books for one season. Most of what appears
there is not typed in: memberships, store purchases, meet takings, processing fees and governing-body
dues arrive on their own from what the rest of the application already knows. What you enter by hand
is everything else — the pool invoice, the coaching cheque, the fundraiser, the grant.

> **Who can do this:** club executives and administrators.

## Getting there

1. **Admin → Season Management → Current Season**.
2. Open the **Finances** tab.

## Reading the summary

![The Finances tab and its six summary figures.](figures/finances-summary.svg)

Six figures sit across the top, and the distinction between them is the whole point of the page.

- **Actual Revenue** — money the club has actually been paid, net of refunds.
- **Reached the bank** — the same, minus what the payment processor took. This is the number that
  matches a bank statement.
- **Projected Revenue** — actual, plus memberships that are active but not yet paid. What the season
  is worth if everyone pays.
- **Total Expenses** — everything recorded, plus processing fees.
- **Actual Surplus** and **Projected Surplus** — the difference, on each basis.

The table below the cards walks the whole way from what members were charged to what the club kept,
line by line, and it is the quickest way to answer "why is the bank figure lower than the revenue
figure".

> Processing fees are counted **once**, as an expense — the surplus already accounts for them. A
> refund is worth knowing about here: refunding a member usually does not bring the processing fee
> back, so the club returns the money but not the cost of having collected it.

## Recording a revenue or an expense

Under the summary are two ledgers, revenue on one side and expenses on the other. Each has an
**Add** button.

![The two ledgers. Grey lines with no pencil are derived from records kept elsewhere.](figures/ledgers.svg)

1. Press **Add** on the ledger you want.
2. Choose the **type** — the categories under Admin → Season Management → Rebate Types and the
   revenue and expense types configured for the club. The type is what makes the year-end totals
   mean anything, so pick the closest one rather than leaving it blank.
3. Enter the **date**, the **amount**, and a description that will still make sense to somebody
   reading it next year. *"Cheque 214"* will not; *"Pool rental, November"* will.
4. Save. You come straight back to the Finances tab.

An expense can also say **which months it pays for**. That is not decoration: a coaching cheque
covering October and November, marked as such, removes those two months from the projection below —
which is how a projected cost turns into a real one.

## Lines you cannot edit here

Some ledger lines are grey and have no edit control. They are not stored on this page — they are
totals the application derives from records that live elsewhere, and the fix is always in the
original record rather than here:

| Line | Where it comes from |
|---|---|
| Memberships | Season registrations that have been paid, net of refunds |
| Store | Purchases received during the season, restocking, and what is recorded by hand in the store's finances |
| Meets | The books of every meet inside the season |
| Governing body — swimmers / coaches / club | Registrations filed with the governing body |
| Processing fees | What the payment processor charged |

If one of these looks wrong, correct the thing behind it. Adding a manual line to compensate makes
the total right and the books wrong.

## The projection

Below the ledgers is a projection of what the season will still cost, worked out month by month
rather than guessed:

- **Coaching** — every practice that month at the fee agreed with the coach assigned to it. A
  practice with nobody assigned is counted as one coach at what the season's coaches average, and
  the line says how much of the total is estimated. See *Assigning coaches to practices*.
- **Pool rental** — the hours booked that month at what the place charges for an hour.
- **Governing body** — what is owed for swimmers and coaches not yet filed. See *Tracking
  registrations with the governing body*.

**Nothing in the projection is in the books.** It is what the season is expected to cost, not what it
has cost. Record the real expense with the months it covers, and the month it covers disappears from
the projection — so the two never double-count.

A projection line that looks wrong is usually a schedule problem rather than a money problem: a
practice that never happened and was not cancelled, or a place with no hourly rate recorded.

## Closing the books

**Close this season's accounts** locks the season: its payments become read-only and the ledgers stop
accepting changes. Use it when the year is settled and you want the figures to stay as they are.

It is reversible — **Reopen** puts everything back — and both the closing and any reopening are
recorded, so a season that was reopened says so.
