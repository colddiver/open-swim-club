# Pages and the menu

The public side of the site is a handful of pages and the navigation that reaches them. Both are
edited here, and they are separate on purpose: writing a page does not put it in the menu, and
removing it from the menu does not unpublish it.

> **Who can do this:** club executives and administrators.

## Pages

*Admin → Content → Pages.*

A page has a **title**, its **content**, and a **slug** — the last part of its address. A page whose slug
is `pool-rules` lives at `/content/pool-rules`.

Title and content are held per language, so a page written in English and not in French shows a
French reader the English. Write both while the wording is fresh.

**Draft and published.** A new page is a draft: it exists, you can look at it, and nobody else can
reach it. Publishing makes it public and records when that first happened. Drafts are how you write
something over a week without a half-finished page being visible.

**Showing the packages and prices.** Write `{{season.packages}}` alone on a line, in each language, and the
page shows there a table of the membership packages on sale, with their prices. It is read from the
season each time, so a new price or a new season needs no change to the page. Visitors see it without
an account.

**Changing a slug breaks links.** Every link anybody has bookmarked, emailed or printed on a poster
points at the old address, and nothing forwards them. The screen warns about this. Rename freely
before publishing; think twice afterwards.

<!-- requires: ai:drafting -->
### Drafting a page with AI

If your club has connected a model for writing (see [AI assistance](/help/ai-assistance)), the page
form has a **Draft with AI** box. Write what the page should say — *how to join the club, tryouts in
September, who to write to* — and **Write the draft** fills the title and content in every language.
Leave the notes empty to have the wording of what is there improved.

Only the page's own title and content are drafted. Widgets, the banner, the footer and the other
blocks built in the visual editor are never sent or touched: their words come from their settings,
and the next save there would replace any change made to them elsewhere. A `{{token}}` placed in a
page — a piece of the site shown inside it — is kept where it is; a draft that drops one is refused.
Nothing is published or saved until you press Save.
<!-- /requires -->

## The two pages that were already in the menu

**About** and **Contact** are in this list too, marked with the address they come out at. They are
not ordinary pages: the site has a fixed `/about` and `/contact` in its navigation, and each takes
its words from the page of that name here. Edit them exactly like any other page; what you write
appears at `/about` and `/contact`, not under `/content`.

Contact is a page *and* a form. What you write appears above the message form, which is part of the
site rather than part of the page — so there is no way to remove it from here, and no need to write
one.

Taking either to draft does not break the site. The route still answers; it falls back to a short
placeholder until the page is published again.

## The menus

*Admin → Content → Menu.*

![A menu item points at a page or a URL; the two lists are independent.](figures/page-and-menu.svg)

The site shows two menus: the **navigation bar** across the top of every page, and the **footer
links**, in columns at the bottom. Each is listed on this screen whether or not it exists yet.
Until it does, the site shows a built-in set of links there, and **Create it from what the site
shows now** makes the menu with those same links, so nothing on the site changes when you take it
over.

**Edit the links** opens the menu as a list of cards, with a preview of the bar or the footer
beside it in either language.

- **Add a link**, then fill in its form: a **label** per language, and what it **links to** —
  a page of this site, which the link then follows, or an address, anything else including
  addresses outside the site. An address has a **Same address in every language** box; untick it
  when the French page lives at a different address.
- **Drag** a card to reorder it, or drop it onto another link to put it under that one. In the
  navigation bar, links under another become its drop-down; in the footer, the link they sit under
  becomes the heading of their column. One level deep, no more.
- A link can be **hidden**, which keeps it and its settings while taking it off the site. That is
  the right way to retire a link you might want back, and it is better than deleting.

Leave a French label blank and the English shows. Nothing reaches the site until you **Save**.

## The two lists do not know about each other

This is the thing worth holding on to.

Publishing a page does not add it to the menu. A page nobody has linked to is reachable only by
somebody who knows the address, which is sometimes exactly what you want — a form you send a link
to, a policy you reference from an email — and sometimes means a page you wrote is invisible.

Deleting a page leaves any menu item pointing at it, and unpublishing one does the same. If you
retire a page, check the menu.

See also *Widgets on the front page* and *Tokens and the media library*.
