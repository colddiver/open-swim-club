# Tokens and the media library

Two libraries that everything else borrows from. A widget does not contain a photograph or a
sentence — it contains a reference to one, and these are where the real things live.

> **Who can do this:** club executives and administrators.

## Why anything works this way

A caption written into a carousel's markup is in one language, in one place, and can only be changed
by editing markup. The same caption held as a token is in every language, is edited on a screen
meant for text, and is changed once wherever it appears.

![A token is written once and referred to from anywhere.](figures/token-reuse.svg)

That is the whole idea. It costs one indirection and buys translation, reuse, and the ability to fix
a typo without opening a code editor.

## The token library

*Admin → Content → Tokens.*

A token has a key, a type and a value, and is referenced as `{{key}}`.

**Text** — wording. The club's tagline, a carousel caption, the sentence on a panel. Held per
language.

**URL** — an address. The registration link, a social account. Written once so a change reaches
every place it is used.

**Colour** — a colour used by the site's styling, edited with a colour picker rather than by typing
a hex code.

**Media** tokens come from the media library rather than being typed here, and are referenced as
`{{img.key}}`.

Most text tokens are not created by hand. The visual editor keeps every piece of wording it holds —
a carousel caption, a button label, the footer's copyright line — in a token it names after the
block and the element, such as `widget.12.k3x9pa.heading`. In the list they carry a badge naming the
widget or theme block they belong to, which opens it in the visual editor; that is the place to
change them, and their key cannot be changed here, because the block finds its wording by it. They
are deleted with the element that wrote them. **Shared wording only** hides them, leaving the
tokens meant to be used in several places.

Photo credits are the exception: one credit is often under many photographs, so the editor files
each distinct credit once, as `credit.photo-jane-doe`, shared by every slide that uses it.

## Finding out where a token is used

Each token has a **usages** view, listing every place that references it: widgets and their
templates, theme blocks (their default HTML included), site styles, email templates, the privacy
policy and other tokens. A token with a usage cannot be deleted.

Check it before deleting anything. A token that is deleted while still referenced leaves the
reference behind, and `{{club.tagline}}` appears on the public site exactly as written.

## The media library

*Admin → Content → Media Library.*

Pictures, with a name, a description and a **token key** — the key is how anything refers to the
image. Drop files in or browse for them; JPG, PNG, SVG, GIF, WebP and AVIF are accepted, up to 20 MB
each.

An image referenced as `{{img.meet-warmup}}` in a carousel, a page or an email is the library entry
with that key. Replace the file and everywhere using it updates; there is nothing to re-upload per
place.

Name things for what they are rather than where they are used. `meet-warmup` still means something
when the carousel is rebuilt; `carousel-3` does not.

### Alt text

Each picture can carry **alt text**, in each language: what it shows, for a visitor whose screen
reader reads the page aloud. Write what matters on the page — *swimmers lined up behind the blocks
before the 100 free* — not "image of". When the picture is placed from the editor, its alt text goes
with it; without one, its name is used.

<!-- requires: ai:drafting -->
If your club has connected a model for writing that reads images (the connection's **Test** under
*Admin → Site → AI assistance* says so), the picture's edit page has a **Draft with AI** box: **Write the draft**
sends the saved picture, scaled down and stripped of everything but its pixels, and fills the alt
text in every language. It names nobody, even somebody it seems to recognise. Read it against the
picture, then press Save.
<!-- /requires -->

## A note on SVG images

SVG is a vector format — it stays sharp at any size, which makes it ideal for a logo. It is also,
underneath, a small program: an SVG file *can* contain a script, which is why an SVG uploaded by the
wrong person and opened in a browser is a way to attack the site.

So the club treats SVG with care:

- **Only a superuser can upload one.** Everyone else uses PNG, WebP or AVIF, which cannot carry a
  script and serve a logo or a photo just as well. If you try to upload an SVG without the right
  role, the library will say so.
- **Every SVG is cleaned as it is uploaded** — scripts and anything else executable are stripped
  out, leaving the drawing.
- **Every SVG is served locked down**, so that even one that somehow arrived uncleaned cannot run
  anything when opened.

If you maintain the site, `bin/cake check_svg_integrity` re-checks every stored SVG against the
cleaner and reports any that have changed on disk since they were uploaded; `--fix` re-cleans them.

## Deleting

The library warns that deleting cannot be undone, and it means the file. Anything still referencing
that key is left pointing at nothing — which on a public page is a broken image.

If an image is simply no longer used, leaving it costs a row in a list. That is a much smaller
problem than a front page with a gap in it.

See also *Widgets on the front page* and *Writing the emails the site sends*.
