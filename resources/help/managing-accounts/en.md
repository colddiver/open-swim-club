# Accounts and who can do what

*Admin → User Management → Users.*

> **Who can do this:** club executives. Deleting or merging an account needs a superuser.

## What an account is

A username, an email address, and whether the account is **active** — which is the only thing that
decides whether somebody can sign in. Deactivating is how a departed member is retired: they keep
their history, their registrations and their times, and simply cannot log in. If they are signed in
at that moment, they are signed out on the next page they open, and no link we email lets them back
in. Only switching **Can sign in** on again does.

What somebody may do follows the club's records at once, too. Take a person off the committee or the
coaching staff, or take away *Superuser*, and it counts from the next page they open. Setting a new
password for somebody signs them out everywhere.

Deleting is different, and rarely right. A member is attached to registrations, payments, attendance
and results; the record of a season they swam should not disappear because they left the club.
Deactivate instead.

## When somebody registers and then cannot sign in

Somebody who registers is not active yet. We email them a link; clicking it confirms the address is
theirs and switches the account on. Until then they cannot sign in, and if that email goes to spam
or is never delivered, nothing tells anybody — the account simply sits there.

So the **admin dashboard warns you**. Anyone who registered more than a day ago and still has not
confirmed is listed by name and address, longest wait first, with two buttons: *Open* to see the
record, and *Send the email again* to issue a fresh link. The link is good for a week, which is long
enough to survive a holiday. (It was one hour until September 2026, which is how several members
came to be stranded: they read their mail the next morning and the link was already dead.)

Beside it is a second card, for people who confirmed their address and then stopped on the form
that asks for their name and details, with *Send a reminder* to send them the way back.

Many entries on both cards will be nobody. Self-registration attracts bots, some of them confirm
the address too, and the address a bot types often belongs to a stranger who never signed up — so
the buttons are for people you recognise. *Sign-ups, bots and the reminder buttons* says how to tell
them apart and what to do with the rest.

If you know who somebody is and just want them in, you can also switch **Can sign in** on yourself,
from their record or from the switch on the users list. That lets them in without confirming the
address — fine for a member you know, worth a thought for one you do not, because nothing has proved
the address reaches them.

## Who can see a member's photo

A member's photograph is shown only to people who are signed in — on their profile, and to coaches
on the attendance roster, where it is there to help match a name to a face. It is not on the public
site and cannot be reached by its address without signing in, which matters because many of these
faces are children's. The one exception is a **coach**: a coach's photo appears on the public
*Coaches* page, because that page introduces the club's coaches to everyone by name in any case.

## Access is mostly not something you grant

This is the part worth understanding, because the obvious mental model is wrong.

![What opens the admin panel is what you are this season, not a setting.](figures/who-can-do-what.svg)

The one thing set on the account is the **superuser** flag, for the one or two people who look
after the site itself and may do destructive things. A superuser sets it.

Everything else is worked out from what the person *is in the club right now*:

- Somebody coaching this season **is** a coach, and the coaching screens open to them.
- Somebody recorded on this season's executive **is** an executive, and the admin panel opens to
  them.

So the way to give the new treasurer access is to record them as an executive for the season — not
to find a permissions screen. (An executive who does that is asking: a superuser
approves it, because it opens everything.) And it means access follows the club's actual arrangements
without anybody remembering to revoke anything.

"This season" is the one running, and the next one from the day it opens for registration. A coach's
access ends with the season. Between two seasons the last executives keep theirs. Without that, an
executive would lose the admin panel the morning after a season ended — which is exactly when they
need it to build the next one. The moment the new season's executives are recorded, the previous ones
fall out.

**There is a page that sets all of this out:** *Admin → User Management → Roles and Permissions*. It
lists every role, what each one allows, where it comes from, and — for the three that are not set on
the account — which screen grants and removes it. (There used to be an *admin* role, and *groups*
beside it. Both were retired: the admin role gave what a seat on the committee gives, but never
ended, and the groups decided nothing.) It also shows who holds each role today, which is
the quickest way to answer "who can do this?" about anybody.

Each person's own page carries the same answer for them alone, under **Permissions**, saying which
roles they hold and what gave them each. Members see a read-only version of it on their profile, so
"why can I not see that?" has an answer without them asking.

## Finding duplicate accounts

*Admin → User Management → Users → Find duplicates.*

Masters clubs accumulate these: somebody registers again with a different email, or an account is
created for them at a meet. The result is one person with two histories. With several hundred
members on a paginated list, nobody is going to spot them by looking.

The screen suggests pairs and says why each one is suggested.

**A shared email address, on its own, means nothing here.** Every pair of accounts in this club that
shares one is a couple using a single mailbox — same house, same phone, two different people. So the
name is what the match is built on, and everything else only corroborates it: two records are the
same person when they are called the same thing *and* a birthday, an address or a phone number
agrees. A **differing** date of birth is taken as proof they are two people whatever else matches,
which is what keeps those couples — and a father and son with the same name — off the list.

Names are compared as sets of parts rather than letter by letter, so *Margot Fontaine* and *Margot
Elise Fontaine* are recognised as one person. Letter-by-letter they are six edits apart.

**If a suggestion is wrong, say so.** *Not duplicates* records the decision, and that pair is never
suggested again. Those decisions are listed on the second tab, where one can be put back if it was a
mistake. Without that the same couples would be offered every week for ever.

You can still pick any two accounts yourself from *Merge Duplicates*.

The merge shows both accounts' field values side by side with the differences highlighted and the
more recent value pre-selected, so you choose what the surviving record should say. Everything
attached to the newer account — registrations, payments, times — is re-pointed at the older one.

**The older account survives and the newer one is permanently deleted.** The confirmation says so.
Take a backup first if the pair is at all unclear; this is the one action on this screen that cannot
be undone, which is why it needs a superuser.

## After an account is deleted

Deleting an account removes the account and very little else. Its registrations, payments, roles,
meet entries and the *created by* line on everything it touched stay in the database, still naming
somebody who no longer exists, and show up blank wherever they are listed.

**Records of deleted accounts** (superusers, in *User Management* and on the dashboard when there is
something to do) finds them all and offers, kind by kind, what is safe:

- **Clear the reference** — the record stays and simply names nobody: every *created by* and
  *changed by*, meet swimmers and volunteers (who keep their own names), feedback reports.
- **Delete** — things that only meant something for the person: linked logins, swim-service links,
  club-event sign-ups, duplicate-finder rulings.
- **Delete the unfinished ones** — season registrations never paid or completed. Any other
  registration is kept.
- **Kept** — payments, orders, paid registrations, roles held, awards, club assets, governing-body
  registrations and the change history are listed and never touched. They are the club's records;
  if one needs changing, change it from its own screen.

Everything is ticked to begin with; untick a line to leave it. Each line counts the records and the
deleted accounts they name, and nothing changes until you press the button.

## Seeing the site as somebody else

*Admin → User Management → Impersonation.* **Superusers only.**

When a member reports that something does not work for them and it works perfectly for you, the
difference is usually their own data rather than their role — so guessing is slow. Search for them
by name or email and sign in as them: the site then behaves exactly as it does for them, in their
language, with their registrations and their permissions.

A red band across the top says whose account you are in. **Stop** hands your own session back, and
logging out works too. Every time this is used, both names are written to the log — signing in as
another member is a serious thing to be able to do, and it is never deniable.

See also *Backups, and the tools for when something is wrong*.
