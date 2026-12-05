# Setting up a new season

A season is the frame everything else hangs on. Practices, memberships, fees, coaches, events and
the books all belong to one, so the club builds a season once a year and then spends the year
working inside it.

The wizard does the building. What it cannot do is invent the things a season is made of — the
governing body's fee year, the pools you swim in, the waiver members sign. Those are shared across
seasons, they live elsewhere in the admin panel, and the wizard expects to find them already there.

> **Who can do this:** club executives and administrators.

## Before you start

Four things are worth having in place first. None of them is enforced, and every one of them is
annoying to discover halfway through.

![What a season is built from, and where each piece is kept.](figures/before-you-start.svg)

**The governing body and its year.** *Admin → Membership Setup → Governing Bodies.* A season borrows
its per-swimmer and per-coach fees from whichever governing-body year its dates fall inside. Add the
body, add the year, give the year a start date and an end date that cover the season you are about
to create, and fill in its fee structure. Without it the season's registration screens will tell you
the season falls outside any year, and the books will not know what filing a swimmer costs.

**The places you swim.** *Admin → Club → Places.* Every practice slot and every meet needs somewhere
to be. A place used for practices should have its lanes recorded, because that is what the
attendance screens draw.

**A liability waiver**, if the club uses one. *Admin → Membership Setup → Liability Waivers.*
Waivers are a version history rather than a document you edit: a new season takes the current
version, and past seasons keep the version their members actually signed. Write the new wording
before the season, not after people have agreed to the old one.

**Rebate types**, if you offer discounts. *Admin → Membership Setup → Rebate Types.* Family
discounts, executive discounts, and a `custom` type for one-off arrangements.

## The wizard

*Admin → Season Management → New Season.* Eight steps. Two of them are optional and can be left for
later; the rest are quicker to do now than to repair in November.

![The eight steps. Six are required, two can wait.](figures/wizard-steps.svg)

**1. Basic Information.** The name and dates, the description that appears on the public season
page, and the liability waiver members accept when they register. The dates matter more than they
look: they decide which governing-body year the season borrows fees from, and which meets fall
inside the season's books.

**2. Fee Schedules.** The individual fees this season charges — registration, club, coach, and
whatever else. These are ingredients, not prices: nobody is charged a fee schedule directly. Each
can carry a validity window and a non-refundable portion, which is what a cancellation later reads
to decide how much is actually owed back.

**3. Practice Schedule.** The weekly pattern. Enable each day that has practices and add one slot
per practice time, with its place, its start and end, the practice groups it serves, and its pool
and coaching cost. The season total is calculated as you go. This step is what generates the
individual practices on the calendar when the season is created.

**4. Membership Fees & Packages.** The packages people actually register for, each bundling fees
from step 2. A package can be limited to certain practice groups, to a window of availability, or
to new versus returning swimmers. This is where a coach package with a fee of zero belongs, if
coaches swim free.

**5. Recurring Events.** Things that repeat — meetings, socials. Standard recurrence follows a
calendar rule ("every second Tuesday"); practice-based recurrence anchors an event to the practice
schedule, so it moves when practices move.

**6. Club Executives & Coaches.** *Optional.* This season's board and coaching staff. Giving a coach
a package here creates their swimmer membership at the same time.

**7. Store Products.** *Optional.* What to offer during registration — in-stock items for immediate
purchase, or a group order with a deadline. The store can do this any time afterwards.

**8. Review & Create.** Everything in one place, with an Edit link back to any step. Nothing is
written until you confirm here.

## Pools, and not creating the same one twice

When a screen asks for a pool, type part of its name — or of its town or province. "Halifax" finds
every pool there, which matters because a pool is called Dalplex or the Canada Games Centre and
neither name says where it is. Each suggestion shows the length, the lanes and the address, so two
pools can be told apart before one is chosen.

**A pool the club already has will appear even where it has not been used before.** A pool carries
ticks saying which lists it belongs to — season practices, club events — and one that has never been
used for practices is shown here anyway, marked as not yet used for them. Choosing it adds the tick.
That is nearly always what you want: the pool exists, it was only missing from one list.

**Creating a pool where one already stands asks first.** If the address is within a hundred metres
of a pool already recorded, or the name is nearly one already in use, the form stops and shows what
it found, with a button to use that instead. Take the button unless it really is different water:
two records for one pool split its history in two, and nothing later puts them back together.

Go ahead anyway when it genuinely is a second pool — two under one roof is ordinary. If the match is
the same pool under an old name, use it here and rename it afterwards under *Admin → Club → Places*;
renaming keeps everything already attached to it.

## What happens when you press Create

The season is written, and with it every practice the step 3 pattern implies and every occurrence
of every recurring event from step 5. A season with practices four mornings a week produces a few
hundred rows. That is normal, and it is why step 3 is worth getting right.

## Changing a season afterwards

The same wizard reopens as **Edit Season** from the season's page, and it behaves the same way with
one difference: changing the practice schedule or the recurring events asks you to confirm before it
regenerates them.

Regeneration preserves what members have already done. It does not delete and rebuild — attendance,
coach assignments and registrations survive it. Even so, a change to step 3 in February is a change
to a calendar people are already using, so make it deliberately.

## Then what

Once the season exists, everything else happens on its own page — *Admin → Season Management →
Current Season*. Registrations, practices, coaches, the books. See *A tour of the season manager*.

See also *Tracking registrations with the governing body* and *Assigning coaches to practices*.
