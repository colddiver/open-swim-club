# Widgets on the front page

The blocks on the public pages that are not pages: the photo carousel across the top, the coloured
panel announcing registration, anything else the club wants to put in front of people.

*Admin → Content → Widgets.*

> **Who can do this:** club executives and administrators.

## The three kinds

**Carousel** — photographs that rotate, each optionally with a heading, a line of text, a photo
credit and a link.

**Jumbotron** — a single panel with a large heading over the club colour or a photograph, a few
lines under it, an optional list of details and buttons. This is what a *Registration is open*
announcement wants to be. The meet and season wizards and group orders make these for you.

**Custom** — raw HTML, for something the other two do not cover.

You choose the kind when you create the widget. The kind cannot be changed afterwards; make another
one.

## Where a widget goes, and whether it shows

Each widget has a **position** — top, main top, sidebar top, sidebar bottom — and widgets in the
same position are ordered by dragging them in the list.

A widget is also **active or not**, and a new one starts inactive. That is deliberate: you build it,
look at it, and turn it on when it is right. Turning one off is how a seasonal announcement is
retired without losing the work — registration opens again next year.

## The visual editor

**Edit** (the pencil) opens a carousel or a jumbotron in the visual editor. On the left is what the
widget is made of; on the right, a preview of it as visitors will see it, in either language.

- **Settings** apply to the whole widget: how long each slide shows, the heading of a jumbotron,
  its background. A jumbotron can also **list the membership packages on sale**, with their prices:
  the list is what registration offers the day the page is seen, so it never needs updating.
- **Content** is a list of cards — one per slide, detail or button. Drag a card to reorder it, or
  use the arrows. The pencil opens its form at the side; the other buttons make a copy or remove
  it. **Add several photos** makes one slide per photo you pick.
- Every piece of wording has a box per language. Leave the French blank and the English shows.
  An address has a **Same address in every language** box, ticked unless a language needs a
  different one.

You never type a token or define one. The editor keeps each piece of wording in a token it names
itself, and removing a slide removes its wording with it. Those tokens appear in the token library
marked with the widget they belong to — see *Tokens and the media library*.

Some wording belongs to something else: a meet's name, a season's dates. Fields like that show
**Shared wording** or **Filled in automatically** instead of boxes, and follow the meet or season
when it changes. **Type my own wording** replaces it with your own; **Use shared wording instead**
does the opposite, for wording the club keeps in the token library.

Nothing reaches the public site until you **Save**.

## The HTML editor

The `</>` button opens the markup directly. It is for things the visual editor has no field for —
an extra class, a different arrangement — and it is the only editor for a custom widget. **Insert
link** asks for a label and an address in each language and writes the finished link into the
markup, and the preview under it shows the result as you type.

**Saving changed HTML hands the widget over to the HTML editor.** From then on it is marked as
edited in HTML, and its markup is yours. The visual editor still opens it, as it last left it, and
saving there takes it back — rebuilding the markup and replacing the hand edits. Both screens say
which state a widget is in before you press anything.

<!-- requires: ai:drafting -->
## Asking for a change in words

If your club has connected a model for writing (see [AI assistance](/help/ai-assistance)), the HTML
editor has an **Edit with AI** box, so you can change the markup without reading it. Say what you
want — *add a button that says "Join us" and goes to /seasons*, *put the photo beside the text* —
and press **Show me the change**.

You get a sentence on what is different, a preview in each language, and, if you want it, the exact
difference in the code. Nothing has changed yet. **Use this change** puts it in the editor, where
Ctrl+Z takes it out again; **Save** is still what publishes it. New wording is written in every
language the club uses and stored as tokens of the widget when you use the change, so read both.

- Give what it cannot know: the date, the amount, the full address of a page or a video. It is told
  not to invent them, and a change that links to another site you did not name is refused.
- It adds no scripts or forms, for anybody.
- Ask for one thing at a time. What you did not ask about stays exactly as it was.

The same box is in the widget template, theme block, site style and email template editors.
<!-- /requires -->

See also *Tokens and the media library* and *Pages and the menu*.
