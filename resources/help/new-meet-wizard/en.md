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

**How swimmers register**, which is only asked for an external meet. *Club-managed* means swimmers
get in here and the club sends the host one entry file for all of them. There are two ways in:
members with a paid membership register and pay by card on the meet's page, or a club administrator
enters them and either emails a link to pay or records that they paid. On the meet's Entry Files
page you then tick who goes in the file, paid swimmers first, and download it (*Entry files:
entering a meet, and hosting one* has the details). *Individual* means each swimmer enters and pays
on the host's own site; nothing is collected here, and this record exists so the meet appears on
the club calendar and so members can say they are going and arrange rides.

Those two answers give three shapes:

| The meet | Steps you fill in |
|---|---|
| Hosted by the club | All eight |
| External, club-managed | 1, 2, 3, 4, 8 — no volunteering, no store products, no entry fees |
| External, club-managed, started from the host's package | 1, 4, 8 — sessions and events come from the file |
| External, individual entry | Step 1 only; saved as you finish it |

You can change the answer while you are still in the wizard and the steps rearrange themselves.

## The steps

![The eight steps, and the two the club's own meets add.](figures/meet-wizard-steps.svg)

**1. Basic Information.** Name, hosting, registration mode, pool or open water, place and course,
the dates, the registration and change deadlines, the meet manager's name and email, and the age
rule. The age rule is worth a thought: age on December 31st is the usual default, but a meet that
seeds on age at the start date will put swimmers in different age groups.

For a meet somebody else hosts, start with the box at the top, **Start from the host's files**:
drop the host's files on it as you downloaded them, several at once (the events file, `.ev3` with
or without the `.txt` a browser adds; the meet package, PDF or Word; or the zip they came in). The
wizard fills in what the first events file says, marks the fields it filled,
and offers the file's value under any field that already said something else. The host's limits on
events per swimmer become rules on the Registration Rules step, and the Sessions and Events steps
are skipped: both are made from the file when the meet is saved, and from each further events file
(another day's, say). Every document is kept with the meet; the newest is the meet's document. The
files taken are listed under the box, each with a button to take it back. Choosing the same file
twice is refused. Check the deadline: the file has the host's, as it was when the file was made, and
the club needs its own, earlier one.

In the edit wizard the same box is **The host's files**, with the meet's files listed under it, as
on Entry Files: a file the meet was given before is refused, and a new version of one is kept beside
it until you choose **Replace it** or **Keep both**. An events file changes nothing by itself: it offers the file's value wherever the meet differs, and saves new or corrected events with
the meet. Anything else the file says differently, such as its limits and fees, is listed on Entry
Files after you save.

<!-- requires: ai:extraction -->
### Reading the meet document

With a model connected for reading documents (see [AI assistance](/help/ai-assistance)), the
wizard also **reads the meet's document**, the PDF or Word file in the package or the one you
upload on step 1. The page says when it starts; it can take a minute, and you can go on filling in
the form meanwhile. The document is where most of a meet is written down, and some small meets
have nothing else.

- **On step 1** it fills the blank fields: name, dates, course, age-up date, deadlines, the meet
  manager, the pool when the club has a place of that name, and the per-swimmer fee. Under each
  field it filled are the document's words it came from. Where a field already said something
  else, the document's value is offered under it, as the file's are.
- **The events file wins.** Where both say something, the file's value stays, and the page notes
  where the document disagrees.
- **Later steps** show a box, **From the meet document**, with what the document proposes, each
  line with its words: the sessions on step 2, the events on step 3, the entry limits on step 4,
  the fees on step 7. **Add to this step** puts them among the step's rows, keeping what you typed,
  for you to check and save with Next; **Dismiss** puts the box away. Nothing skips a step.
- **What is matched in code:** events by stroke, distance and gender against the club's swim
  events; an event the club has none like is named for you to add. A limit naming an event not in
  the meet is not proposed. A limit per day becomes one per session when each day has one session.
  Age groups are shown but not kept: this wizard holds one event per stroke, distance and gender
  in a session.
- **A value is left out** when its words are not in the document, or it could not be right: an
  end before the start, a deadline after the meet, a date that does not exist.
- **A scanned document** (a PDF with no text) is read as pictures of its first pages, which needs
  a model that reads images; the words are then from the model's transcription. Only PDF and
  `.docx` are read, not `.doc` or `.xls`.

- **A meet that already exists** is read the same way in its editor: on step 1, **Read the meet
  document with AI** reads the document the meet has, or the one you just uploaded, and offers its
  values under each field and its proposals on the later steps. A package read on Entry Files
  keeps its document with the meet for this.

**What is sent to the model:** the text of the document (or the pictures of a scan's pages). Meet
documents are public; nothing about your members is sent.
<!-- /requires -->

**2. Sessions.** The meet broken into its sittings — Saturday morning, Saturday afternoon. Each has
its own place and times, so a meet spread across two pools is expressed here. A session in a pool needs
its course; a new one starts on the meet's.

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

**6. Store Products.** *Club-hosted meets only.* What to sell alongside entries — a meet shirt, a group order with a deadline.
Offered during registration, and fulfilled through the store like any other order.

**7. Financials.** *Club-hosted meets only.* What entering costs: a base fee per swimmer, per
individual event, per relay, per combo entry, and a late-registration fee. This is what a swimmer is
charged when they enter, and a fee's label is the name they see it under on their bill.
The fee per relay is the exception: an administrator enters the relays, and no swimmer is charged for one.

**8. Review & Create.** Everything together, with Edit links back to any step.

**The meet is saved whole or not at all.** If something cannot be saved (a label too long, a session
with no course), nothing is: you are taken back to the step it is in, told what is wrong, and what you
typed is still there. The editor works the same way, so a save that fails leaves the meet as it was.

<!-- requires: ai:drafting -->
## Writing the announcement

If your club has connected a model for writing (see [AI assistance](/help/ai-assistance)), the
meet's own editor (**Edit** on the meet's page, not the wizard) has a **Draft with AI** box above the
description. On a saved meet, leave the notes empty and **Write the draft** writes the announcement
from the meet itself — its dates, place, course, sessions, fees and deadlines — in every language;
add notes for anything else it should say. Only those fields of the meet are sent: never its
manager, its entries or the club's own costs. Check every date and amount against the meet before
you save: the announcement is filled, not saved, and it is yours once you press Save.
<!-- /requires -->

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

Everything after setup lives in the meet manager: *Admin → Meet Management → Meets → All Meets*, then
**Manage**. Each part has its own tab: registrations, volunteers, store orders, times, relays, the psych
sheet, the heat sheet, and the meet's finances. For a meet another club hosts, the manager
has only your entries, your relays and the entry file.

A meet keeps its own books. Its expenses and revenues belong to the meet, and roll up into whichever
season its start date falls inside — which is why the dates in step 1 matter to the accounts as well
as the calendar.

See also *Managing a season's revenues and expenses*.
