# Running a meet

The wizard builds the meet. Everything after that happens on the meet's own page, and it happens
roughly in the order the meet itself does.

*Admin → Meet Management → Meets → All Meets*, then open one.

> **Who can do this:** club executives and administrators.

## The order things happen in

![What to do when, from opening registration to filing the times.](figures/meet-timeline.svg)

Each of these is a screen on the meet, and most of them are useless before their moment and
essential during it.

## Before the deadline

**Registrations** shows who has entered, what they entered, and whether they have paid. Entries
arrive from the meet's public page; you can see and correct them here.

The counters at the top of the meet's page — total registrations, paid, clubs registered, volunteers
— are the numbers to watch in the last week. A meet with forty entries and eleven volunteers is a
meet that needs an email sent.

**Volunteers** shows each role, how many are needed, how many are filled, and who signed up for
what. It flags a role that is over-subscribed as well as one that is short, and it can email the
volunteers as a group.

**Store orders** handles anything sold with entry — the meet shirt. Items can be fulfilled or
cancelled individually, per swimmer or across a group order.

## Once entries close

**Psych sheet** lists each event with its entrants ordered by seed time. Every sheet names an event
the way the host does, with its age-group letter when it has one (`1A`, `101U`). It is the first look at
what the meet actually is, and the last chance to notice that an event has two entrants or sixty.

**Relay management** is where relay teams are built — a team per club and event, with swimmers
assigned to legs. Relays cannot seed themselves; somebody has to decide who swims.

**Heat sheet** turns the entries into heats and lanes. You choose how to seed:

- **By time**, seeding everyone in the event together, fastest heats last.
- **By age group, then time**, which keeps age groups intact and is what most masters meets want.

You also set the break between heats and between events, and what to assume for swimmers with no
recorded time. Generate it, check it, and save — the saved sheet is what the meet runs from, and
there is a PDF for the deck and a timer sheet for the officials.

Heat sheets are for pool meets. An open-water meet has no heats to make.

## On the day

Everything is printed, so this is the quiet screen. What matters is that the saved heat sheet is the
current one — regenerate it if entries changed after you last saved.

## Afterwards

**Times** is where results are entered, session by session. Saved times become the swimmers' own
records: personal bests, and club records where they qualify.

**Finances** is the meet's own books — what it cost and what it took in — and it rolls up into
whichever season the meet's start date falls inside. There is a lock here for when the books are
settled; see *Managing a season's revenues and expenses*.

## A meet that has entries is a meet you cannot restructure

Once a swimmer has entered, the wizard will not let you add or remove sessions, change which events
are in them, or alter the registration rules. Dates and times can still move. A meet whose events
came from the host's events file in age groups can be locked the same way before anyone enters; see
*Setting up a meet*.

That is deliberate: an entry points at an event in a session, and deleting the session would leave
it pointing at nothing. If a meet really must be rebuilt, cancel the entries first and tell the
swimmers.

See also *Setting up a meet* and *The building blocks of a meet*.
