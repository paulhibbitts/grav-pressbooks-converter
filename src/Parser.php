<?php
namespace PB;

class Parser
{
    public string $bookTitle      = '';
    public string $bookSubtitle   = '';
    public string $bookAbout      = '';
    public array  $bookAuthors    = [];
    public string $bookYear       = '';
    public string $bookLicenseRaw = '';
    public string $bookLicense    = '';
    public string $bookLicenseUrl = '';
    public string $bookCoverUrl   = '';
    public string $bookUrl        = '';
    public string $bookSlug       = '';

    // Each entry: ['id' => string, 'title' => string, 'html' => string]
    public array $frontMatters = [];
    public array $backMatters  = [];

    // Each entry: ['id' => string, 'title' => string, 'html' => string, 'chapters' => [...]]
    // chapters entries: ['id' => string, 'title' => string, 'html' => string]
    public array $parts = [];

    // div_id => '/section-N/slug' (or '/section-N' for parts)
    public array $linkMap = [];

    public array $warnings = [];

    private \DOMDocument $dom;
    private \DOMXPath    $xpath;

    private static array $licenseMap = [
        'cc-by'       => ['CC BY 4.0',       'https://creativecommons.org/licenses/by/4.0/'],
        'cc-by-sa'    => ['CC BY-SA 4.0',    'https://creativecommons.org/licenses/by-sa/4.0/'],
        'cc-by-nc'    => ['CC BY-NC 4.0',    'https://creativecommons.org/licenses/by-nc/4.0/'],
        'cc-by-nc-sa' => ['CC BY-NC-SA 4.0', 'https://creativecommons.org/licenses/by-nc-sa/4.0/'],
        'cc-by-nd'    => ['CC BY-ND 4.0',    'https://creativecommons.org/licenses/by-nd/4.0/'],
        'cc-by-nc-nd' => ['CC BY-NC-ND 4.0', 'https://creativecommons.org/licenses/by-nc-nd/4.0/'],
    ];

    public function __construct(string $html)
    {
        $this->dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $this->dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $this->xpath = new \DOMXPath($this->dom);

        $this->extractMeta();
        $this->computeBookSlug();
        $this->extractStructure();
        $this->buildLinkMap();
    }

    public function isValid(): bool
    {
        return !empty($this->frontMatters)
            || !empty($this->parts)
            || !empty($this->backMatters);
    }

