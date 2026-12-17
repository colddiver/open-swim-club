# Sending a newsletter, and other group email

Club email is sent from **Admin → Email → Send Email**. A newsletter is a particular kind of it, and
the thing worth understanding about it is that **you do not write most of it**. The month's news,
the cancelled practices, the upcoming events — the site already has all of that, because it is where
the club records it. The newsletter assembles it.

> **Who can do this:** club executives and administrators.

![The screen: what goes in the message, who receives it, and a test send.](figures/campaign-form.svg)

## Why this is not a mailing list

It is worth saying plainly, because it changes how you work.

Most clubs keep their information in several places at once: a spreadsheet of members, a mailing
list, a calendar somewhere else, and a newsletter written from scratch each month by somebody
reading all three. Everything is entered twice and the copies disagree by February.

Here, **the site is the record**. A practice is cancelled once, on the practice; a news item is
written once, as a news article; an event exists once, as an event. The newsletter is a *view* of
what is already there, and the recipient list is a *query* against who is actually registered — not
a list somebody maintains. Nothing is retyped, so nothing can drift.

That means the newsletter is only as good as the records behind it. Cancelling a practice properly
in the season manager is what puts it in the letter; telling people in a WhatsApp group is not.

## Sending one

1. **Template.** Choose a newsletter template. The **Newsletter Period** box appears as soon as you
   do — it belongs to newsletter templates and to nothing else.
2. **Newsletter period.** Pick a start and end date. This is the only thing that decides what gets
   pulled in.
3. **Recipients.** Tick one or more groups — *Season Members*, *Coaches*, *Meet Swimmers*, *Meet
   Volunteers*, *Club Executives*, *Committee Members* — and narrow them with the filters that
   appear. The screen starts with *Season Members* and *Coaches* of the current season ticked,
   which is the club's usual audience. Someone in two groups gets the email once. **Preview
   Recipient Count** tells you how many people that actually is before you send anything.
4. **Send a test** to yourself first. Always. It renders exactly as it will be sent, with the
   subject prefixed `[TEST]`.
5. Send.

Everyone is **BCC'd**, so recipients cannot see each other's addresses.

## What the period pulls in

Set the dates and three things assemble themselves from the club's own records:

| In the letter | Comes from |
|---|---|
| **News** | News articles published inside the period |
| **Events** | Club events dated inside the period |
| **Practice changes** | Practices inside the period that were **cancelled** or moved off their regular time |

Practice changes are the ones people actually open the letter for. A cancelled practice is listed
with its date; a practice at an unusual hour is listed with the real start and end time, so nobody
turns up at the wrong one.

**An empty section says so rather than disappearing.** *"All practices are scheduled at their
regular hours during this period"* is information — it tells a member there is nothing to catch, and
that is worth more than a gap they have to interpret.

## Writing the part that is yours

The **message body** is what you write: the note at the top, the thing that needs saying this month.
It is dropped into the template around the assembled sections.

**Subject override** is optional — leave it blank and the template's own subject is used.

Where the club runs more than one language, both are on the form: a body and a subject per language,
and members receive the one matching their own preference. A member who has never chosen gets the
club's default. This is why it is worth encouraging people to set a language on their profile.

<!-- requires: ai:drafting -->
### Drafting it with AI

If your club has connected a model for writing (see [AI assistance](/help/ai-assistance)), the form
has a **Draft with AI** box above the subject. Write a few notes — *registration for the spring
session opens March 1, fees unchanged, link to the store* — and **Write the draft** fills the subject
and the message body in every language at once. Leave the notes empty to have the wording of what is
already there improved: the usual case for a message started from an event's **Email about this
event**, whose facts are right but whose sentences are plain.

A draft may use only the tokens on the template's list, such as `{{site.name}}`. One that
invents another is refused and nothing is filled, since a token nobody knows would reach members as
it is written. Only your notes, the current subject and body, and the names of the tokens are sent:
never the recipients or anybody's name. Each filled field is marked until you edit it; read it all,
then send a test.
<!-- /requires -->

## Other group email

The same screen sends anything to a group, not just newsletters. Choose a non-newsletter template
and the period box simply does not appear.

The recipient groups are the useful part:

- **Season Members** — everyone who finished registering for the chosen season and did not cancel,
  including those whose cheque has not arrived yet. Somebody who left the registration half way is not
  in it. A coach who does not also
  swim is not a member, which is why *Coaches* is ticked beside it to begin with.
- **Coaches** — the season's coaching staff, as set up in the season wizard.
- **Meet Swimmers** and **Meet Volunteers** — for one meet, optionally filtered by whether their
  registration is confirmed, pending or cancelled. This is how you reach exactly the people going to
  Saturday's meet. Find the meet by typing part of its name or its date; each one is listed with its
  date, so this year's meet is easy to tell from last year's of the same name.
- **Club Executives** — whoever is recorded as running the club this season.
- **Committee Members** — whoever sits on one of the club's committees. A different list: the
  executive is elected for a season, a committee is a standing group with its own membership.

## People who asked not to get them

Every newsletter and group email ends with a link to stop receiving them, and members find the same
choice on their profile (*Newsletters*). Somebody who stops is left out of every group from then on,
and **Preview Recipient Count** says how many were. It is by address, so it works for a meet's guests,
who have no account. They can start again on the same page; nobody at the club can do it for them.

It covers only what you send from this screen. What the site sends about a person, such as a receipt,
a registration or a sign-in link, always goes out.

## Before you send

- **Look at the dates in the confirmation.** When you press Send Email, each date the email names is
  shown with what the club calendar has that day. An email about an event that is not in the
  calendar is the moment to create it; see [Announcing a club event by email](/help/announcing-club-events).
  If your club has connected AI, the confirmation also lists what the email announces, and an
  event missing from the calendar needs one decision (create it, or dismiss it) before the email
  goes.
- **Preview the recipient count.** A count that surprises you means the filters are not what you
  think, and it is much easier to find out now.
- **Send yourself a test.** A test to a registered user goes in their language.
- **Greet everyone, not one person.** A group email goes out once, to every recipient at once, so a
  recipient token such as `{{user.first_name}}` cannot be filled in for each of them: it would reach
  every member as written. The test and Send both refuse an email that has one, and say which; write
  *Hello everyone* instead.
- **Check the period covers what you meant.** The most common newsletter mistake is a range that
  stops before the cancellations you were writing about.

Everything sent is recorded in **Admin → Email → Email Log**, which is where to look when somebody
says they did not receive it.
