# Assigning coaches to practices

Who coaches which practice is recorded on the season's **Practices** tab. It is worth doing
properly for two reasons that are not obvious: it decides who can take attendance at a practice,
and it is what the season's projected coaching cost is calculated from.

> **Who can do this:** club executives and administrators.

## Before you start

The coach must already be in the Coaches section of the season's **Roles** tab. The picker on the Practices tab only
offers coaches attached to *this* season — a coach added to last season is not offered for this one,
which is deliberate: a coaching roster is a fact about a season, not about a person.

Each coach also carries the fee agreed with them for the season. That figure is what the finance
projection multiplies by, so a coach with no fee recorded is assigned perfectly well but leaves the
projection guessing.

## Getting there

1. **Admin → Season Management → Current Season**.
2. Open the **Practices** tab.

![The Practices tab. Each row carries the coaches on that practice, and a picker to add another.](figures/practices-tab.svg)

The tab lists every practice in the season, in date order, with the coaches assigned to each one.
A future practice with nobody assigned is flagged, so the gaps are visible without reading every row.

## Assigning one practice

On the practice's row, choose a name from the **+ Coach** picker. It saves immediately. A practice
can have more than one coach — assign a second the same way, and both are recorded.

To take a coach off a practice, use the remove control beside their name. Two of these ask you to
confirm first, and both warnings are worth reading:

- **A past practice.** Removing a coach from something that already happened changes the record of
  what happened, so it asks.
- **A practice a payment has been issued for.** Removing the coach does **not** reverse the payment.
  The money has gone; only the assignment is removed. If the payment was wrong, deal with it as a
  payment.

## Assigning a whole term at once

Assigning a coach practice by practice across a season is a hundred clicks. The **Bulk Coach
Assignment** panel at the top of the tab does it in one, two ways:

![The bulk panel: by day and time on the left, by practice group on the right.](figures/bulk-panel.svg)

Both look **forward only**: today's practices and those to come, leaving out any that are cancelled.
A coach on a past practice is owed for it, so those are assigned one at a time, on the practice.

**By day and time.** Choose a coach and a slot — *Tuesday 18:00*, say — and press **Assign to All**.
Every practice still to come on that weekday at that start time gets the coach. This is the one to
use for a regular weekly commitment.

**By practice group.** Choose a coach and a group — *Competitive*, *Learn to Swim* — and press
**Assign to All**. Every practice still to come of that group gets the coach, whatever day it falls on.
Use this when a coach follows a squad rather than a timeslot.

Both are **additive and safe to repeat**: a coach already assigned to a practice is skipped rather
than doubled, so running it again after adding practices to the schedule only fills the new ones.
The confirmation tells you how many practices were actually changed.

If the group option is greyed out, no practice groups exist yet. **Manage Groups** beside it leads
to where they are created, and the panel has a quick-add box for making one without leaving the page.

## What the assignment is used for

**Attendance.** A coach assigned to the season can take attendance at its practices. This is the
practical reason to keep assignments current — a coach covering for a colleague needs to be on the
season's roster to record anything.

**The season's books.** The Finances tab projects coaching cost month by month from these
assignments: each practice at its assigned coach's agreed fee. A practice with **nobody** assigned
is not free — it is counted as one coach at what the season's coaches average, because a practice
that happened had somebody at it. That estimate is flagged as an estimate. Filling the gap replaces
a guess with a figure.

See also *Managing a season's revenues and expenses* for how that projection becomes a real expense.
