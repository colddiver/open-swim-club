# Sign-ups, bots and the reminder buttons

*Admin → User Management → Users, the Season Manager, and the admin dashboard.*

> **Who this is for:** club executives and administrators — whoever looks after the two cards about
> people who started signing up and did not finish. Deleting an account needs a superuser.

## Most of the strangers are not people

Anybody can open the registration page, and in 2026 most of what opens it is software. Bots fill in
every form they find: to try stolen passwords, to slip a message into the email the site sends
back, to build an account that looks old and trustworthy later on, or simply because signing up to
everything is what they were written to do. A small club's site gets a few a week. No setting turns
that off without turning away real members too.

The site turns most of them away without telling them: a hidden field that only software fills in,
a form posted faster than anybody could type it, too many attempts from one connection, and a short
calculation that the visitor's browser does by itself while the form is filled in. A person sees
nothing of it, but JavaScript has to be on to create an account. The ones
that get through are driven by something that behaves like a real browser, and they end up on the
two cards — *registered and cannot sign in*, and *started signing up and never finished*.

**Confirming the address does not prove a person.** Some bots control the mailbox they type and
confirm it, so the second card can fill with them just as the first one does.

Since December 2026 two more things are closed:

- **The username cannot carry a message.** Bots used to register with an advert as the username
  and a stranger's address as the email, so that the confirmation email delivered the advert from
  the club's server. A username is now 3 to 30 letters and digits (dots, hyphens and underscores
  allowed, no spaces), and no email to an unconfirmed address repeats it anyway.
- **The link in the confirmation email no longer confirms by itself.** It opens a page with a
  *Confirm my address* button. School and company mail filters open every link in a message as it
  arrives, which used to confirm any work address a bot had typed in. A filter opens the page; it
  does not press the button. A real person makes one extra click.

## What a bot looks like

No one sign settles it. Several together, from somebody nobody at the club has heard of, does.

| Sign | Example (made up) | Why it gives them away |
| --- | --- | --- |
| Dots scattered through a Gmail address | `e.xa.mp.le.us.er@gmail.com` | Gmail ignores the dots, so this is the same mailbox as `exampleuser`. It is how one address is made to look like many. |
| The same address with different `+` tags | `name+q4@…`, `name+zz@…` | Each tag is a new sign-up to us and the same inbox to them. |
| A username that is a first name glued to nonsense | `DavidQuorvel`, `AnnaTox` | Generated, not chosen. People pick their own name or a nickname. |
| An unfamiliar or throwaway domain | `…@mailbox-temp.online` | Addresses that exist for a day. |
| A steady trickle at any hour | one every two or three days, 3 a.m. | A family registers in a burst before the season, not all year round. |

Real people use dotted addresses and register at night as well. What decides it is whether
anybody recognises them: a parent who phoned, a swimmer a coach mentioned, a name on last season's
list.

## The address may belong to somebody else

This is the part that matters for the buttons. A bot types an email address, and that address is
often a real person's — somebody who has never heard of the club and never signed up.

Every *Send the email again* and every *Remind again* to that address puts mail from the club in a
stranger's inbox that they did not ask for. They mark it as spam. Enough of that, and the big mail
providers start filing **all** the club's mail as spam — the season's registration confirmations,
receipts and newsletters to the members who do want them.

## Using the buttons

**Send the email again** — on *registered and cannot sign in*. Use it for somebody you recognise,
who tells you the email never came. Once is enough: if a second link does not arrive either, their
mail is filtering ours, and they should look in their spam folder or you should call them. If you
know them, switching **Can sign in** on from their record gets them in straight away, with no email
at all.

**Send a reminder / Remind again** — on *started signing up and never finished*. The same rule:
remind somebody you recognise. Each person can be reminded **twice**; after that the card says
*Reminded twice* and the button is gone. The next step is a phone call or a word at the pool, not a
third email.

**For a stranger, do nothing.** They leave the card by themselves after 30 days. A superuser can
remove one sooner with **Delete**, which first shows what the account holds — for these, nothing.

**Never switch Can sign in on for somebody you do not know.** That hands a bot a working account
on the club's site.

## Clearing out many at once

A superuser can delete the old ones together: **Delete abandoned sign-ups**, above the users list,
in *User Management* as **Abandoned sign-ups**, and on the dashboard when there are some.
It lists everybody who registered at least 30 days ago (change the number to look further back;
a week is the least, since that is how long a confirmation link lasts) in the two groups of the
cards:

- **Never confirmed their address** — ticked to begin with. Nobody has ever signed in to these.
- **Confirmed their address, never finished their profile** — left unticked, because a real
  person can be among them. Read down the list, tick the strangers, or use **Select all** and
  untick the people you recognise.

An account that started a season registration and abandoned it before paying loses the
unfinished registration along with it, so nothing is left behind that belongs to nobody. An
account that holds anything else — a payment, an order, a meet entry, a registration the club
set up for them — is listed without a tick box, with what it holds; if it really is a stranger,
delete it from its own record, which shows what that costs. Administrators and superusers are
never listed.

Deleting cannot be undone, and each deletion is in **Change History**. Clearing out the backlog
once is what makes the cards worth reading afterwards: what arrives from then on is new, and you
can see whether the defences above are keeping bots out.

## What happens on its own

- **Both cards look back 30 days.** Older accounts are still on the users list; they are no longer
  news, and almost none of them are people.
- **Unconfirmed accounts can be cleared out.** Whoever runs the server can delete the ones older
  than 30 days with `bin/cake prune_registrations --delete` (without `--delete` it only lists
  them). It never touches an account that was ever switched on or ever signed in, so a former
  member who was deactivated is safe.
- **Accounts that confirmed and stopped are never deleted automatically.** A real person can be
  among them — it has happened. A superuser deletes those by hand, once you are sure, one at a
  time or with **Delete abandoned sign-ups**.

See also *Accounts and who can do what*.
