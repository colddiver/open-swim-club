# Importing times from a swim service

A masters swimmer's results are scattered across the meets they have swum, most of them nothing to
do with this club. A swim service publishes those results, and this site can pull a swimmer's own
times in from one.

*Admin → Meet Management → Swim Time Services.*

> **Who can do this:** club executives and administrators — but the fetching is done by members
> themselves.

## Who does what

![The member links and fetches; an administrator reviews before anything is written.](figures/import-flow.svg)

**The member** links their account to their name on the service, then presses **Fetch Times**. They
can do this themselves, from their own profile, without asking anybody.

**An administrator** reviews what came back before any of it is written. That review is the point of
the whole arrangement: a service's meet names and dates rarely match this club's exactly, and a
swimmer importing directly would quietly create duplicate meets.

Nothing a member fetches reaches the club's records until somebody approves it.

## Linking a swimmer

The member searches the service for their own name and picks themselves. Masters swimmers change
clubs and spell their names differently over the years, so more than one match is normal, and the
member is the only person who reliably knows which is theirs.

The **Linked Swimmers** list here shows who has linked to what. Removing a link can also remove the
times it brought in, which is the right thing when somebody linked to the wrong person.

## Reviewing an import

An import session arrives as **Pending Review** and holds a set of meets, each with the times found
in it. For each meet you either:

- **Accept the match.** Where the site could match the incoming meet to one the club already holds,
  it says so, and you are confirming it is right.
- **Create a new meet.** For a meet the club does not have — usually one held elsewhere that a
  member swam in.

Then approve the session, and the times are written.

Matching is done on the meet's identifier where the service provides one, and otherwise on name and
date within a day either way. That is deliberately loose enough to catch *Provincial Championships*
against *Provincial Champs*, and deliberately not trusted — which is why it is offered for
confirmation rather than applied.

A session can be rejected outright, and nothing is written.

## Why review at all

The alternative was letting members write straight into the club's meet records, and the failure it
produces is not a wrong time but a duplicate meet — the same competition existing twice under
slightly different names, with results split between them and club records computed from half the
evidence.

The review step costs a few minutes a season and is the only thing standing between the club's
results and that.

## Turning it off

Whether members may link and fetch at all is a single setting — *Admin → Site → Site Settings*,
under **Swim Times**. A club with no service worth importing from should leave it off, and the
screens disappear.

See also *Running a meet*.
