# Setting up a meet

The meet wizard handles two quite different jobs, and the first question it asks decides which one
you are doing.

A meet the club **hosts** is an event you run: sessions, events, heats, volunteers, entry fees, a
heat sheet. A meet another organisation hosts is something your swimmers *attend*, and most of that
machinery is somebody else's problem. The wizard knows this, and hides the steps that do not apply
rather than asking you to fill them in and ignore them.

> **Who can do this:** club executives and administrators.

## The two questions that shape everything

*Admin → Meet Management → Meets → New Meet.* Step 1 asks both.

![Hosting and registration mode decide which steps the wizard shows.](figures/meet-kinds.svg)

**Who hosts it.** *Internally hosted* means the club organises it. *Externally hosted* means another
organisation does, and you supply a meet URL instead of a programme.

**How swimmers register**, which is only asked for an external meet. *Club-managed* means the club
collects entries here and submits them in bulk. *Individual* means swimmers enter themselves on the
host's own site, and this record exists so the meet appears on the club calendar and so the club
knows who is going.

Those two answers give three shapes:

| The meet | Steps you fill in |
|---|---|
| Hosted by the club | All eight |
| External, club-managed | 1, 2, 3, 4, 6, 8 — no volunteering, no entry fees |
| External, club-managed, started from the host's package | 1, 4, 6, 8 — sessions and events come from the file |
| External, individual entry | Step 1 only; saved as you finish it |

You can change the answer while you are still in the wizard and the steps rearrange themselves.

## The steps

![The eight steps, and the two the club's own meets add.](figures/meet-wizard-steps.svg)

**1. Basic Information.** Name, hosting, registration mode, pool or open water, place and course,
the dates, the registration and change deadlines, the meet manager's name and email, and the age
rule. The age rule is worth a thought: age on December 31st is the usual default, but a meet that
seeds on age at the start date will put swimmers in different age groups.

For a meet somebody else hosts, start with the box at the top, **Start from the host's meet
package**: choose the package as you downloaded it (the zip, or the `.ev3`, with or without the
`.txt` a browser adds). The wizard fills in what the host's file says, marks the fields it filled,
and offers the file's value under any field that already said something else. The host's limits on
events per swimmer become rules on the Registration Rules step, and the Sessions and Events steps
are skipped: both are made from the file when the meet is saved. A PDF in the zip is attached as the
meet's document. Check the deadline: the file has the host's, as it was when the file was made, and
the club needs its own, earlier one.

In the edit wizard the same box is **Compare with the host's meet package**: it changes nothing by
itself, offers the file's value wherever the meet differs, and saves new or corrected events with
the meet. Anything else the file says differently, such as its limits and fees, is listed on Entry
Files after you save.

**2. Sessions.** The meet broken into its sittings — Saturday morning, Saturday afternoon. Each has
its own place and times, so a meet spread across two pools is expressed here.

**3. Events.** What is swum in each session: stroke, distance, gender, age group. Add them per
session, in the order they will be swum. For a meet somebody else hosts, don't type them in: start
from the host's meet package on step 1, or read it on the meet's **Entry Files** page. It brings
every event under the host's number and age-group letter (`1A`, `1B`), which is what the entry file
you send back has to name. See *Entry files: entering a meet, and hosting one*.

**4. Registration Rules.** What a swimmer may enter — a maximum number of individual events, relay
rules, which events a rule applies to, and whether a rule is exclusive. This is the step that stops
a nine-year-old entering eleven races.

**5. Volunteering.** *Club-hosted meets only.* The roles the meet needs filled and how many of each,
plus the technical meeting's time and place. Members sign up against these from the meet's public
page.

**6. Store Products.** What to sell alongside entries — a meet shirt, a group order with a deadline.
Offered during registration, and fulfilled through the store like any other order.

**7. Financials.** *Club-hosted meets only.* What entering costs: a base fee per swimmer, per
individual event, per relay, per combo entry, and a late-registration fee. This is what a swimmer is
charged when they enter.

**8. Review & Create.** Everything together, with Edit links back to any step.

## After a meet has registrations

Once swimmers have entered, the shape of the meet stops being editable. Reopening the wizard shows
**Session structure is locked** and **Event assignments are locked**: you can still move dates and
times, but you cannot add or remove sessions, change which events are in them, or alter the
registration rules.

This is deliberate. A swimmer entered the 50 free in session 2; deleting session 2 would leave their
entry pointing at nothing. If the meet really must be restructured, cancel the entries first and
tell the swimmers — the software will not do that quietly on your behalf.

**A meet read from the host's events file can be locked before anyone enters.** Such a file often
splits one swim into age groups in the same session — the 25 fly for girls 8 and under (`1A`) and
for girls 9–10 (`1C`). The Events step shows one line per swim in a session, so saving it would keep
one of those age groups and lose the others. Rather than do that, the wizard locks sessions, events
and rules, and says the events came from the host's file. Change them by reading the file again on
**Entry Files**; dates, times and the other steps can still be edited here.

## Running the meet

Everything after setup lives on the meet's own page, *Admin → Meet Management → Meets → All Meets*,
and each part has its own tab: registrations, volunteers, store orders, times, relays, the psych
sheet, the heat sheet, and the meet's finances.

A meet keeps its own books. Its expenses and revenues belong to the meet, and roll up into whichever
season its start date falls inside — which is why the dates in step 1 matter to the accounts as well
as the calendar.

See also *Managing a season's revenues and expenses*.
