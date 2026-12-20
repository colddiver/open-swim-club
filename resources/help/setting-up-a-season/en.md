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

<!-- requires: ai:extraction -->
With a model connected for reading, step 3 can also **read a pool schedule**: paste the pool's
lane-rental schedule or choose its file (PDF, Word or text), and a model lists the club's weekly
bookings in it as practices — day, times, pool, lanes and group — each with the words of the
schedule it came from. A row whose words are not in the schedule is left out; a pool or group the
club does not have is named in a note, and its practice comes without it. Check the list, then **Add to the schedule** to put them
beside the step's own practices, or **Replace the schedule with these**. One-off bookings and
closures in the schedule are shown as notes, not practices. Only the schedule and the names of the
club's pools and groups are sent.
<!-- /requires -->

**4. Membership Fees & Packages.** The packages people actually register for, each bundling fees
from step 2. A package can be limited to certain practice groups, to a window of availability, or
to new versus returning swimmers. A swimmer is offered only the ones that are for them: returning
packages if the club has registered them with the governing body for this swim year, new ones if
not. This is where a coach package with a fee of zero belongs, if
coaches swim free.

**5. Recurring Events.** Things that repeat — meetings, socials. Standard recurrence follows a
calendar rule ("every second Tuesday"); practice-based recurrence anchors an event to the practice
schedule, so it moves when practices move.

**6. Club Executives & Coaches.** *Optional.* This season's board and coaching staff. Giving a coach
a package here creates their swimmer membership at the same time. When you edit a season, each coach
shows the package they have. Choosing *None* removes the membership, or cancels it if the coach has
attendance or payments on it; nothing is refunded, so do that from the membership.

**7. Store Products.** *Optional.* What to offer during registration — in-stock items for immediate
purchase, or a group order with a deadline. The store can do this any time afterwards.

**8. Review & Create.** Everything in one place, with an Edit link back to any step. Nothing is
written until you confirm here.

## Starting from last season

The wizard's first page asks whether to start blank or from an earlier season. Starting from one
fills every step with that season's set-up — its fees, its weekly practices, its packages, its
board and coaches — with the fee and package dates moved by as much as the season's own dates have
moved. Nothing is created until step 8, so the copy is yours to change.

<!-- requires: ai:extraction -->
### Describing the changes

With a model connected for reading (see [AI assistance](/help/ai-assistance)), the same page has a
box under the template: **Describe the changes**. Write how the new season differs, the way you
would tell the board — *Masters moves to Tuesday and Thursday 6:00 to 7:30; the novice package goes
up to $260; add a summer package at $120 for the Juniors* — and a model makes those changes to the
copy before the wizard opens.

You see what it did first: a page lists each change step by step, what the model could not do, and
any name it used that the club does not have. A group, a pool or a fee type the description names
must already exist: one the club does not have is left out with a note, never created, and a
practice whose pool is unknown comes without one, to choose on step 3. The wizard's own checks run
too, so a new package without its dates is pointed out there. **Discard the changes** puts the plain
copy back; **Open the wizard** goes on with the changed one, to check step by step and create as
usual.

The model is sent the season's set-up — names, dates, fees, practices and packages — and the names
of the club's groups, pools and fee types. **It is never sent the executives and coaches of step 6**,
nor anything about a member: they are people, not set-up, and they carry over from the earlier
season unchanged. For the same reason it does not touch coach packages, recurring events or the
store; say so in the description and the summary lists them as not done, to change by hand.
<!-- /requires -->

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

Regeneration keeps every practice that is cancelled, that you moved to another day, time or place, or
that has attendance, guests, coaches, a workout, recorded times or photos. A practice you moved takes
the place of the usual one, which is not made again beside it. If you give that slot itself another
time or place in step 3, the new one is made as well: check those days afterwards. The other upcoming
practices are deleted and made again from step 3. Registrations are not touched. Even so, a change to step 3 in February is a change
to a calendar people are already using, so make it deliberately.

Lanes and swimmers per lane are different: change them in step 3 and the slot's practices from today
on take the new value, without regenerating. Past practices keep theirs, and so does a single practice
with lanes of its own, unless you change that same setting for its slot.

**Two people at once.** If somebody changes the season while your wizard is open, it says so and will
not save over their work: press **Open it again** to see the season as it is now. What you had typed is
lost. Everything is saved together or not at all, and what is refused takes you back to its step.

**Adding a few practices.** *Add Practices*, on the season's page, puts in practices from today on,
without touching the others. One the season already has at the same time and place is not added twice.

**Deleting a season** is only possible while it is a set-up and nothing more. Once it has memberships,
orders, sign-ups or entries in its accounts, the site refuses and says what it holds.

## Then what

Once the season exists, everything else happens on its own page — *Admin → Season Management →
Current Season*. Registrations, practices, coaches, the books. See *A tour of the season manager*.

See also *Tracking registrations with the governing body* and *Assigning coaches to practices*.
