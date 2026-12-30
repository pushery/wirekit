/**
 * Reading meta — how long the article takes, and how much of it is left.
 *
 * A factory rather than an inline `x-data`, because the estimate needs what Alpine's
 * CSP build does not parse inline (method shorthand, arrow callbacks, spread,
 * multi-statement bodies): inline, under a strict Content-Security-Policy the
 * estimate would stay the static "~0" the markup ships.
 *
 * Two pieces of the estimate are heuristics rather than arithmetic, and both are
 * deliberate:
 *
 *   Code is not read at the speed of prose, and mostly is not read at all, so
 *   `<pre>`, `<code>`, figures and images are stripped before counting. The
 *   clone is what makes that safe — removing them from the live page would
 *   damage the article.
 *
 *   Whitespace tokenization badly under-counts CJK, which has no spaces between
 *   logographic characters. Above a 40% ideograph ratio the count switches to
 *   characters and is scaled back to word-equivalents at the wpm baseline, so
 *   everything downstream keeps working in one unit.
 *
 * Lifecycle resources held on `this`:
 *   - _scrollHandler (scroll + resize listener) — removed in destroy(). Only
 *     registered when something actually depends on scroll position.
 *   - _articleChanges (a MutationObserver on the article) and _refreshRaf (the
 *     frame it schedules) — disconnected and canceled in destroy(), and
 *     null-guarded in the callback and in the frame.
 *
 * @param {Object} config
 * @param {string} config.target             selector of the article to measure
 * @param {number} config.wpm                words per minute for the estimate
 * @param {number} config.cjkCpm             characters per minute for CJK text
 * @param {boolean} config.showRemaining     track how much is left below the fold
 * @param {boolean} config.perParagraph      annotate paragraphs with time-from-here
 * @param {number} config.paragraphMinWords  shortest paragraph worth annotating
 * @param {string} config.paragraphTemplate  annotation copy, with an {n} placeholder
 */
/** The class of the spans this component puts into the article. */
const ANNOTATION = 'wk-reading-meta-paragraph';

/** Whether a mutation happened inside one of this component's spans: its label, written on scroll. */
function insideAnAnnotation(record) {
    const target = record.target?.nodeType === 1 ? record.target : record.target?.parentElement;

    return Boolean(target?.closest?.(`.${ANNOTATION}`));
}

