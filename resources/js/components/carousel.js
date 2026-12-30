/**
 * WireKit Carousel Alpine Component.
 *
 * A native scroll-snap carousel: the browser owns the scrolling, the snapping and
 * the momentum, and this component observes the result rather than driving it.
 *
 * Why observe rather than drive: translating the track by `-current * 100%` means
 * one slide per view by construction and no touch swipe beyond what the transform
 * allows. A snap track gets swipe,
 * momentum and multi-per-view from the platform for free — but only if the
 * component treats scroll position as the source of truth instead of trying to
 * own it. Fighting the scroller (writing scrollLeft on every frame) is what makes
 * these components feel broken on a phone.
 *
 * @see https://www.w3.org/WAI/ARIA/apg/patterns/carousel/
 */
import { focusClicked } from '../utils/focus-clicked.js';
import { prefersReducedMotion, scrollBehavior, watchReducedMotion } from '../utils/motion.js';
import { pauseWhileHidden } from '../utils/page-visibility.js';
import { intervalDelay } from '../utils/timer-delay.js';
export default function wirekitCarousel(config = {}) {
    return {
        // Handles set while the component runs, declared so that they are its own: Alpine stores a
        // property no scope declares on the outermost scope around the component.
        _visibility: null,

        current: 0,
        total: 0,
        autoplay: config.autoplay || false,
        playing: false,
        interval: config.interval ?? 5000,
        loop: config.loop !== false,
        vertical: config.vertical || false,
        _timer: null,
        _hoverPaused: false,
        // What holds the rotation still, by reason: see `pauseOnHover()`.
        _holds: {},
        _observer: null,
        _slides: [],
        _unwatchMotion: null,
        // Was the rotation stopped by the motion preference rather than by the reader?
        // Only that case may be handed back when the preference is withdrawn — a reader
        // who pressed pause did not ask for it to resume behind their back.
        _motionPaused: false,

        init() {
            // Only this carousel's slides: one standing in a slide has slides of its own, which are
            // descendants here as well and would count among these, dots and End included.
            this._slides = Array.from(this.$el.querySelectorAll('[data-wk-carousel-slide]'))
                .filter((slide) => (slide.closest?.('[data-wk-carousel]') ?? this.$el) === this.$el);
            this.total = this._slides.length;

            this._watchSlides();
            this._watchVisibility();

            // Autoplay is motion the reader did not ask for, so it must not start
            // for someone who asked for less of it. This is a real runtime check,
            // not a CSS media query: the timer lives in JS, and a CSS-only guard
            // would leave it running invisibly.
            if (this.autoplay && this.total > 1) {
                if (this._prefersReducedMotion()) {
                    this._motionPaused = true;
                } else {
                    this.play();
                }
            }

            // That decision is made once, and the preference can change while the page is
            // open — both the OS setting and the application's own attribute, which is what
            // a user flipping a preferences toggle without a reload does. So it is watched:
            // a reader who asks for less motion mid-session gets the autoplay stopped, and one
            // who withdraws the request gets it back without a reload.
            //
            // Every other reducedMotion read in the catalog happens at the moment of use
            // and therefore picks a change up naturally. This one and stat-animate's are
            // the two that do not.
            //
            // It stops the rotation through pause(), not through _stopTimer(). Clearing
            // the timer alone leaves `playing` true, and `playing` is the whole state the
            // rest of the component reads: the control keeps saying "Pause carousel" while
            // nothing moves, and resumeFromHover() and _restartTimer() are both free to
            // start the interval again the moment a pointer leaves the box or an arrow is
            // pressed — putting back exactly the motion the reader had just asked to stop.
            this._unwatchMotion = watchReducedMotion((reduced) => {
                if (reduced) {
                    this._motionPaused = this._motionPaused || this.playing;
                    this.pause();
                } else if (this._motionPaused && this.autoplay && this.total > 1) {
                    this._motionPaused = false;
                    this.play();
                }
            });
        },

        destroy() {
            this._stopTimer();
            this._visibility?.stop();
            this._visibility = null;

            // Disconnect explicitly. An observer that outlives its element keeps
            // firing into a dead Alpine scope, and the callback then reads
            // properties off nothing — the null-callback class this codebase has
            // been bitten by before.
            if (this._observer) {
                this._observer.disconnect();
                this._observer = null;
            }

            // The watcher holds a media-query listener and a MutationObserver on <html>,
            // both of which outlive the element otherwise.
            this._unwatchMotion?.();
            this._unwatchMotion = null;

            this._slides = [];
        },

        /**
         * Track which slide is showing by watching the scroller, so `current`
         * stays right no matter how the scroll happened — a button, a keyboard,
         * a trackpad, or a thumb flick we never hear about.
         */
        _watchSlides() {
            const viewport = this.$refs.viewport;

            if (!viewport || typeof IntersectionObserver === 'undefined') {
                return;
            }

            this._observer = new IntersectionObserver(
                (entries) => {
                    // Guard the post-destroy fire. IntersectionObserver delivers
                    // its callbacks from a queue, so a batch recorded before
                    // destroy() disconnected us can still arrive afterwards and
                    // write into a scope Alpine has already torn down. Today the
                    // emptied _slides list happens to make that a no-op, which is
                    // exactly the kind of accident that stops being true the next
                    // time someone edits this callback.
                    if (!this._observer) return;

                    // Pick the most-visible slide rather than the first one to
                    // cross the line: with several slides per view, "intersecting"
                    // is true for all of them at once and the first-wins reading
                    // would report the leftmost forever.
                    let best = null;

                    for (const entry of entries) {
                        if (!entry.isIntersecting) continue;
                        if (!best || entry.intersectionRatio > best.intersectionRatio) {
                            best = entry;
                        }
                    }

                    if (!best) return;

                    const index = this._slides.indexOf(best.target);
                    if (index !== -1) this.current = index;
                },
                { root: viewport, threshold: [0.25, 0.5, 0.75, 1] },
            );

            for (const slide of this._slides) {
                this._observer.observe(slide);
            }
        },

        _prefersReducedMotion() {
            return typeof window !== 'undefined'
                && typeof window.matchMedia === 'function'
                && prefersReducedMotion();
        },

        /**
         * Scroll a slide into view. The scroller does the moving; we only say
         * where to.
         */
        goTo(index, control = null) {
            // `control` is the dot a click came from: it takes the focus where the engine did not,
            // so the arrows reach the carousel after the click (utils/focus-clicked.js).
            focusClicked(control);

            if (index < 0 || index >= this.total) return;

            const slide = this._slides[index];
            const viewport = this.$refs.viewport;
            if (!slide || !viewport) return;

            // Smooth scrolling is motion too. Jumping is the honest fallback —
            // the slide still changes, it just does not travel.
            const behavior = scrollBehavior(!this._prefersReducedMotion());

            // Measure against the viewport's own box rather than offsetLeft:
            // offsetLeft is relative to the nearest positioned ancestor, and the
            // slide and the viewport do not have to share one. When they do not,
            // the difference is a silent few pixels — enough to land the scroller
            // just off the snap point.
            const slideBox = slide.getBoundingClientRect();
            const viewportBox = viewport.getBoundingClientRect();

            if (this.vertical) {
                viewport.scrollTo({
                    top: viewport.scrollTop + (slideBox.top - viewportBox.top),
                    behavior,
                });
            } else {
                viewport.scrollTo({
                    left: viewport.scrollLeft + (slideBox.left - viewportBox.left),
                    behavior,
                });
            }

            // Set it now rather than waiting for the observer: a screen reader
            // should hear the new position when the button is pressed, not when
            // the animation finishes.
            this.current = index;
            this._restartTimer();
        },

        /**
         * Home and End on the focused slides: the first and the last slide.
         *
         * The arrows are the browser's: it scrolls the viewport and snaps to the next slide. Home
         * and End are keys of the block direction, which a horizontal scroller does not take, so
         * left to the browser they would move nothing; they go through goTo() instead, and the
         * page does not scroll. Only on the viewport itself, and without a modifier: a field or a
         * control in a slide keeps the keys for its own use.
         *
         * @param {KeyboardEvent} event
         */
        onViewportKey(event) {
            if (event.target !== this.$refs.viewport || (event.key !== 'Home' && event.key !== 'End')) return;
            if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;

            event.preventDefault();
            this.goTo(event.key === 'Home' ? 0 : this.total - 1);
        },

        next(control = null) {
            focusClicked(control);

            if (this.current < this.total - 1) {
                this.goTo(this.current + 1);
            } else if (this.loop) {
                this.goTo(0);
            }
        },

        prev(control = null) {
            focusClicked(control);

            if (this.current > 0) {
                this.goTo(this.current - 1);
            } else if (this.loop) {
                this.goTo(this.total - 1);
            }
        },

        /**
         * Start the auto-advance. This is what the play/pause control drives, and
         * WCAG 2.2.2 requires that control to exist for anything that moves on its
         * own for more than five seconds.
         */
        play() {
            this.playing = true;
            this._startTimer();
        },

        pause() {
            this.playing = false;
            this._stopTimer();
        },

        toggle(control = null) {
            focusClicked(control);

            if (this.playing) {
                this.pause();

                return;
            }

            // Play is a request to rotate, and the control that takes it stands inside the
            // carousel: its own focus, or the pointer resting on it, holds the hover pause, which
            // would keep the slides still under a button that now reads "Pause carousel". The
            // next pointer or focus that enters pauses again.
            this._holds = {};
            this._hoverPaused = false;
            this.play();
        },

        /**
         * Hover and focus pause the rotation without touching `playing`: the
         * reader is looking at a slide, not asking the carousel to stop forever.
         * Conflating the two is why these controls usually lie — the button reads
         * "paused" because a mouse passed over it.
         *
         * The pointer and the focus hold the rotation each under its own reason, and they come
         * and go on their own: a pointer crosses a carousel a keyboard reader is in, and a reader
         * tabs through a carousel the pointer rests on. The rotation goes on only once neither
         * holds it, so the slide under the focus does not turn away. A call without a reason
         * holds and releases one shared reason.
         *
         * @param {string} [reason]
         */
        pauseOnHover(reason = 'call') {
            this._holds[reason] = true;
            this._hoverPaused = true;
            this._stopTimer();
        },

        /**
         * Release one reason, and go on rotating once none holds the carousel.
         *
         * @param {string} [reason]
         */
        resumeFromHover(reason = 'call') {
            delete this._holds[reason];

            if (Object.keys(this._holds).length > 0) {
                return;
            }

            this._hoverPaused = false;
            if (this.playing) this._startTimer();
        },

        /**
         * Pause the rotation while the tab is in the background.
         *
         * This is a correctness fix before it is a battery one. A backgrounded tab
         * throttles a `setInterval` but does not stop it, so the carousel kept
         * advancing through slides nobody could see — and the reader came back to
         * whichever slide the clock had landed on rather than the one they left.
         *
         * `_restartTimer` rather than `_startTimer`, so returning to the tab honors
         * the component's own reasons for being stopped: a paused carousel stays
         * paused, and one the pointer is resting on stays put.
         */
        _watchVisibility() {
            this._visibility = pauseWhileHidden({
                onHide: () => this._stopTimer(),
                onShow: () => this._restartTimer(),
            });
        },

        _startTimer() {
            this._stopTimer();
            if (this._hoverPaused || this.total <= 1) return;

            this._timer = setInterval(() => this.next(), intervalDelay(this.interval, 5000));
        },

        _stopTimer() {
            if (this._timer) {
                clearInterval(this._timer);
                this._timer = null;
            }
        },

        _restartTimer() {
            if (this.playing && !this._hoverPaused) this._startTimer();
        },

        /**
         * The one string a screen reader hears on every slide change.
         *
         * It arrives as a template that the server already translated, because a
         * sentence assembled from fragments here cannot be — "of" is not a word every
         * language puts in the middle, and a literal built in JavaScript is invisible to
         * every extractor. The play/pause label next to it has taken that route since it
         * shipped; this one had not, so a German page announced English positions.
         *
         * The English fallback covers a caller who constructs the factory by hand
         * instead of through the Blade component.
         */
        get announcement() {
            const template = typeof config.announcement === 'string' && config.announcement !== ''
                ? config.announcement
                : 'Slide :current of :total';

            return template
                .replace(':current', String(this.current + 1))
                .replace(':total', String(this.total));
        },
    };
}