    // Returns XPath predicate for class containment
    private function xc(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' $class ')";
    }

    private function extractMeta(): void
    {
        $meta = [];
        foreach ($this->xpath->query('//meta[@name]') as $m) {
            $name    = $m->getAttribute('name');
            $content = $m->getAttribute('content');
            if ($name === 'pb-authors') {
                $this->bookAuthors[] = $content;
            } else {
                $meta[$name] = $content;
            }
        }

        $this->bookTitle      = $this->metaValue($meta, 'pb-title');
        $this->bookSubtitle   = $this->metaValue($meta, 'pb-subtitle');
        $this->bookAbout      = $this->metaValue($meta, 'pb-about-50');
        $this->bookYear       = $this->metaValue($meta, 'pb-copyright-year');
        $this->bookLicenseRaw = $this->metaValue($meta, 'pb-book-license');
        $this->bookCoverUrl   = $this->metaValue($meta, 'pb-cover-image');

        // Derive book base URL from cover image path (e.g. https://host/bookslug/wp-content/...)
        if ($this->bookCoverUrl) {
            $parsed = parse_url($this->bookCoverUrl);
            if (!empty($parsed['scheme']) && !empty($parsed['host']) && !empty($parsed['path'])) {
                $wpPos = strpos($parsed['path'], '/wp-content/');
                if ($wpPos !== false) {
                    $this->bookUrl = $parsed['scheme'] . '://' . $parsed['host'] . substr($parsed['path'], 0, $wpPos + 1);
                } else {
                    // Multisite hosts store uploads under /app/uploads/ — derive slug from internal links instead
                    $host = $parsed['scheme'] . '://' . $parsed['host'];
                    $slugCounts = [];
                    foreach ($this->xpath->query('//a[@href]') as $a) {
                        $href = $a->getAttribute('href');
                        if (str_starts_with($href, $host . '/')) {
                            $slug = explode('/', ltrim(parse_url($href, PHP_URL_PATH), '/'))[0];
                            if ($slug && !in_array($slug, ['app', 'wp-content', 'wp-admin', 'wp-json'], true)) {
                                if (!isset($slugCounts[$slug])) {
                                    $slugCounts[$slug] = 0;
                                }
                                $slugCounts[$slug]++;
                            }
                        }
                    }
                    if ($slugCounts) {
                        arsort($slugCounts);
                        $this->bookUrl = $host . '/' . array_key_first($slugCounts) . '/';
                    }
                }
            }
        }

        if (!$this->bookTitle) {
            $this->warnings[] = 'no book title found in metadata – using "Publication"';
            $this->bookTitle  = 'Publication';
        }
        if (empty($this->bookAuthors)) {
            $this->warnings[] = 'no authors found in metadata – attribution block will be omitted';
        }
        if (!$this->bookLicenseRaw) {
            $this->warnings[] = 'no license found in metadata – license fields will be omitted';
        } elseif (!isset(self::$licenseMap[$this->bookLicenseRaw])) {
            $raw = $this->bookLicenseRaw;
            $this->warnings[] = "unknown license code \"$raw\" – license fields will be omitted";
        } else {
            $license              = self::$licenseMap[$this->bookLicenseRaw];
            $this->bookLicense    = $license[0];
            $this->bookLicenseUrl = $license[1];
        }
    }

    // A <meta> value read in extractMeta(), or '' when the book doesn't have it
    private function metaValue(array $meta, string $name): string
    {
        if (isset($meta[$name])) {
            return $meta[$name];
        }
        return '';
    }

    private function computeBookSlug(): void
    {
        $slug = Helpers::slugify($this->bookTitle) ?: 'book';

        // Cap to 3 word segments for a readable URL, same as the Common Cartridge
        // Converter's course slugs.
        $words = explode('-', $slug);
        if (count($words) > 3) {
            $slug = implode('-', array_slice($words, 0, 3));
        }

        // Helios skeleton's version_pattern requires slugs to end with a digit
        // (multi-publication mode treats each book as a "version," same as
        // multi-course mode does for courses).
        if (!preg_match('/\d$/', $slug)) {
            $slug .= '-' . date('Y');
        }
        $this->bookSlug = $slug;
    }

    // A page's content, with its footnotes added when they sit outside that content (as in front and
    // back matter, where Pressbooks puts the footnotes after the page's text), so they aren't left out
    private function htmlWithFootnotes(\DOMNode $page, \DOMNode $content): string
    {
        $html         = $this->dom->saveHTML($content);
        $footnotesDiv = $this->xpath->query(".//*[{$this->xc('footnotes')}]", $page)->item(0);
        if ($footnotesDiv && $this->xpath->query(".//*[{$this->xc('footnotes')}]", $content)->length === 0) {
            $html .= $this->dom->saveHTML($footnotesDiv);
        }
        return $html;
    }

    private function extractStructure(): void
    {
        // Build document order map (all divs with id)
        $divOrder = [];
        $i        = 0;
        foreach ($this->xpath->query('//div[@id]') as $div) {
            $divOrder[$div->getAttribute('id')] = $i++;
        }

        // Build title lookup from TOC navigation (covers part-wrapper books without part-title elements)
        $tocTitles = [];
        foreach ($this->xpath->query("//li[{$this->xc('part')}]/a[@href]") as $a) {
            $href = ltrim($a->getAttribute('href'), '#');
            $tocTitles[$href]              = html_entity_decode(trim($a->textContent), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $tocTitles[$href . '-wrapper'] = $tocTitles[$href]; // part-wrapper id variant
        }

        // Collect and sort parts by document order
        // Match 'part' divs always; match 'part-wrapper' only when no inner 'part' child exists (UDL-style books)
        $rawParts = [];
        foreach ($this->xpath->query("//div[@id and ({$this->xc('part')} or ({$this->xc('part-wrapper')} and not(div[{$this->xc('part')}])))]") as $node) {
            $rawParts[] = $node;
        }
        $rawParts = $this->sortByDivOrder($rawParts, $divOrder);

        // Map chapters to their nearest preceding part. A chapter before any part is in Pressbooks' hidden
        // "Main Body" part (a book without parts shows its chapters on their own), so it becomes a section itself.
        $partChapters = [];
        foreach ($rawParts as $part) {
            $partChapters[$part->getAttribute('id')] = [];
        }
        $chaptersOnTheirOwn = [];
        foreach ($this->xpath->query("//div[{$this->xc('chapter')} and @id]") as $ch) {
            $chPos    = $this->divPosition($divOrder, $ch);
            $parentId = null;
            foreach ($rawParts as $part) {
                if ($this->divPosition($divOrder, $part) < $chPos) {
                    $parentId = $part->getAttribute('id');
                }
            }
            if ($parentId !== null) {
                $partChapters[$parentId][] = $ch;
            } else {
                $chaptersOnTheirOwn[] = $ch;
            }
        }

        // Serialize front matter
        foreach ($this->xpath->query("//div[{$this->xc('front-matter')} and @id]") as $node) {
            $titleNode = $this->xpath->query(".//*[{$this->xc('front-matter-title')}]", $node)->item(0);
            $title     = $this->trimmedTextOr($titleNode, 'Front Matter');
            $this->cleanTitleWrap($node);
            $ugc = $this->firstMatchOr(".//*[{$this->xc('front-matter-ugc')}]", $node);
            $this->frontMatters[] = [
                'id'    => $node->getAttribute('id'),
                'title' => $title,
                'html'  => $this->htmlWithFootnotes($node, $ugc),
            ];
        }

        // Serialize the chapters on their own, each as a part (a section) with the chapter's text and no pages
        foreach ($chaptersOnTheirOwn as $ch) {
            $chTitleNode = $this->xpath->query(".//*[{$this->xc('chapter-title')}]", $ch)->item(0);
            $chTitle     = $this->trimmedTextOr($chTitleNode, 'Chapter');
            $this->cleanTitleWrap($ch);
            $ugc          = $this->firstMatchOr(".//*[{$this->xc('chapter-ugc')}]", $ch);
            $footnotesDiv = $this->xpath->query(".//*[{$this->xc('footnotes')}]", $ch)->item(0);
            $this->parts[] = [
                'id'       => $ch->getAttribute('id'),
                'title'    => $chTitle,
                'html'     => $this->dom->saveHTML($ugc) . $this->htmlOrEmpty($footnotesDiv),
                'chapters' => [],
            ];
        }

        // Serialize parts and their chapters
        foreach ($rawParts as $part) {
            $id        = $part->getAttribute('id');
            $titleNode = $this->xpath->query(".//*[{$this->xc('part-title')}]", $part)->item(0);
            if ($titleNode) {
                $title = trim($titleNode->textContent);
            } elseif (isset($tocTitles[$id])) {
                $title = $tocTitles[$id];
            } else {
                // Last resort: derive title from id slug
                $slug  = preg_replace('/^part-|-wrapper$/', '', $id);
                $title = ucwords(str_replace('-', ' ', $slug));
            }

            $partUgc  = $this->xpath->query(
                ".//*[{$this->xc('ugc')} and {$this->xc('part-ugc')}]", $part
            )->item(0);
            if ($partUgc) {
                foreach (iterator_to_array($this->xpath->query(".//*[{$this->xc('media-attributions')}]", $partUgc)) as $el) {
                    $el->parentNode->removeChild($el);
                }
            }

            $chapters = [];
            foreach ($partChapters[$id] as $ch) {
                $chTitleNode = $this->xpath->query(".//*[{$this->xc('chapter-title')}]", $ch)->item(0);
                $chTitle     = $this->trimmedTextOr($chTitleNode, 'Page');
                $this->cleanTitleWrap($ch);
                $ugc          = $this->firstMatchOr(".//*[{$this->xc('chapter-ugc')}]", $ch);
                $footnotesDiv = $this->xpath->query(".//*[{$this->xc('footnotes')}]", $ch)->item(0);
                $chHtml       = $this->dom->saveHTML($ugc)
                              . $this->htmlOrEmpty($footnotesDiv);
                $chapters[] = [
                    'id'    => $ch->getAttribute('id'),
                    'title' => $chTitle,
                    'html'  => $chHtml,
                ];
            }

            $this->parts[] = [
                'id'       => $id,
                'title'    => $title,
                'html'     => $this->htmlOrEmpty($partUgc),
                'chapters' => $chapters,
            ];
        }

        // Serialize back matter
        foreach ($this->xpath->query("//div[{$this->xc('back-matter')} and @id]") as $node) {
            $titleNode = $this->xpath->query(".//*[{$this->xc('back-matter-title')}]", $node)->item(0);
            $title     = $this->trimmedTextOr($titleNode, 'Appendix');
            $this->cleanTitleWrap($node);
            $ugc = $this->firstMatchOr(".//*[{$this->xc('back-matter-ugc')}]", $node);
            $this->backMatters[] = [
                'id'    => $node->getAttribute('id'),
                'title' => $title,
                'html'  => $this->htmlWithFootnotes($node, $ugc),
            ];
        }

        // The book's copyright page, as the last page of its back matter (out of the reading path): how to credit
        // the book, a citation, and credits for parts under other licences, such as the cover
        $copyright = $this->copyrightPage();
        if ($copyright !== null) {
            $this->backMatters[] = $copyright;
        }
    }

    // Pressbooks' copyright page (its id is "copyright-page"), without the licence icon (the licence is written out
    // beside it). Returns null when there isn't one, or when it only has the licence sentence every page's footer
    // already shows.
    private function copyrightPage(): ?array
    {
        $page = $this->xpath->query("//div[@id='copyright-page']")->item(0);
        if ($page === null) {
            return null;
        }
        $ugc = $this->firstMatchOr(".//*[{$this->xc('ugc')}]", $page);

        // anything beyond the licence? The page is only worth adding when it says more, such as how to credit the
        // book, a citation or credits for its cover – not when its only other text is the licence again, in one
        // "… is licensed under …" sentence
        $extraBlocks = [];
        foreach ($ugc->childNodes as $child) {
            if ($child instanceof \DOMElement && str_contains(' ' . $child->getAttribute('class') . ' ', ' license-attribution ')) {
                continue;
            }
            if (trim($child->textContent) !== '') {
                $extraBlocks[] = trim($child->textContent);
            }
        }
        if (count($extraBlocks) === 0) {
            return null;
        }
        if (count($extraBlocks) === 1 && preg_match('/\bis licensed under\b/i', $extraBlocks[0])) {
            return null;
        }

        // its boxes hold text to copy (how to credit the book, a citation, the cover's credit), so they become plain
        // quotes rather than the announcement boxes other Pressbooks text boxes become
        foreach (iterator_to_array($this->xpath->query(".//div[{$this->xc('textbox')}]", $ugc)) as $box) {
            $quote     = $this->dom->createElement('blockquote');
            $paragraph = $this->dom->createElement('p');
            while ($box->firstChild !== null) {
                $paragraph->appendChild($box->firstChild);
            }
            $quote->appendChild($paragraph);
            $box->parentNode->replaceChild($quote, $box);
        }

        foreach (iterator_to_array($this->xpath->query(".//*[{$this->xc('license-attribution')}]//img", $ugc)) as $icon) {
            $paragraph = $icon->parentNode;
            $paragraph->removeChild($icon);
            if (trim($paragraph->textContent) === '' && $paragraph->parentNode !== null) {
                $paragraph->parentNode->removeChild($paragraph);
            }
        }
        return [
            'id'    => 'copyright-page',
            'title' => 'Copyright',
            'html'  => $this->dom->saveHTML($ugc),
        ];
    }

    // The first node matching $query inside $context, or $context itself when nothing matches
    private function firstMatchOr(string $query, \DOMNode $context): \DOMNode
    {
        $found = $this->xpath->query($query, $context)->item(0);
        if ($found === null) {
            return $context;
        }
        return $found;
    }

    private function trimmedTextOr(?\DOMNode $node, string $default): string
    {
        if ($node === null) {
            return $default;
        }
        return trim($node->textContent);
    }

    private function htmlOrEmpty(?\DOMNode $node): string
    {
        if ($node === null) {
            return '';
        }
        return $this->dom->saveHTML($node);
    }

    // A div's place in the document (0 when its id isn't in $divOrder)
    private function divPosition(array $divOrder, \DOMElement $div): int
    {
        $id = $div->getAttribute('id');
        if (isset($divOrder[$id])) {
            return $divOrder[$id];
        }
        return 0;
    }

    // $divs in document order (a stable sort, so divs at the same position keep their order)
    private function sortByDivOrder(array $divs, array $divOrder): array
    {
        $positions = [];
        foreach ($divs as $index => $div) {
            $positions[$index] = $this->divPosition($divOrder, $div);
        }
        asort($positions);

        $sorted = [];
        foreach (array_keys($positions) as $index) {
            $sorted[] = $divs[$index];
        }
        return $sorted;
    }

    private function cleanTitleWrap(\DOMNode $node): void
    {
        foreach ([
            'front-matter-title-wrap', 'chapter-title-wrap', 'part-title-wrap',
            'front-matter-number', 'chapter-number', 'part-number',
        ] as $cls) {
            foreach (iterator_to_array($this->xpath->query(".//*[{$this->xc($cls)}]", $node)) as $el) {
                $el->parentNode->removeChild($el);
            }
        }
    }

    private function buildLinkMap(): void
    {
        $sec = 1;
        foreach ($this->frontMatters as $fm) {
            if ($fm['id']) {
                $this->linkMap[$fm['id']] = '/section-' . $sec . '/' . Helpers::slugify($fm['title']);
            }
        }
        foreach ($this->parts as $part) {
            $sec++;
            if ($part['id']) {
                $this->linkMap[$part['id']] = '/section-' . $sec;
            }
            foreach ($part['chapters'] as $ch) {
                if ($ch['id']) {
                    $this->linkMap[$ch['id']] = '/section-' . $sec . '/' . Helpers::slugify($ch['title']);
                }
            }
        }
        $sec++;
        foreach ($this->backMatters as $bm) {
            if ($bm['id']) {
                $this->linkMap[$bm['id']] = '/section-' . $sec . '/' . Helpers::slugify($bm['title']);
            }
        }
    }
}
