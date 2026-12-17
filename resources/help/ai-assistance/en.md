# AI assistance

Open Swim Club can ask an AI model for help with tedious work: translating a text into the club's
other language, reading a document, drafting wording. **It works the same without it.** Most clubs
will never connect a model, and nothing in the site depends on one.

When a model is connected, it only ever **proposes**. What it writes appears in the form you are
filling in, for you to read, change or throw away; nothing is saved, sent or created until you
press the button yourself. Once you save, the text is yours, as if you had typed it.

> **Who can do this:** connecting a model is for superusers. Using the help it gives is for whoever
> can already use the screen it appears on.

## Connecting a model

*Admin → Site → AI assistance.*

1. **Get an API key** from a provider. Two kinds are supported:
   - **Anthropic**, whose models are called Claude. Leave the endpoint blank. If you leave the
     model blank, `claude-opus-5-5` is used.
   - **OpenAI-compatible**: OpenAI itself, a service such as OpenRouter that offers many models
     behind one key, or a model the club runs on its own computer (Ollama, vLLM). Give the
     service's base URL as the endpoint (usually ending in `/v1`) and the model's name.
2. **Set a spending limit on the key**, in the provider's own console. Open Swim Club keeps no
   budget of its own: the limit on the key is what holds, whatever happens here.
3. **Fill in a connection** with the provider, endpoint, key and model, and save. The key is stored
   encrypted and never shown again; to change it, paste a new one.
4. **Press Test** on the connection. It sends one line and says which model answered, or what the
   provider said was wrong.
5. **Choose a connection for each kind of task** under *Tasks*, and switch on the ones the club
   wants. A task switched off, or left without a connection, offers no AI help at all.

There are three connections so that different tasks can use different models: a fast, inexpensive
one for translation, a stronger one for reading documents, or a model the club runs itself where
the content must not leave the club.

## The kinds of task

| Task | What it is for | What is sent |
|---|---|---|
| **Translation** | Filling in the other language of a text | The fields being translated and the club's glossary |
| **Reading documents** | Pulling details out of a document, such as a meet package, or noticing what an email announces | The document, or the email's subject and text, with the names of things the club already has (pools, strokes, age groups) |
| **Writing aids** | Rewording or drafting a text; changing the code of a widget, theme block, site style or email template as you describe it | Your notes and the text being written; for code, your request, the code, and the site's public wording tokens |
| **Assistant** | Answering questions about the club's setup | What the question needs; member data only if allowed below |

Each screen that offers AI help says so on its button, with a *How this works* link back here. A
task's **limits** (how long to wait, how long an answer may be, how much may be sent) can be left
at their defaults.

## Member data

Translation, reading documents and writing aids **never** send member data: no names, no ages, no
registrations, no payments. What each one sends is decided by the program, not by what happens to
be on the screen.

The assistant could answer more questions with member data, so the setting **Let the assistant
send member data** exists. It is off, and should stay off unless the club has decided otherwise
under the privacy law that applies to it. Turning it on means names, ages and registrations of
children may leave the club for the provider. A model the club runs itself is the way to have both.

## What it costs

Providers charge by the amount of text sent and received, counted in *tokens* (roughly three
quarters of a word). Translating a page costs a few cents at most; reading a long meet package,
somewhat more.

**The run log** (*AI assistance → Run log*) has one line for every call: when, who, which task,
which model, the tokens in and out, how long it took, and how it ended. *Refused* means Open Swim
Club did not send the request (too long, or member data) or set the answer aside because it failed
a check; *Error* means the provider could not be reached or answered with an error. What the model
wrote is not kept in the log.

## When the answer is wrong

A model can be wrong while sounding certain. Open Swim Club checks what it can before showing an
answer: that placeholders, email tokens and links survived a translation, and that every date or
amount read from a document was quoted from it. An answer that fails is set aside, and the screen
carries on as if AI were off. What cannot be checked is whether the answer is *right*. That is why
nothing is saved until a person has read it.

## Turning it off

Only a superuser can. At the top of the AI assistance settings, switch off **AI features are on**
and save: every AI button and the assistant disappear for everyone, and nothing more is sent to a
provider. To stop one kind of task only, switch it off in its row under *Tasks*.

Switching off keeps the connections, keys, models and limits, so switching back on puts everything
as it was. The screens go back to how they were without AI, and nothing that was saved changes.
To end it for good, remove the keys as well.