export default function wirekitReadingMeta(config = {}) {
    return {
        totalMinutes: 0,
        remainingMinutes: 0,
        wordCount: 0,

        _target: config.target || '',
        _wpm: Number(config.wpm ?? 200),
        _cjkCpm: Number(config.cjkCpm ?? 500),
        _showRemaining: Boolean(config.showRemaining),
        _perParagraph: Boolean(config.perParagraph),
        _paragraphMinWords: Number(config.paragraphMinWords || 0),
        _paragraphTemplate: config.paragraphTemplate || '',

        _scrollHandler: null,
        _ticking: false,
        _articleChanges: null,
        _refreshRaf: 0,

        // [{ el, paragraph, wordCount }] — populated in perParagraph mode.
        _paragraphData: [],

        init() {
            const el = document.querySelector(this._target);

            if (! el) {
                return;
            }

            this.wordCount = this.countWords(el);
            this.totalMinutes = Math.max(1, Math.ceil(this.wordCount / this._wpm));
            this.remainingMinutes = this.totalMinutes;

            if (this._perParagraph) {
                this._injectParagraphAnnotations(el);
            }

            this._followTheArticle(el);

            // Only listen when something depends on scroll position. A static
            // estimate costs no listener at all.
            if (this._showRemaining || this._perParagraph) {
                this._scrollHandler = () => this._onScroll();
                window.addEventListener('scroll', this._scrollHandler, { passive: true });
                window.addEventListener('resize', this._scrollHandler, { passive: true });
                this._onScroll();
            }
        },

        destroy() {
            if (this._scrollHandler) {
                window.removeEventListener('scroll', this._scrollHandler);
                window.removeEventListener('resize', this._scrollHandler);
                this._scrollHandler = null;
            }

            if (this._articleChanges) {
                this._articleChanges.disconnect();
                this._articleChanges = null;
            }

            if (this._refreshRaf) {
                cancelAnimationFrame(this._refreshRaf);
                this._refreshRaf = 0;
            }

            // The annotations go into somebody ELSE's article, so nothing else can clean
            // them up. Left behind, a Livewire morph re-runs init and injects a second set
            // beside the first — and the counts on the orphans are frozen at whatever they
            // were when their component died.
            this._removeParagraphAnnotations();
        },

        /**
         * Take the injected spans back out of the article.
         *
         * This component writes into a subtree it does not own — the article is the
         * developer's, and the annotations are ours. That makes removal our job in a way it
         * would not be for markup inside the component's own root, which Alpine tears down
         * with the element. Nothing here is reference-counted: `_paragraphData` is the
         * complete record of what was inserted, so it is also the complete record of what to
         * remove.
         */
        _removeParagraphAnnotations() {
            this._paragraphData.forEach(({ el }) => el?.remove?.());
            this._paragraphData = [];
        },

        /**
         * Count again, and annotate again, when the article changes under the estimate, at most
         * once a frame, as the spine and the table of contents collect their headings again.
         *
         * A Livewire update that renders the article takes off the annotations this component
         * put into it, since the server's markup does not carry them, and one that changes a
         * paragraph changes the count. The annotations going in are changes as well, which is
         * why the frame decides by what it finds rather than by what changed: once every
         * annotation is in place and the count holds, it does nothing. The label a scroll writes
         * into an annotation is not a reason to look.
         */
        _followTheArticle(el) {
            if (typeof MutationObserver !== 'function') {
                return;
            }

            this._articleChanges = new MutationObserver((records) => {
                // A change the browser queued before destroy() can arrive after it.
                if (! this._articleChanges || this._refreshRaf || records.every(insideAnAnnotation)) {
                    return;
                }

                this._refreshRaf = requestAnimationFrame(() => {
                    this._refreshRaf = 0;

                    if (this._articleChanges) {
                        this._refresh();
                    }
                });
            });
            this._articleChanges.observe(el, { childList: true, subtree: true, characterData: true });
        },

        _refresh() {
            const el = document.querySelector(this._target);

            if (! el) {
                return;
            }

            const words = this.countWords(el);
            const counted = words !== this.wordCount;
            const annotationGone = this._paragraphData.some(({ el: annotation }) => ! annotation.isConnected);

            if (counted) {
                this.wordCount = words;
                this.totalMinutes = Math.max(1, Math.ceil(words / this._wpm));
            }

            if (this._perParagraph && (counted || annotationGone)) {
                this._injectParagraphAnnotations(el);
            }

            if (counted && this._showRemaining) {
                this.remainingMinutes = this._minutesBelowTheFold(el);
            }
        },

        /**
         * Words in an article, with the parts nobody reads at prose speed taken
         * out first.
         *
         * The clone matters: these nodes are removed to count them out, and
         * doing that to the live element would delete the article's code blocks.
         */
        countWords(el) {
            const clone = el.cloneNode(true);

            // The annotations as well: they are this component's words, not the article's.
            clone.querySelectorAll(`pre, code, figure, figcaption, img, picture, svg, [data-language], .${ANNOTATION}`)
                .forEach((n) => n.remove());

            const text = (clone.textContent || '').trim();

            // See the header: whitespace tokenization under-counts CJK badly.
            const cjkChars = (text.match(/[一-鿿぀-ヿ가-힯]/g) || []).length;

            if (text.length > 0 && cjkChars / text.length > 0.4) {
                // Scaled to word-equivalents at the wpm baseline, so the
                // downstream ceil(wordCount / wpm) still means minutes.
                return Math.ceil(cjkChars * (this._wpm / this._cjkCpm));
            }

            return text.split(/\s+/).filter((w) => w.length > 0).length;
        },

        _onScroll() {
            if (this._ticking) {
                return;
            }

            requestAnimationFrame(() => {
                const el = document.querySelector(this._target);

                if (! el) {
                    this._ticking = false;

                    return;
                }

                if (this._showRemaining) {
                    this.remainingMinutes = this._minutesBelowTheFold(el);
                }

                if (this._perParagraph) {
                    this._updateParagraphLabels();
                }

                this._ticking = false;
            });

            this._ticking = true;
        },

        /** What is left is the slice still below the bottom edge of the viewport. */
        _minutesBelowTheFold(el) {
            const rect = el.getBoundingClientRect();
            const elTop = rect.top + window.scrollY;
            const elBottom = elTop + el.scrollHeight;
            const viewportBottom = window.scrollY + window.innerHeight;

            const remainingFraction = Math.max(0, Math.min(1, (elBottom - viewportBottom) / el.scrollHeight));

            return Math.max(0, Math.ceil(this.wordCount * remainingFraction / this._wpm));
        },

        /**
         * Put a "N minutes from here" marker before every paragraph long enough
         * to be worth one.
         */
        _injectParagraphAnnotations(root) {
            // Idempotent. A morph, a re-init or a second call for any reason would otherwise
            // add a second annotation above every paragraph, and the reader would see two
            // "4 min remaining" labels stacked with different numbers on them.
            this._removeParagraphAnnotations();

            root.querySelectorAll('p').forEach((p) => {
                const text = (p.textContent || '').trim();
                const words = text.split(/\s+/).filter((w) => w.length > 0).length;

                if (words < this._paragraphMinWords) {
                    return;
                }

                const annotation = document.createElement('span');
                annotation.className = ANNOTATION;
                annotation.setAttribute('aria-hidden', 'true');
                annotation.dataset.minutes = '';

                p.parentNode?.insertBefore(annotation, p);
                this._paragraphData.push({ el: annotation, paragraph: p, wordCount: words });
            });

            this._updateParagraphLabels();
        },

        /**
         * Each annotation says how long is left from there, so the counts are
         * accumulated from the end backwards. Annotations above the reading
         * position are hidden rather than removed — the reader may scroll back —
         * and hidden where they stand: an annotation is a row of the article, and
         * one taken out of the flow would move the text under it up by that row
         * as its paragraph passed the line, in the part of the page the reader sees.
         */
        _updateParagraphLabels() {
            const scrollY = window.scrollY;
            const viewportTop = scrollY + 80; // header offset

            const wordsFromHere = new Map();
            let cumulative = 0;

            for (let i = this._paragraphData.length - 1; i >= 0; i--) {
                const item = this._paragraphData[i];
                cumulative += item.wordCount;
                wordsFromHere.set(item, cumulative);
            }

            // Every position is read before any annotation is written. A read after a write lays the
            // page out again, and this runs in every frame while the reader scrolls, so the page is
            // laid out once a frame rather than once for each paragraph.
            const tops = this._paragraphData.map((item) => item.paragraph.getBoundingClientRect().top + scrollY);

            // An annotation is written only where it changes: most frames of a scroll change none.
            this._paragraphData.forEach((item, i) => {
                const behind = tops[i] < viewportTop;
                const visibility = behind ? 'hidden' : '';
                if (item.el.style.visibility !== visibility) {
                    item.el.style.visibility = visibility;
                }
                if (behind) {
                    return;
                }

                const minutes = String(Math.max(1, Math.ceil(wordsFromHere.get(item) / this._wpm)));
                if (item.el.dataset.minutes !== minutes) {
                    item.el.dataset.minutes = minutes;
                    item.el.textContent = this._paragraphTemplate.replace('{n}', minutes);
                }
            });
        },
    };
}
