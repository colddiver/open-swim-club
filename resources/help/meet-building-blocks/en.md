# The building blocks of a meet

When the meet wizard asks you to add events, it offers a list. This is where that list comes from.

These are reference lists, installed with the site and shared by every meet. Most clubs never touch
them. You come here when a meet needs an event that is not on offer.

> **Who can do this:** club executives and administrators.

## How an event is built up

![Stroke, then distance, then gender — three lists that multiply.](figures/event-layers.svg)

*Admin → Meet Management → Swim Events.*

**Strokes** — freestyle, backstroke, breaststroke, butterfly, individual medley, medley. Six of
them, and a club is very unlikely to need a seventh.

**Event definitions** combine a stroke with a distance: *100 freestyle*, *200 individual medley*.
Each also records whether it is a relay and, if so, how many swimmers, and the longest course it may
be swum in — which is what stops a 25-metre event being offered at a 50-metre meet.

**Events** are a definition plus a gender: *100 freestyle, women*. This is the level a meet actually
lists, which is why there are far more events than definitions — one definition usually produces
three events, for women, men and mixed.

**Event types** are just *pool* and *open water*, and they decide which meets an event can appear
in.

So adding a genuinely new event means working down: make sure the stroke exists, add the definition
if the distance is new, then add the events for each gender. Adding only the definition leaves you
with something no meet can list.

## Age groups

*Admin → Meet Management → Swim Events → Age Groups.*

Five-year bands — 18–24, 25–29, 30–34, and up. These decide how a heat sheet seeded *by age group*
divides an event, and how results are grouped afterwards.

A meet chooses how a swimmer's age is worked out — age on December 31st, or age at the meet's start
date — in step 1 of the wizard. The bands are the same either way; which band somebody falls into is
not.

Changing a band's boundaries affects every meet that has not yet been seeded, so this is a
September job rather than a race-week one.

These bands are not the age groups in a host's meet events file. There, each age group is an event
of its own, with its ages and a letter after the event number (`1A` girls 8 and under, `1C` girls
9–10), and it comes in with the file; nothing here needs to be set up for it.

## Volunteer roles

*Admin → Meet Management → Volunteer Roles.*

The jobs a meet needs filling: timekeeper, marshal, recorder, announcer. Defined once here, then
each meet says how many of each it needs in step 5 of the wizard.

Members sign up against these from the meet's public page, and the meet's Volunteers screen shows
what is filled and what is short.

## The pool a meet is held at

Every meet should name the place it happens at. Imported meets usually do not: an import carries
results, not venues, so a club can end up with most of its history holding entries, times and
swimmers but no pool.

*Admin → Meets* says so at the top when any meet is missing one, and **Set pools in bulk** is the
screen that fixes it without opening each meet.

Meets repeat, and that is what makes the screen worth having: the same invitational at the same pool
every year is one answer that belongs to ten records. Search for part of a name, tick the ones that
match, choose the pool once. By default only meets with no pool are listed; switch to all meets to
correct one that is already set.

The pool list is the same one the wizards use, so a pool nobody has recorded yet can be created from
that screen without losing your search or your ticks.

## What not to delete

These lists are referenced by every meet that ever used them, including meets from years ago. A
stroke or an age group that is deleted takes the meaning out of results that depend on it.

If something is genuinely obsolete, leave it and stop using it. The cost of an unused row is that it
appears in a dropdown; the cost of a deleted one is a result nobody can interpret.

See also *Setting up a meet* and *Running a meet*.
