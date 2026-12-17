# Recording who swam, and in which lane

Attendance is taken on the practice's own page, not in the admin panel — so a coach can do it
poolside from a phone. What you record is two things at once: that a swimmer was there, and which
lane they were in.

> **Who can do this:** coaches, club executives and administrators. A swimmer looking at the same
> page sees the roster but no way to change it. Somebody whose registration is not finished sees the
> practice but not who swims in it. A membership to be paid by cheque or e-transfer counts as
> finished once the club records the payment.

## Before you start

The practice needs its lanes chosen. Lanes are set per time slot rather than per pool, so a club
that books different lanes on different nights — or the whole pool on one and half of it on
another — can say so. If the panel shows no lane columns at all, nobody has picked lanes for that
slot yet; see *If there are no lanes* at the foot of this page.

## Opening attendance

![The practice page. Attendance sits above the roster.](figures/practice-page.svg)

1. Open the practice. From the **Coaching** dashboard, choose the practice from the calendar; from
   the admin panel, use the season's **Practices** tab.
2. Press **Attendance**.

The button appears **15 minutes before the practice starts** and stays available afterwards — for
good. Attendance is routinely tidied up after the fact, and a coach who forgot to mark somebody
should not have to ask an administrator to fix it.

If the button is missing, the page says why underneath: the practice was cancelled, it has not
opened yet, or you are not a coach for this season.

## Marking a swimmer into a lane

![The attendance panel. One column per lane, plus a column for swimmers with no lane.](figures/attendance-panel.svg)

1. Press **Attendance** to open the panel.
2. Type part of the swimmer's name in the search box — **first name or surname**, whichever you
   know. Matches appear as you type, each one with their photograph, their age and the lanes they
   usually swim in at this pool, which is what tells two swimmers of the same name apart. Anybody
   already in the pool has dropped off the list, so what you are looking at is who is left to add.
3. Choose the swimmer, then **tap the lane column** you want them in. They appear in that column
   straight away — there is no Save button, and nothing is lost if you close the panel.
4. Somebody who is not registered this season — a visitor, a swimmer trying the club — goes in with
   **Add as guest**. Type their name, press the button, and they join the roster as a guest. Guests
   count as present but are not members and appear nowhere else.
5. A swimmer you mark without choosing a lane lands in the **No lane** column. That is a perfectly
   good answer for a dryland session or a practice where lanes were not assigned.

### Moving and removing

- **To move a swimmer to another lane**, find them again in the search box and tap the new lane.
  The move replaces the old lane rather than adding a second one.
- **To remove somebody entirely**, use the remove control on their name in the lane column. That
  deletes the attendance record — it does not mark them absent, because absence is simply the
  lack of a record.

## If you cannot find a swimmer

The search only offers **swimmers with an active registration for this season**. That is deliberate
— attendance is attached to a season membership, which is what ties a practice to the person who
paid for it — but it means three ordinary situations look like the search is broken. They are not.

**Somebody who swam with the club before but has not registered this season.** They will not appear,
however many seasons they have behind them. You have two honest options, and which is right is a
club decision rather than a technical one:

- If they are going to register, register them and then mark attendance normally. Their attendance
  then counts towards the season properly.
- If they are not — a returning swimmer dropping in for one night — add them as a **guest**. It
  records that they were there without claiming they are a member.

**Somebody trying the club out.** A trial swimmer is exactly what **Add as guest** is for. Type
their name, press the button, put them in a lane. Nothing else about them needs to exist first.

**Everyone, suddenly, with a red error.** If the search shows a red *Search failed* box rather than
returning nothing, that is not a registration problem — it is the application failing, and the box
carries the reason. Report it with the *Report a problem* button on the page. It is worth doing
rather than working around: this has been caused before by a maintenance command leaving files the
web server could no longer write, and the fix is thirty seconds once somebody knows.

> **A guest is not a member.** Guests count as present and appear on the practice roster, and that
> is all. They are not on the season's registration list, they owe nothing, and they are not filed
> with the governing body.

**Guest nights can follow somebody onto their registration.** The season's **Overview** lists every
guest entry that resembles one of that season's members, with the date and the lane, and moves one
over in a click. Until it is moved the attendance counts towards nobody — not their package
allowance, not their swimmer page.

It matches on what a coach actually writes, which is usually a first name. So "Brielle" finds
Brielle Danvers, "Gwen" finds Gwendolyn Marsh, "Odette B" finds Odette Brennan, and a name spelled
without its accents still matches. Each suggestion says what it was matched on — *first name only*,
*shortened first name*, *spelled differently* — and what makes it plausible beyond the name, such as
having registered after that practice or having swum others as a member.

**Where a first name fits more than one member, all of them are offered and none is chosen for
you.** Two Davids in the season means two rows and two buttons; pick the right one, or press **None
of these**. That answer covers the whole entry, so the same night will not come back tomorrow under
the other David's name.

It does not matter whether they registered before or after the practice. A coach writing a member
down by their first name is the same mistake to fix as a trial swimmer who joined later.

## Before swimmers time each other

**Finish attendance before you hand the stopwatch round.** Swimmers can time each other during the
practice, but a time a swimmer saves does not mark anybody present — taking attendance is a coach's
job. A time a coach saves does: if the swimmer was not marked present, the stopwatch form offers a
lane and saving marks them present in it, and so does **Enter times**.

So the order that works is attendance first, then timing. A swimmer you missed can still be added
afterwards — attendance never closes — but their times will have sat against a practice that said
they were not there. See *Timing a swim with the stopwatch* and *Entering practice times by hand*.

## Photographing the workout

The board gets wiped by the next group, and then the only record of what was actually swum is
whoever remembers. The practice page has a **Photos** section for exactly this: take the picture on
the phone already in your hand, drop it in, and it stays with the practice.

- Anyone signed in can see the photos, but nobody else: they are served only after a sign-in
  check, so pasting a photo's address into a browser that is not signed in shows nothing. Coaches,
  club executives and administrators can add and remove them, and there is no time limit — a board
  photographed the next morning is worth as much.
- The frame is yours to choose rather than a fixed square, because a whiteboard is wide.
- Drag the thumbnails to reorder them if you take several.

## What this is used for

Attendance feeds the swimmer's own profile, so a member can see the practices they attended, and it
gives the club the headcount it needs when the question "how much did each swimmer actually use the
pool" comes up. The lane is what makes it more than a headcount: it tells you what a swimmer was
working on that night, which is the part nobody remembers three weeks later.

## If there are no lanes

The attendance panel draws one column per lane the practice has, and nothing but **No lane** when it
has none. Lanes are set on the time slot rather than the practice, so fixing it fixes every practice
in that slot at once:

1. Go to **Admin → Season Management → Current Season**, then **Edit Wizard**.
2. Go to the step that sets the weekly practice schedule.
3. On the day and time in question, choose the lanes the club has booked.
4. Save. The change is applied to every practice in the season that matches that day, place and
   time — the ones already in the past included.

The list of lanes to choose from comes from the place itself, so a pool with no lane count recorded
offers nothing to choose. Set that under **Admin → Club → Places**.
