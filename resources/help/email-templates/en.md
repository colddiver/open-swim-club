# Writing the emails the site sends

Every email this site sends comes from a template. There are around thirty, most of them installed
when the site was set up, and you edit them rather than write them.

*Admin → Email → Templates.*

> **Who can do this:** club executives and administrators.

## An email is made of three things

![The shell, the body, and the tokens that fill in the details.](figures/template-parts.svg)

**The shell** is the branded outer wrapper — the club's header, the footer, the styling. It contains
`{{body}}` where the message goes, and it is usually shared and rarely touched. Change it once and
every email that uses it changes.

**The body** is the message: the words for this particular email. This is the part you edit.

**Tokens** are the blanks the site fills in when it sends. `{{user.first_name}}` becomes the
member's name; `{{season.name}}` becomes the season. Each template lists the tokens it may use,
because they come from whatever the email is *about* — a membership email can say the package name,
a store email cannot.

Recipient tokens such as `{{user.first_name}}` work only in an email sent to one person. A group
email or newsletter goes to everyone at once, so it cannot fill them, and sending one that has a
recipient token is refused; its templates greet everyone instead.

What a token brings is always text: a name with `<b>` in it arrives as typed, never as bold. Only the
lists and tables that the site builds itself, such as the items of an order, are formatted.

A token the site does not recognise is not an error you will be warned about. It arrives in the
member's inbox exactly as you typed it, so copy them from the list rather than from memory.

## The three kinds

![Each kind reaches a different screen.](figures/template-kinds.svg)

**System / transactional** — the great majority. One person, one event: a registration confirmed, a
refund issued, an invitation sent. These are what triggers use, and the *Automatic emails* topic
covers when each one fires.

**Newsletter** — assembled from the season's own content over a period. It behaves differently
enough to have its own screen; see *Sending a newsletter*.

**Group broadcast** — one message written by you, sent to a group you choose.

The kind is set when a template is created and decides which screens offer it. A system template
does not appear in the send-to-a-group list, and a newsletter template is the only kind that shows
the newsletter period box.

## Both languages

A template carries a subject and a body **for each language the club uses**, and members receive
whichever matches their own preference.

Edit one language and the other is untouched — which is the trap. A template edited in English only
will keep sending the old French wording to French-speaking members, with nothing to tell you. If
you change the English, change the French in the same sitting.

Where a language is missing entirely, the site falls back to the club's main language rather than sending nothing.
That is a safety net, not a plan.

<!-- requires: ai:drafting -->
## Rewording a template

If your club has connected a model for writing (see [AI assistance](/help/ai-assistance)), the
template form has a **Draft with AI** box. Leave its notes empty and **Write the draft** rewords the
subject and the default body in every language: plainer, with the same meaning. Or say what to
change — *shorter, and mention where to park*.

Every `{{token}}` the template uses is kept, in every language. A rewording that drops one, or adds
one that does not exist, is refused and nothing is filled: a lost token is a sentence that quietly
stops giving the member's name or the link they need. This box never sends or touches the HTML
shell. The fields are filled, not saved; read both languages, then press Save.

The shell has a box of its own, **Edit with AI**: say what should change — *put our postal address in
the footer* — look at the preview, and press **Use this change**. `{{body}}` is always kept. The preview
shows tokens as they are written, and not every mail program draws an email the same way, so send
yourself one before relying on it.
<!-- /requires -->

## Turning one off

A template that is not active is not offered anywhere and is not sent. Deactivating is the right way
to retire wording you might want back; deleting it breaks any trigger pointing at it, and a trigger
whose template has gone simply does nothing when its moment comes.

## Getting back to the original

Templates are installed from the site's own seed data, and that copy stays available. If you edit
one into a state you regret, the original wording can be restored from the command line:

```
bin/cake resync_email_template <slug>
```

That restores the subject and body in every language from the shipped version, discarding your
edits to that template.

See also *Automatic emails* and *Sending a newsletter, and other group email*.
