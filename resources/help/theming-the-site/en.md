# Making the site look like your club

Three screens, in increasing order of how much you can break.

> **Who can do this:** club executives and administrators.

## Branding

*Admin → Theme → Branding.*

The club's **logo** and its **favicon** — the small icon in a browser tab. Upload a replacement for
either; a square SVG or PNG works best for the favicon.

Both have a **Reset to default** that puts back the shipped image. Nothing here can break a page,
which is why it is the right place to start.

## Colours

*Admin → Content → Tokens*, filtered to colour tokens.

The site's palette is seven colour tokens — primary and its text colour, secondary and its text
colour, the banner background, the footer background and its text. They are edited with a colour
picker, and the stylesheet refers to them rather than containing colours of its own.

So changing the club's primary colour is one edit in one place, not a search through a stylesheet.
For most clubs this and the logo are the whole of theming, and neither requires knowing any CSS.

## Beyond that: the code editors

The next two screens are where the site is genuinely themed rather than configured, and they will
accept almost anything you type.

**Scripts, forms, `<style>` blocks and comments are for superusers.** When anyone else saves a theme
block or a widget they have changed, those are taken out and the screen says so. Layout, pictures,
links, carousels and embedded maps or videos are kept. Wording tokens may carry bold text or a link,
whoever writes them, but never a script.

![What each editor reaches, and how far a mistake travels.](figures/theming-layers.svg)

This is not a reason to avoid them — it is the reason to change one thing at a time, save, and look
at the public site before changing the next. Both screens say so, and both link to the documentation
for the framework the site is built on.

**The site is built on Bootstrap 5.3.** Its classes are what these blocks are made of, and its
documentation is the reference for what you can write. Each editor links to the part of it that
matters for what you are editing.

<!-- requires: ai:drafting -->
**You can also ask in words.** With a model connected for writing, both screens have an **Edit with
AI** box: say *make the menu bar darker* or *add our phone number to the footer*, look at the preview,
and press **Use this change** to put it in the editor. For the styles the preview is the home page
itself, as it would look. Nothing is published until you save. *Widgets on the front page* says more.
<!-- /requires -->

### Site styles

*Admin → Theme → Styles.*

The site's stylesheet, edited directly. It can reference the colour tokens above, so a rule can
follow the club's palette instead of hard-coding a colour.

The characteristic failure is a missing closing brace: CSS has no way to recover from one, so the
stylesheet ends there and every rule after it silently stops applying. If the site suddenly looks
half-styled, that is what happened, and the fix is in the last thing you edited.

### Theme blocks

*Admin → Theme → Theme Blocks.*

Two blocks that appear on every page: the **site banner** and the **site footer**. **Edit** opens
either in the visual editor, the same one widgets use, with a preview beside it.

- The **banner** is the logo and the club's name, with an optional tagline. The name and the logo's
  description start out as shared wording that follows the club's settings.
- The **footer** is the footer menu's links in columns, then a copyright line. The links themselves
  are edited in the menu editor — **Edit the footer links** takes you there; see *Pages and the
  menu*. The first time the footer is saved in the visual editor, the links it held as HTML move
  into that menu.

The `</>` button opens either block as HTML, with the site's tokens available — type `{{` and the
editor offers them — and **Insert link** to add a link in every language at once. Saving changed
HTML hands the block over to that editor, as it does for a widget; saving in the visual editor takes
it back.

Each block keeps its **default** alongside whatever you have written, and **Restore** puts the
default back. That is the safety net: a banner edited into nonsense is one button from working
again, and it is worth knowing that before you start rather than after.

An unclosed tag here does not stay in the block. The banner is at the top of every page, so a `<div>`
that is never closed swallows the page beneath it — which is why this screen is last in this topic
and why it warns you.

## If something goes wrong

Restore the block, or undo the last thing you typed in the stylesheet. If neither is enough, the
backup you took before starting is the answer — see *Backups, and the tools for when something is
wrong*.

See also *Tokens and the media library* and *Widgets on the front page*.
