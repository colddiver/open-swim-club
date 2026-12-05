# Handling the feedback people send

*Admin → Site → Feedback.*

Members report problems and suggest improvements from anywhere on the site, and the application
files its own crashes without being asked. All of it arrives in one queue.

> **Who can do this:** club executives and administrators.

## What lands here

Reports come from two directions.

**Somebody wrote one** — something is broken, some wording is wrong, something is missing, something
could be better. The form asks what happened and what they expected instead, which is why these
arrive usable rather than as "it doesn't work".

**The application filed one** — a crash, or a dead link somebody followed. These are marked
*recorded automatically* and nobody has said what they were trying to do, so they carry the
exception, the page, the version of the site and the stack trace instead.

**A *Long list*** is the application noticing a page that works but should not look like that: a
dropdown with more than fifty options. It names the page and the field, and the fix is a search
in place of the list. If the list is right as it is, decline it — that silences it for good.
Resolving it says it was fixed; if it grows long again it comes back as a regression.

Identical failures are grouped rather than repeated, with a count and a first- and last-seen time.

![Two sources, three ways out.](figures/feedback-flow.svg)

## Working the queue

Each report has a **status** and a **priority**, and the queue defaults to what still needs triage.

When something is not going to be done, say why. The reasons are the honest ones: *cannot be done*,
*not something this app should do*, *the app already does this*, *working as designed*, *not enough
information to act on*, *overtaken by other work*. A reason is required when declining, marking a
duplicate, or saying something could merely be better — because a report closed with no explanation
teaches the reporter not to send the next one.

**Answer this report** writes back to the person who sent it. There is also an internal note, which
they never see; the screen labels which is which.

## The shared board

A report can be listed on a board other members can see, with a title you choose — the reporter's
own words are used if you leave it alone, and their original is always kept.

This is worth using. A club where people can see that their report was received, and what became of
it, gets more reports and better ones. A club where feedback vanishes stops sending any.

Reports are withheld from the board by default, so nothing becomes public by accident.

## Handing a report to a developer

**Copy as agent prompt** turns a report into a brief that can be pasted straight into an AI coding
assistant: what happened, what led to it, the page, the route, the version, what the reporter's
browser recorded (its console as text, and the slow, failed or waiting requests as a table, slowest
first), the exception and the likely files.

That is the fastest route from a member noticing something to somebody being able to act on it, and
it is worth reaching for before writing a description of the problem by hand — the brief already
contains the things that get asked for next.

## Closing out a release

When a version goes out, everything fixed in it becomes **released** at the same moment. That is the
one status change that belongs to a batch rather than to a single report, so the board does it in
one press.

1. Press **Awaiting release**, which lists everything fixed and waiting on a deploy.
2. Tick the ones that went out — or the box in the header to take all of them.
3. Add a line if you want, usually the version number. It reaches everybody in the batch.
4. Press **Mark the ticked reports released**.

Each report is recorded and answered separately, exactly as though it had been released on its own,
so its history reads the same either way. Anything already released is left alone and said so,
rather than written over.

The other statuses stay on the report's own screen, and that is deliberate: a decline, a duplicate
or a could-not-reproduce is a judgement about one report, and two of them the tool will not save
without a sentence explaining it, because the person who reported it reads that sentence.

## Wording reports

A report about wording gets its own treatment, because the fix is usually not in the page. The
report shows where the wording lives, matched against the translation catalogues, so a phrase can be
corrected in the right place and in both languages rather than patched wherever it was spotted.

See also *Reporting a problem* and *Backups, and the tools for when something is wrong*.
