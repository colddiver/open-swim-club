# Translating with AI

Every form with text in more than one language shows a box per language: the club's first
language, then the others. When your club has connected AI for translation, the form also offers
to fill in the other languages for you. **It fills the form; it does not save it.** You read what it
wrote, correct it, and press the form's own Save.

> **Who can do this:** anyone who can open the form. The buttons appear only when a superuser has
> connected a model for translation (see [AI assistance](/help/ai-assistance)).

## Write in the language you prefer

Translation works in every direction. Write a form in French and have the English filled in, or the
other way round: each field is translated from a language in which it has text, the one you are
using the site in first.

## Filling in the empty fields

Above the first field with languages, press **Translate empty fields**.

- Every empty field whose row has text in another language is translated and filled: French from
  English, English from French, whichever side you wrote.
- **A field that already has text is left alone**, even if it is out of date. Nothing you typed is
  ever overwritten by this button.
- Web addresses are never translated.

Each filled field is marked *Machine translation: review before saving*, and the form says above
its Save that some fields were translated by AI. Read each one. The mark goes away as soon as you
change the field; a field you are happy with as it is can simply be saved.

## Translating one field again

Every field has its own **Translate** button beside its label. It translates that field from the
other language even when it already has text, after asking you to confirm, so you can start over on
a field whose translation you do not like. Its tooltip names the language it translates from.

## Keeping the languages in step

When you edit a field whose other language is already filled in, that other field offers, for
example, **Update French to match this change**, or **Update English to match this change** when
you edited the French. It sends your text before and after the edit together with the current
translation, and changes only what your edit changed: the rest of the wording, which someone
chose, stays as it was. Read the result as you would any other.

## Before you save

Once saved, a machine translation is an ordinary translation: nothing marks it later, and the
person who saved it is the one who checked it. So read it first, with these in mind:

- **Names of people, pools and clubs** should come through unchanged.
- **Placeholders and tokens** such as `{0}` or `{{member.first_name}}` must stay exactly as they
  are. Open Swim Club refuses a translation that changes one, so if the button says the check
  failed, nothing was filled: try again, or translate by hand.
- **The club's own words.** A model may call a meet a *rencontre* where the club says
  *compétition*. Add such words to the glossary, below, and every later translation uses them.

## The glossary

*Admin → Site → Translation glossary.* Each entry is one of the club's terms in every language:
*meet* and *compétition*, *heat sheet* and *programme des séries*, the governing body's name in
each language. Whenever a text being translated contains a term, its wording is sent along with the
text, and the translation uses it. Add a note when a term can be misread: "a competition between
clubs, not a social gathering".

## What is sent

Only the fields being translated and the glossary terms they contain. Nothing else on the record,
and no member data. Each request is recorded in the run log under *AI assistance*. See
[AI assistance](/help/ai-assistance) for the provider, the costs and turning it off.
