# Maintaining Pressbooks Converter

How Pressbooks Converter works, what it depends on, and what to keep in mind when changing it. For what it does for
the people who use it, see the live tool at https://grav-pressbooks-converter.hibbittsdesign.org/.

Pressbooks Converter takes a book exported from Pressbooks (Export → Web → XHTML) and turns it into Markdown pages,
ready to copy into a site. It gives back one zip, for:

- **Docsify-This or a Docsify Starter Kit**, by converting the book for Open Publishing Space and then sending it to
  the [Grav Docsify Bridge](https://grav-docsify-bridge.hibbittsdesign.org/), which sends back a Docsify site;
- **Grav Open Publishing Space** (free, the form's default), where the book keeps its own folder in page addresses;
- **Grav Helios Open Reader** (with the Grav Premium Helios theme), where the book's sections sit at the top of the
  site;
- or **Standard Markdown**, with no Grav shortcodes, for other Markdown platforms.

It's a small PHP web app with no database. The upload is converted in memory, the zip is written to a temporary
file, sent to the browser and deleted.

## What's in this folder

| File or folder | What it is |
|---|---|
| `index.html` | The page: the upload form, the options, the preview panel and the After converting steps. Its styles are in one `<style>` block and its code in one `<script>` |
| `convert.php` | Where the form is sent: checks the upload, converts the book and sends the zip back. For Docsify, it also sends the zip to the Grav Docsify Bridge |
| `preview.php` | Where Preview sample pages is sent: converts the book the same way and returns up to five pages as JSON |
| `cli.php` | Converts one book from the command line, with the form's settings, and unzips the result |
| `src/Parser.php` | Reads the Pressbooks export: the book's details from its `<meta>` tags, then front matter, parts, chapters, back matter and the copyright page, and the address each page will have |
| `src/ContentConverter.php` | Turns one page's HTML into Markdown: footnotes, videos, H5P, figures, tables, text boxes, glossary terms and links |
| `src/ZipBuilder.php` | Builds the book's folders and front matter, the Glossary section, `conversion-notes.txt` and the zip. It also fetches what the export left out from the book on Pressbooks, and downloads images when asked |
| `src/Helpers.php` | Folder names (`slugify()`, `uniqueSlug()`) and quoted front matter values (`yamlStr()`) |
| `tests/check.php` | The checks to run before each commit |
| `tests/samples/` | Seven sample books – six real Pressbooks exports (three cut down to a few chapters) and a small made-up one, `edge-cases.html` – with covers. `ATTRIBUTION.txt` gives each real book's source and licence |
| `tests/expected/` | The files each check expects, one folder per check |
| `assets/hd-logo.png` | The HibbittsDesign logo in the family bar |
| `vendor/` | The Composer packages, committed so the web server needs no Composer |
| `marked.min.js` | marked 15.0.12, which draws the preview's Markdown in the browser |
| `composer.json` and `composer.lock` | The one Composer package (league/html-to-markdown 5.1.1) and the `PB\` namespace for `src/` |
| `.user.ini` | The web server's PHP settings for this folder: uploads up to 500 MB, 512 MB of memory and 300 seconds |
| `.htaccess` | Adds a Permissions-Policy header (no camera, microphone or location) |
| `LICENSE` | MIT |

## Trying it

It needs PHP 8 or later with the DOM, ZipArchive and cURL extensions (cURL only for the Docsify download). From this
folder:

```bash
php -S localhost:8000
```

Then open http://localhost:8000/. Converting for Docsify sends the book to the live Grav Docsify Bridge, so that one
needs web access.

PHP's built-in web server doesn't read `.user.ini`, so uploads follow your own `php.ini` (PHP's own default is 2 MB).
For a bigger book, start it with higher limits:

```bash
php -d upload_max_filesize=64M -d post_max_size=64M -S localhost:8000
```

### From the command line

`cli.php` converts a book with the form's defaults (Open Publishing Space, images left on Pressbooks, captioned
images as HTML figures) and unzips the result into a folder:

```bash
php cli.php tests/samples/edge-cases.html /tmp/edge-cases
```

Add any of these to change a default: `cover=cover.jpg`, `helios`, `standard-markdown`, `with-images`,
`no-figure-html`, `embed-h5p`. The folder then has `pages/` and `conversion-notes.txt`, as in the zip. There's no
Docsify option: for Docsify, upload the Open Publishing Space zip to the Grav Docsify Bridge.

## Checking it

Before each commit, from this folder:

```bash
php tests/check.php
```

It converts the sample books in `tests/samples/` eleven ways and compares every file with `tests/expected/`. Each
line should say `passed`, then `All checks passed.` It takes a couple of seconds. A failed check lists up to ten
files that are `missing`, `added` or `changed`.

The checks cover the form's default, Helios Open Reader, Standard Markdown, embedded H5P, uploaded covers, a Glossary
in both destinations, and a small made-up book (`edge-cases.html`) with the glossary and caption cases the real books
don't have. The comments at the top of `tests/check.php` say what each sample is for.

- **They work offline.** `check.php` runs itself again with `allow_url_fopen=0`, so nothing is fetched from the web
  (no images, part intros or videos) and a changed or slow Pressbooks site can't make a check fail.
- **Two things are made the same every time:** the date in `conversion-notes.txt` becomes `DATE`, and the book's
  folder name becomes `BOOK-SLUG` (it ends with the current year when the title has no number).
- **When the output changes on purpose**, look at what changed, then save the new output and check its changes with
  `git diff tests/expected` before committing:

  ```bash
  php tests/check.php --update
  ```

Then check every PHP file for syntax errors:

```bash
for file in *.php src/*.php tests/*.php; do php -l "$file"; done
```

Each should say `No syntax errors detected`.

Neither covers `index.html` or the preview: after changing those, try the page with a sample book.

## What it depends on outside this folder

| What | Where | Used for |
|---|---|---|
| league/html-to-markdown 5.1.1 | Composer (in `vendor/`) | Turning each page's cleaned HTML into Markdown, tables included |
| marked 15.0.12 | `marked.min.js` here | Drawing the preview's Markdown |
| Tailwind 3.4.17 | cdn.tailwindcss.com | The page's utility classes. Pinned to that version, so it can't change unannounced |
| `shared.css` | hibbittsdesign.org, from the hibbittsdesign-org repository | Design tokens and fonts, shared with hibbittsdesign.org |
| `tools.css` | tools.hibbittsdesign.org, from the grav-converters repository | The look shared by the Docsify and Grav Site Tools |
| The Grav Docsify Bridge | `https://grav-docsify-bridge.hibbittsdesign.org/convert.php` (`DOCSIFY_BRIDGE` in `convert.php`) | Making the Docsify download from the Open Publishing Space zip |
| The book on Pressbooks | Its own site, found from the cover image's address | Images (when downloaded), the cover, and the part intros and videos the export left out |
| H5P's resizer script | h5p.org | Embedded H5P activities in Standard Markdown |
| Google Analytics | googletagmanager.com | Counts visits, on the live site only |

`shared.css` and `tools.css` each have one copy, in their own repository. This page links them with a `?v=` number
(both `?v=1` now); after changing either one, bump that number on every page that links it.

### The Grav Docsify Bridge

For a Docsify download, `convert.php` converts the book exactly as for Open Publishing Space, then posts that zip to
the Bridge as `site` (`book.zip`), with `single=1`, so the Bridge makes one guide whose home page is `home.md`. The
Bridge's zip comes back, with this tool's `conversion-notes.txt` added beside the Bridge's own notes, as
`docsify-<book>.zip`. When the Bridge answers with a 400, its plain-text reason is shown; anything else says the
Bridge couldn't be reached and suggests uploading the Open Publishing Space download to the Bridge by hand.

So a change in what the Bridge reads from an Open Publishing Space book (its folders and front matter, below) changes
the Docsify downloads too. Try a Docsify download after changing either tool.

### Web requests

Every address is checked first: one that leads to a private or internal address is skipped. Requests send a
`User-Agent` naming the converter (many Pressbooks sites refuse a bare `Mozilla/5.0`), wait 15 seconds, and try once
more without certificate checks when the certificate is the problem. Anything that fails is listed in
`conversion-notes.txt`, and images that couldn't be downloaded in `images-not-downloaded.txt` in the book's folder.

## What it relies on in Pressbooks and in Grav

### In the Pressbooks export

If Pressbooks changes one of these, the converter carries on, but the book loses what it read. Start from the class
or name in the code (`src/Parser.php` and `src/ContentConverter.php`).

| In the export | What the converter does with it |
|---|---|
| `<meta name="pb-title">`, `pb-subtitle`, `pb-authors` (one per author), `pb-about-50`, `pb-copyright-year`, `pb-book-license`, `pb-cover-image` | The book's details. Without a title it's "Publication". The licence code (`cc-by`, `cc-by-sa`, `cc-by-nc`, `cc-by-nc-sa`, `cc-by-nd`, `cc-by-nc-nd`) becomes its name and address; any other code is noted and left out |
| `pb-cover-image`'s address | The book's address on Pressbooks: the part before `/wp-content/`, or, on hosts that keep uploads in `/app/uploads/`, the first folder its own links use most |
| `div.front-matter`, `.front-matter-title`, `.front-matter-ugc` (and the same for `back-matter`) | Front and back matter pages |
| `div.part` (or `div.part-wrapper` with no `div.part` inside), `.part-title`, `.part-ugc` | Parts. Without a title element, the table of contents (`li.part a`) gives it, or else the id |
| `div.chapter`, `.chapter-title`, `.chapter-ugc` | Chapters, each in the part before it. A chapter before any part (a book without parts) becomes a section of its own |
| `.…-title-wrap` and `.…-number` | Taken out: the theme shows each page's title |
| `div#copyright-page` | A Copyright page at the end of the back matter – only when it says more than the licence sentence. Its boxes become quotes |
| Ids such as `chapter-<slug>`, links to `#<id>`, and each link's `data-url` | Links between the book's pages |
| `.footnotes`, `.footnote` with `.footnote-indirect[data-fnref]` | Footnotes |
| `.textbox--learning-objectives`, `.textbox--exercises`, `.textbox__header`, `.textbox__content`, `.textbox` | Callouts (below) |
| `.interactive-content` with a link ending `#h5p-N` | H5P activities |
| `.interactive-content--oembed` with a `data-url` ending `?p=N#oembed-N` or `#pb-interactive-content` | Videos and other embeds the export left out |
| `.pdf .textbox` | Print versions of activities, which become "Text version of …" details |
| `.wp-caption`, `.wp-caption-text`, `<figure>`, `<figcaption>`, `<table><caption>` | Figures and table captions |
| `span.glossary-term` | Glossary terms in the text |
| A front or back matter page titled "Glossary…" | The book's Glossary |
| `[table id=N]` in the text | A TablePress table the export leaves out, named in the notes to add by hand |

### On the book's Pressbooks site

When the export leaves things out, the converter asks the book's own site (its WordPress REST API):

- `wp-json/pressbooks/v2/parts?per_page=100` – the intro text of parts that have none in the export, matched by slug;
- `wp-json/pressbooks/v2/{chapters, front-matter, back-matter, parts}/{id}` – the page holding a left-out video, to
  find the video's address, matched by title or by its place on the page;
- `<book>/wp-admin/admin-ajax.php?action=h5p_embed&id=N` – the address an embedded H5P activity uses.

A book that's private on Pressbooks keeps links back to the book in their place.

### In the Grav skeletons and themes

The zip has one folder, `pages/10.<book>/`, for a site's `user/pages/`. The page names and front matter are what the
Open Publishing Space and Helios Open Reader skeletons read, and what the Grav Docsify Bridge reads too. If a skeleton
or theme renames one, change it in `src/ZipBuilder.php` (or `src/ContentConverter.php` for shortcodes).

| In the zip | What it is for |
|---|---|
| `10.<book>/section-list.md` | The book's home: its cover, details and the "Imported from Pressbooks" box |
| `NN.section-N/section.md` | A section: a part, Front Matter, Back Matter or the Glossary |
| `NN.section-N/NN.<page>/section-page.md` | A page in it |
| The book's folder name | Up to the title's first three words, ending in a number. Helios Open Reader's `version_pattern` needs that, so a title without one gets the current year (`universal-design-for-2026`) |
| `title`, `menu`, `subtitle`, `cover_image`, `cover_image_layout` (`sidebar` for Helios Open Reader, `small` for Open Publishing Space), `authors`, `show_oer_attribution`, `license`, `license_url`, `section_label`, `show_section_label`, `attribution_text` | The book's front matter in `section-list.md`. Standard Markdown has only `title` here, with the details and attribution in the page's text, and no cover |
| `title`, `section_label`, `numbered`, `description`, `learning_objectives`, `redirect` | A section's front matter (Standard Markdown: `title` and `redirect`) |
| `glossary:` (a list of `term` and `definition`), and `[glossary]` in the text | The Glossary section, whose terms the themes list alphabetically |
| `[announcement]`, `[objectives]`, `[example]`, `[reflection]`, `[references]`, `[exercise title=""]`, `[excerpt]`, `[details summary=""]`, `[youtube title=""]`, `[h5p url="" title=""]`, `[term name=""]` | Shortcodes from the Helios family's shortcode plugin |
| `Table: …` lines above a table | Table captions (the Pandoc and Quarto form) |
| `[^1]` footnotes | Footnotes (Markdown Extra) |

The addresses in links and `redirect:` depend on the destination: `/section-2/<page>` for Helios Open Reader, and
`/<book>/section-2/<page>` for Open Publishing Space, Standard Markdown and Docsify.

## How the conversion behaves

### The book's shape

- **Sections are numbered in the book's order.** Front Matter is always section 1 (when a book has none, there's no
  `01.section-1` and the parts still start at 2), then one section per part, then Back Matter, then the Glossary.
- **A section with no text of its own** gets a `redirect:` to its first page, so it isn't blank in any Grav site.
- **Front Matter, Back Matter and appendices aren't numbered** (`numbered: false`), so the chapters count from 1. A
  Front or Back Matter section with only one page takes that page's title, so its card says what it is.
- **Part titles such as "Module 1: …", "Chapter 1: …", "Part 1: …" or "Unit 1: …"** set the book's
  `section_label` (and `show_section_label: false`, as the titles say it already), and the folder name leaves out the
  label. An "Appendix A …" part has an empty label and isn't numbered.
- **Learning objectives** in a part's first chapter become the section's `learning_objectives`, unless the part's
  own text already has them.
- **A long title gets a shorter menu label** (Open Publishing Space only): over 35 characters, `shortMenuLabel()`
  tries the part before a subtitle, then the title without its edition, then up to its first acronym in brackets.
  The page keeps its full title.
- **Page folder names** come from page titles, up to 50 characters; a repeated title gets `-2`, `-3`.

### The pages

- **Headings:** a chapter with its own level-1 headings has every heading moved down one level, so the page's title
  is its only level-1 heading. A heading that's all bold loses the bold.
- **Text boxes** become shortcodes, in this order: blockquotes of three or more paragraphs become `[excerpt]`;
  Learning Objectives boxes, and boxes that open with a "Learning Outcomes" or "Learning Objectives" heading, become
  `[objectives]`; Exercises boxes become `[exercise]` only when they hold an H5P activity (otherwise just their heading
  and text); every other box becomes `[announcement]`, retagged `[example]` when it starts "In Practice",
  `[reflection]` for "Questions to Consider" and `[references]` for a References heading. In Standard Markdown they
  are GitHub-style alerts (`> [!TIP]`, `> [!IMPORTANT]`).
- **H5P activities** are links to the book by default. With Embed H5P, they become `[h5p url="…"]` (or an iframe with
  H5P's resizer script in Standard Markdown), and the notes list each embed address to check. An H5P activity in a
  list goes after the list.
- **Videos:** YouTube becomes `[youtube]…[/youtube]` (YouTube's own iframe in Standard Markdown); other fetched embeds
  become an iframe. One that couldn't be fetched becomes "Embedded content: <title> (on the original Pressbooks
  page)".
- **Images** stay at their Pressbooks addresses by default. With images downloaded, each goes in its page's folder
  (up to 20 MB each), and captioned images always become a Markdown image with an italic caption, because Grav
  doesn't adjust image addresses inside HTML `<figure>`. Empty alt text is filled from the caption (in that
  Markdown form), or else from the image's file name.
- **Tables:** a one-row table used only as a frame around another table is taken away. Paragraphs, line breaks and
  list items inside a cell become `<br>` lines, and columns empty in every row are removed.
- **Glossary** (not in Standard Markdown): terms are read from bold-led paragraphs, a definition list, or a heading
  with its definition in the next paragraph. A References heading after the terms ends them. Marked terms in the
  text that match a Glossary term (also as a plural, without "The", without a bracketed part, or with spaces for
  hyphens) become `[term]`; similar ones are listed in the notes to check. Terms inside a link, heading or box title
  stay plain text.
- **Links:** links between the book's pages get the converted page's address. When the anchor isn't in the book,
  the link's `data-url` can still find the page; otherwise the link becomes plain text. Small "opens in a new tab"
  and "downloads a document" icons are removed, and a link that opened in a new tab gets ` ↗`.
- **Clean-up:** Windows-1252 entities (such as `&#150;`) become the right characters, links escaped more than once
  (`&amp;amp;`) are mended, and bibliography "Return to Chapter N" backlinks are taken out.

### Conversion notes

Every zip has a `conversion-notes.txt`: the book's details and counts, next steps for its destination, the settings
used, warnings and errors, the Glossary and caption counts, what was fetched from Pressbooks, TablePress tables to add
by hand, and H5P embeds to check. When changing what a conversion does, say so there too.

### The preview

`preview.php` returns up to five pages, one from each section (Front and Back Matter left out), at least 500
characters long, preferring one with an image. Downloaded images up to 2 MB come as `data:` addresses. In the page,
marked draws the Markdown, and `index.html` turns the shortcodes and Standard Markdown alerts into simple callouts. The
preview never embeds H5P activities.

### Limits

Books can be up to 50 MB: the page checks that first, then `convert.php` and `preview.php`. `convert.php` also checks
that the file is `.html` or `.xhtml` and really HTML or text. It allows itself 120 seconds and 256 MB of memory, within
`.user.ini`'s larger limits. The page knows the download has started from a `download_ready` cookie, which
`convert.php` sets just before sending the zip.

## Conventions

### Code

- Keep code readable for junior and intermediate developers: plain steps, clear names, brief comments – plain
  if/else steps, no `??`, arrow functions or template literals in JavaScript.
- Keep PHP in that style too: `if (isset(…))` rather than `??`, and a small named function for each step.
- The page's own styles stay in its `<style>` block.
- After changing what the converter writes, run `php tests/check.php`, look at the differences, and save the new
  output with `--update` only when every change is meant.

### Words

- Use en dashes (–), never em dashes, in anything people read. Say "web server", never a bare "server".
- Word things positively: say what people get, not what they're spared.
- List Docsify before Grav, and free projects (Open Publishing Space) before Grav Premium Helios (Helios Open Reader).

### The look

Pressbooks Converter belongs to the [Docsify and Grav Site Tools](https://tools.hibbittsdesign.org/) family, with
Docsify Site Starter, the Common Cartridge Converter and the Grav Docsify Bridge: the same family bar at the top of
the header, type and card styles from `shared.css` and `tools.css`. Docsify things are green, Grav things purple,
the Bridge blue. This converter is a Grav tool, so it's purple: its favicon is the open book from its card on the
tools page, in white on purple (#6a5691), and the Tailwind colour names `blue`, `slate` and `amber` are remapped to
that purple at the top of `index.html`.
