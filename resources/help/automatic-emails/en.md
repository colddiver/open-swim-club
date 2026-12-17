# The emails the site sends on its own

Most of what members receive, nobody sent. A registration completes and the member gets a
confirmation; a refund is issued and they are told; a coach is assigned and hears about it. That
happens because a **trigger** connects something the site did to a template it should send.

*Admin → Email → Triggers.*

> **Who can do this:** club executives and administrators.

## What a trigger is

![An event, a template, and who receives it.](figures/trigger-anatomy.svg)

Four parts:

**The event** — the thing that happened. There are about twenty the site can announce: a season
registration completed or saved for later, a rebate applied, a meet registration confirmed, a
volunteer signed up, a membership cancelled, a refund issued, a store order purchased, fulfilled,
cancelled or refunded, a group order ready for pickup, a new account registered, an executive or
coach assigned. You cannot invent events — they are fixed points in the code — but you decide
whether each one sends anything.

**The template** — what to send. See *Writing the emails the site sends*.

**The recipients** — who gets it, chosen by role rather than by name, so it keeps working as people
change:

| Role | Who that is |
|---|---|
| Person concerned | Whoever the event is about — the member who registered |
| Actor | Whoever did it, when that is somebody else |
| Executives | The executive for that season |
| Coaches | The coaches for that season |
| Superusers | Those who run the site, whatever the season |

You can also add fixed addresses, for a treasurer's mailbox or a shared inbox that is not a member.

**Active or not.** The switch on the list turns one on or off without losing how it was set up.
There is also **Turn all on** and **Turn all off** — the second is worth knowing about before a
test run or a bulk import, when you would rather the club not be emailed about every row.

More than one trigger can watch the same event. That is how a registration confirmation to the
member and a heads-up to the executive are two separate things, worded differently, switched on and
off independently.

## Why the same email is not sent twice

The site refuses to send the same email, about the same thing, to the same person twice within a
short window — ten minutes by default. A save that fires an event twice therefore produces one
email.

This matters when you are testing. Send yourself a registration confirmation, change the wording,
trigger it again straight away, and nothing arrives — not because it is broken, but because it is
working. Wait, or use a different record.

## When an email does not arrive

![Where a missing email actually goes.](figures/did-it-send.svg)

**Admin → Email → Email Log** records everything the site attempted, with the status of each: sent,
failed, or partial. Start there, because it settles the first question — did the site try?

If it is in the log as **sent**, the site handed it to the mail server and the rest is outside this
application: the member's spam folder, a full mailbox, a club address the provider rejects.

If it is in the log as **failed**, the mail server refused it, or the address is not one that can be
written to; the entry says why. If they all fail, it is usually the SMTP settings —
*Admin → Site → Site Settings* — and the admin panel warns when those are missing. One that fails does
not stop the same email from going to the others.

If it is **not in the log at all**, nothing was attempted, and there is a short list of reasons:

- The trigger for that event is switched off, or there is no trigger for it.
- The trigger has no template, or its template was deleted. The site writes a line to its own error
  log and moves on.
- The recipient role resolved to nobody — an event about a guest with no account, a season with no
  executives recorded.
- The person has no email address on file.
- The same email went to them minutes ago and was suppressed.

## Changing what a trigger sends

Editing the wording is a template change, not a trigger change — the trigger only points at it, so
every trigger using that template changes together.

Changing *who* gets it, or switching it off, is a trigger change and affects only that one.

See also *Writing the emails the site sends* and *Sending a newsletter, and other group email*.
