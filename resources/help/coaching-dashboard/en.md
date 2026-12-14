# Finding your way around the coaching dashboard

The dashboard at **/coaching** is a coach's home in this application: the practices you are on, the
practices that still need somebody, and the swimmers you coach. It is reached from **Coaching** in
the user menu, top right.

> **Who can do this:** coaches for the current season, and administrators.

![The dashboard: two counts, then three tabs.](figures/dashboard-tabs.svg)

Two counts sit at the top — how many practices you are assigned to, and how many swimmers are
registered this season — and everything else is behind three tabs.

## My Practices

What you are on, split into upcoming and past.

Each row carries the date, the time, the practice groups, and who else is coaching it. From here you
can open the practice itself — which is where attendance and the stopwatch are — add or edit the
**workout** for it, and take yourself off a practice you can no longer cover.

Past practices show whether attendance was recorded, which is the quickest way to spot the night
somebody forgot.

## Practice Calendar

Every practice in the season, yours or not, colour-coded.

![The colour key. Red is a practice nobody has taken.](figures/practice-calendar.svg)

- **Green** — has a coach.
- **Red** — nobody assigned. **Press it to take it.**
- **Blue** — you are on it.
- **Grey** — cancelled.

**A coach can assign themselves.** This is the part of the dashboard worth knowing about: covering
for a colleague does not need an administrator. Press a red practice and it becomes yours, and the
same control removes you again.

The colour is the whole interface here. A screen with red on it is a screen with work nobody has
taken, and the club's executive sees the same gap on the season's Overview tab.

## Swimmers

The season's roster, searchable. Opening a swimmer gives you their profile — their attendance, their
recorded times, and their personal bests.

It is also where a swimmer is **linked to an external swim service**, so their official results are
pulled in alongside the times recorded here. Search for them in the service, link the identity once,
and fetch their times whenever you want them refreshed.

Below the personal bests, **Practice times** lists every time the swimmer swam at a practice — by
the stopwatch or entered by hand — beside their personal best for the same event and course, the
club record and the governing body's records for their age group. Practice times are not official
and never become a personal best or a record; see *Entering practice times by hand*.

## Workouts

A workout is attached to a practice, and written from either **My Practices** or the calendar. It
has a type, a total distance calculated for you from what you build, and the set itself.

Writing it in advance is worth doing: it is visible to the swimmers on the practice page, so the
session is not a surprise, and it stays attached to the practice as a record of what was actually
swum that night. The **Description** under the builder is shown to the swimmers with it, in each of
the club's languages: a line on what the session works on is enough.

A set is repeated by the number in its header; each line in it can also be repeated on its own, in
its **Reps** column. So "2× (150, 4×25 sprints, 50)" is one set of 2 with three lines, the 25 on 4
repetitions: the total counts the 25 eight times, and its send-off is for each 25.

<!-- requires: ai:drafting -->
### Building it from shorthand or from the board

If your club has connected a model for writing, the workout page has a **Build with AI** box. Write
the session as you would on the board, one set per line:

```
400 free
8x50 kick @1:00
3 rounds:
  4x50 @:50
  100 easy
200 easy
```

**Build the workout** fills the builder's rows, sorted into warm-up, main set and cool-down, and
writes the description in every language. Before anything is filled, the application counts your
shorthand itself, without the model: every distance, and every send-off after an `@`. The workout
built has to add up to exactly the same, or it is refused and nothing changes. A line the count
cannot read (a set written without its distance, `4x easy`) is refused too, rather than guessed at:
write it as repetitions × distance and try again.

If the model also reads pictures (the connection's **Test**, in *Admin → Site → AI assistance*, says
so), the photographs of the board attached to this practice appear under the box. Pick one and build:
what was read on the board is put in the shorthand box, and the workout is held to that. It is
written in the notation above rather than word for word, so a breakdown such as *25 free / 25 back*
lands in brackets and is not counted twice, and a range such as *3-4x* becomes its lower number.
The photograph is shown large beside the box (**Open full size** for every detail): compare the two line by line, and if a number was misread, correct it in the box and build again
from the shorthand. If the workout does not add up even after the model has been asked once more,
nothing is filled, but what was read is still put in the box, ready to correct. Reading a board
can take up to a minute; the button turns while it does.

You can also start from the practice's own page: when the board was photographed and the
practice has no workout yet, it shows **Build the workout from the board photo**, which opens this
page with that photograph already chosen. Saving then brings you back to the practice. Once a workout built from a photograph is saved, you are offered to delete the photograph: it has served its purpose, and the club need not keep it.

Nothing is saved until you press **Save Workout**, so read the rows and the description first. Only
the shorthand or the photograph is sent, never the practice's group or its swimmers.
<!-- /requires -->

## What you cannot do here

The dashboard is a coach's view, not an administrator's. Adding a coach to the season, setting what
a coach is paid, and the season's books all live in the admin panel — see *Assigning coaches to
practices*. If you need something there and cannot reach it, you want an executive rather than a
permission.
