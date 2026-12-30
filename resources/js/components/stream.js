/**
 * WireKit Stream Alpine Component.
 *
 * A primitive for streaming text output (LLM responses, live logs) that gets the
 * three hard parts right once, so every developer inherits them instead of
 * re-writing them:
 *
 *  1. Accessibility. A growing `aria-live="polite"` field is unusable — a screen
 *     reader re-reads the whole thing on every token. Instead the visible output is
 *     not a live region; a single visually-hidden `role="status"` region announces
 *     that a response is generating (once), then the result (once) when it settles.
 *  2. Reduced motion. A token-by-token build is motion. Under
 *     `prefers-reduced-motion: reduce` the tokens are buffered and revealed as one
 *     block when the stream finishes — no incremental growth. Each run reads the
 *     preference when it starts, so a run follows a change made on an open page.
 *  3. Abort + error. A half-streamed response whose connection dies has a defined
 *     terminal state (`aborted` / `failed`), not a silent freeze.
 *
 * Source: Server-Sent Events via the browser's own `EventSource`. The developer
 * supplies the URL and renders `text`; the library owns the state machine and the
 * a11y. The state machine is intentionally decoupled from `EventSource` (all
 * transitions go through `_push` / `_finish` / `_fail`) so it is unit-testable in
 * node without a DOM, which is how it is unit-tested.
 *
 * Cleanup contract: three resources need it, one per transport — the `EventSource`
 * (`_source`, 'sse'), the `AbortController` of an in-flight request (`_abort`,
 * 'fetch') and the simulation interval (`_simTimer`, `simulate`). `_close()` releases
 * all three; it runs from `destroy()` (Alpine teardown) and from every terminal
 * transition, and is null-guarded so a queued `error` event firing after teardown
 * cannot throw.
 *
 * @param {Object}  config
 * @param {string}  config.url          - SSE endpoint, or the request URL with source 'fetch'.
 * @param {string} [config.source]      - 'sse' (default, `EventSource`), 'fetch' (sends a
 *                                         request and reads the response body) or 'manual'
 *                                         (no transport; driven through push()/finish()/fail()
 *                                         or the wirekit-stream-* events).
 * @param {string} [config.method]      - Request method with source 'fetch' (default 'POST').
 * @param {*}      [config.body]        - Request body with source 'fetch'.
 * @param {Object} [config.headers]     - Request headers with source 'fetch'.
 * @param {string} [config.name]        - Name a wirekit-stream-* event may address.
 * @param {string} [config.eventName]   - SSE event to listen for (default 'message').
 * @param {string} [config.doneSignal]  - Payload that ends the stream (default '[done]').
 * @param {string} [config.announce]    - 'result' (announce final text once), 'status'
 *                                         (announce only "ready") or 'none' (the caller
 *                                         announces; no live region). Default 'result'.
 * @param {boolean}[config.autoStart]   - Open the stream on init (default true).
 * @param {string} [config.startMessage]- Announced when streaming begins.
 * @param {string} [config.readyMessage]- Announced on completion in 'status' mode.
 * @param {string} [config.stoppedMessage] - Announced on abort.
 * @param {string} [config.failedMessage]  - Announced on failure, `:message` substituted.
 * @param {Object} [config.failMessages]   - The failure reasons, keyed open, lost, http,
 *                                            unreadable and generic.
 * @param {string} [config.simulate]    - Text to stream token by token from a local timer.
 * @param {number} [config.simulateSpeed] - Milliseconds per simulated token (default 55).
 * @param {string} [config.initialText] - Seed text (SSR / resume a completed response,
 *                                         and it lets a static demo show content).
 */
import { prefersReducedMotion } from '../utils/motion.js';
import { namesSomething, sameName } from '../utils/same-name.js';
import { intervalDelay } from '../utils/timer-delay.js';
export default function wirekitStream(config = {}) {
    return {
        // ── Public reactive state (bind these in Blade) ──
        text: config.initialText || '',
        status: 'idle', // idle | streaming | done | aborted | failed
        error: null,

        // ── Cleanup-requiring resources (underscore = "release in destroy()") ──
        _source: null,   // EventSource (live SSE mode)
        _simTimer: null, // setInterval handle (simulate mode)

        // ── Internal config / buffers ──
        _url: config.url || '',
        // Transport. 'sse' (default) is the EventSource path. 'fetch' POSTs and
        // reads the response body — the shape LLM APIs actually use, because the
        // request is the payload and EventSource is GET-only and body-less.
        // 'manual' opens no transport at all: the developer drives the component
        // through push()/finish()/fail() or the wirekit-stream-* events, which is
        // what a Reverb/Echo (WebSocket) app needs.
        _source_kind: config.source === 'fetch' || config.source === 'manual' ? config.source : 'sse',
        _method: (config.method || 'POST').toUpperCase(),
        _body: config.body ?? null,
        _headers: config.headers || {},
        _abort: null,   // AbortController (fetch mode)
        _onHostEvent: null,
        _name: config.name || '',
        _eventName: config.eventName || 'message',
        // Whether the developer named the event, as opposed to inheriting the
        // default. The fetch reader keys on this rather than on `_eventName`
        // itself, because the two states are not distinguishable afterwards and
        // they have to mean different things — see _readFramedStream().
        _eventNameSet: typeof config.eventName === 'string' && config.eventName !== '',
        _doneSignal: config.doneSignal ?? '[DONE]',
        // 'none' means the caller announces completion itself and the markup renders
        // no live region. Kept as a real third value rather than folded into 'status':
        // the writes below have to be skipped too, or the component keeps composing
        // announcement strings for an element that is not on the page.
        _announceMode: ['status', 'none'].includes(config.announce) ? config.announce : 'result',
        _autoStart: config.autoStart !== false,
        _startMessage: config.startMessage || 'Generating response…',
        _readyMessage: config.readyMessage || 'Response ready',
        // Announced on abort. Was a bare literal with no override at all, so a
        // translated app could not reach it — the other two at least had a config
        // key. All three are handed in from Blade, already translated.
        _stoppedMessage: config.stoppedMessage || 'Response stopped',
        // Announced on terminal failure. The other three announcements had a
        // config key and this one did not, so every failure spoke English —
        // in an application whose whole interface was in another language, and
        // in the one moment the reader most needs to understand what happened.
        //
        // `:message` is substituted rather than concatenated, because the
        // clause order is not the same in every language.
        _failedMessage: config.failedMessage || 'Response failed: :message',
        // The failure reasons themselves, for the same reason. Each is what the
        // reader is told went wrong, so each has to be sayable in their language.
        _failMessages: Object.assign({
            open: 'Stream failed to open',
            lost: 'Connection lost',
            http: 'Stream failed: HTTP :status',
            unreadable: 'Stream failed: response is not readable',
            generic: 'Stream failed',
        }, config.failMessages || {}),
        // Simulate mode: stream this text token-by-token from a local timer, no SSE —
        // the docs demo (and any typewriter effect) without a live endpoint.
        _simulate: config.simulate || '',
        _simulateSpeed: Number(config.simulateSpeed) > 0 ? Number(config.simulateSpeed) : 55, // ms per token
        _reduce: false,
        _buffer: '',
        _announceText: '', // bound to the sr-only role="status" region

        init() {
            // Manual mode has nothing to open but still auto-enters `streaming`
            // so the "generating" announcement happens once, up front, exactly as
            // it does for a live source.
            if (this._autoStart && (this._url || this._simulate || this._source_kind === 'manual')) {
                this.start();
            }

            // Event door onto the same public methods, for a host that is not
            // Alpine (a plain Echo listener, a Livewire dispatch). Mirrors the
            // wirekit-* event convention the other components use. Scoped by
            // `name` so several streams on one page stay independent, and
            // listened for on the element so a dispatch from the host bubbles in.
            if (typeof window !== 'undefined') {
                this._onHostEvent = (event) => {
                    const detail = (event && event.detail) || {};

                    if (namesSomething(this._name) && namesSomething(detail.name) && ! sameName(detail.name, this._name)) {
                        return;
                    }

                    // `start` carries the run's payload, so a host that is not
                    // Alpine can drive the same per-run body the component takes.
                    if (event.type === 'wirekit-stream-start') this.start(detail.body ?? detail.payload);
                    if (event.type === 'wirekit-stream-push') this.push(detail.chunk ?? detail.text ?? '');
                    if (event.type === 'wirekit-stream-finish') this.finish();
                    if (event.type === 'wirekit-stream-fail') this.fail(detail.message);
                };

                for (const name of ['wirekit-stream-start', 'wirekit-stream-push', 'wirekit-stream-finish', 'wirekit-stream-fail']) {
                    window.addEventListener(name, this._onHostEvent);
                }
            }
        },

        destroy() {
            if (this._onHostEvent && typeof window !== 'undefined') {
                for (const name of ['wirekit-stream-start', 'wirekit-stream-push', 'wirekit-stream-finish', 'wirekit-stream-fail']) {
                    window.removeEventListener(name, this._onHostEvent);
                }
                this._onHostEvent = null;
            }
            this._close();
        },

        // ── Derived state for x-show / :class in Blade ──
        get isStreaming() { return this.status === 'streaming'; },
        get isDone() { return this.status === 'done'; },
        get isAborted() { return this.status === 'aborted'; },
        get isFailed() { return this.status === 'failed'; },
        get isTerminal() { return this.isDone || this.isAborted || this.isFailed; },

        /**
         * Replace the request body for the next run.
         *
         * A body read once, at mount, would let a fetch stream send only the payload
         * it was born with. That is fine for a fixed endpoint and impossible for the case
         * this transport exists for: a request whose body is the input, rebuilt
         * every run (the prompt, the language pair, the model, the options).
         */
        setBody(body) {
            this._body = body ?? null;
        },

        /**
         * Begin (or restart) streaming. No-op while already streaming.
         *
         * The optional payload sets the body for this run, so one call starts a run
         * with the body it needs: `start(payload)` from markup in the stream's scope,
         * or the `wirekit-stream-start` event with `detail.body` from anywhere else.
         * Omit it and the body stays whatever it was.
         */
        start(payload) {
            if (payload !== undefined) {
                this.setBody(payload);
            }

            // 'manual' has no transport to open, so it needs no url — the whole
            // point is that the developer feeds it. Every other mode still does.
            const needsUrl = this._source_kind !== 'manual' && !this._simulate;

            if (this.status === 'streaming' || (needsUrl && !this._url)) {
                return;
            }
            // A token-by-token build is motion, so under reduced motion the run buffers
            // its tokens and reveals them at the end. The preference is taken here, for
            // this run, because a reader can change it while the page is open (the
            // operating system's setting, or `data-reduce-motion` on <html> from a toggle
            // in the application), and a "Regenerate" or a body that changes every run
            // starts again on the same element. It holds until the run ends: a change in
            // the middle would leave the tokens before it in `text` and the ones after it
            // in the buffer, and the end of the run reveals only one of the two.
            this._reduce = prefersReducedMotion();
            this.text = '';
            this._buffer = '';
            this.error = null;
            this.status = 'streaming';
            this._announce(this._startMessage);
            this._open();
        },

        /** Abort an in-flight stream — a defined terminal state, not a freeze. */
        stop() {
            if (this.status !== 'streaming') {
                return;
            }
            // Reveal whatever was buffered under reduced motion before stopping.
            if (this._reduce && this._buffer) {
                this.text = this._buffer;
                this._buffer = '';
            }
            this.status = 'aborted';
            this._announce(this._stoppedMessage);
            this._close();
        },

        /** Tear down any prior stream and start fresh. */
        restart() {
            this._close();
            this.status = 'idle';
            this.start();
        },

        // ── Source wiring — simulate (local timer) or live EventSource ──
        _open() {
            // Simulate mode: type the configured text out from a local timer, no SSE.
            if (this._simulate) {
                this._runSimulation();
                return;
            }

            // Manual mode: nothing to open. The component sits in `streaming`
            // until the developer calls finish()/fail() — every a11y guarantee
            // (one "generating" announcement, one result announcement, a defined
            // terminal state) applies exactly as it does to a live source.
            if (this._source_kind === 'manual') {
                return;
            }

            if (this._source_kind === 'fetch') {
                this._openFetch();
                return;
            }
            // node / SSR has no EventSource; transitions are then driven directly
            // by tests. In the browser this is the live source.
            if (typeof EventSource === 'undefined') {
                return;
            }
            try {
                this._source = new EventSource(this._url);
            } catch (e) {
                this._fail((e && e.message) || this._failMessages.open);
                return;
            }
            this._source.addEventListener(this._eventName, (e) => {
                if (e && e.data === this._doneSignal) {
                    this._finish();
                    return;
                }
                this._push(e && e.data != null ? e.data : '');
            });
            // EventSource auto-reconnects on error; for a token stream a dropped
            // connection is terminal, so we surface it rather than silently retry
            // into a duplicated half-response.
            this._source.addEventListener('error', () => {
                if (this.status === 'streaming') {
                    this._fail(this._failMessages.lost);
                }
            });
        },

        /**
         * POST the request and read the response body as it arrives.
         *
         * EventSource cannot do this: it is GET-only and body-less by spec, while
         * an LLM request carries the prompt, the options and the model in its
         * body — none of which belongs in a URL (length, encoding, and the fact
         * that user text has no business in logs, referrers or history).
         *
         * The server still speaks SSE framing (`data:` lines, blank-line
         * separated); it just does so over a POST response. That is the shape
         * OpenAI-, Anthropic- and compatible APIs use, and any proxy in front.
         *
         * Deliberately not auto-reconnecting. EventSource retries by itself, and
         * `_open()` above works around it; here the question does not arise, and
         * it must not: a token stream is billed and not idempotent, so a dropped
         * connection is a terminal state the reader is told about, never a silent
         * replay of a request that already cost money.
         */
        _openFetch() {
            if (typeof fetch === 'undefined') {
                return;
            }

            this._abort = typeof AbortController !== 'undefined' ? new AbortController() : null;

            const headers = { Accept: 'text/event-stream', ...this._headers };
            const hasBody = this._body !== null && this._method !== 'GET';

            if (hasBody && !Object.keys(headers).some((k) => k.toLowerCase() === 'content-type')) {
                headers['Content-Type'] = 'application/json';
            }

            fetch(this._url, {
                method: this._method,
                headers,
                body: hasBody
                    ? (typeof this._body === 'string' ? this._body : JSON.stringify(this._body))
                    : undefined,
                signal: this._abort ? this._abort.signal : undefined,
            })
                .then((response) => {
                    if (!response.ok) {
                        this._fail(this._failMessages.http.replace(':status', String(response.status)));

                        return null;
                    }
                    if (!response.body || typeof response.body.getReader !== 'function') {
                        this._fail(this._failMessages.unreadable);

                        return null;
                    }

                    return this._readFramedStream(response.body.getReader());
                })
                .catch((e) => {
                    // An abort is the reader's own decision — stop() already put
                    // the component in its terminal state, so it is not a failure.
                    if (e && e.name === 'AbortError') {
                        return;
                    }
                    this._fail((e && e.message) || this._failMessages.generic);
                });
        },

        /**
         * Consume a reader of SSE-framed bytes: events are separated by a blank
         * line, and the payload is the concatenation of that event's `data:`
         * lines. Anything else (`event:`, `id:`, `retry:`, comments) is skipped.
         */
        async _readFramedStream(reader) {
            const decoder = new TextDecoder();
            let pending = '';

             
            while (true) {
                let result;

                try {
                    result = await reader.read();
                } catch (e) {
                    if (e && e.name === 'AbortError') return;
                    this._fail((e && e.message) || this._failMessages.generic);

                    return;
                }

                if (result.done) {
                    // The body ended without an explicit done signal — the
                    // response is complete, so this is a normal finish.
                    if (this.status === 'streaming') this._finish();

                    return;
                }

                pending += decoder.decode(result.value, { stream: true });

                // Frames are blank-line separated; keep the trailing partial.
                const frames = pending.split(/\r?\n\r?\n/);
                pending = frames.pop() ?? '';

                for (const frame of frames) {
                    const lines = frame.split(/\r?\n/);

                    // The `event:` line.
                    //
                    // A server that names its events — and Laravel's own SSE helper
                    // frames them as `event: <name>\ndata: <payload>` — would otherwise
                    // be read as if every frame were the same nameless one. A stream of
                    // `meta` / `token` / `refused` / `done` would arrive as one run-on
                    // string, with a refusal indistinguishable from a token, and not
                    // one error anywhere: this path honors the same `eventName` prop
                    // as the SSE path.
                    const named = lines.find((line) => line.startsWith('event:'));
                    const eventName = named ? named.slice(6).trim() : '';

                    const data = lines
                        .filter((line) => line.startsWith('data:'))
                        .map((line) => line.slice(5).replace(/^ /, ''))
                        .join('\n');

                    // A named frame is announced on the host whatever it is, so an
                    // application can act on the ones that are not text — a refusal,
                    // a token count, a model id. Emitted before the routing below, so
                    // a listener sees the terminal frame too.
                    if (eventName !== '') {
                        this._emitFrame(eventName, data);
                    }

                    if (data === '') continue;

                    if (data === this._doneSignal) {
                        this._finish();

                        return;
                    }

                    // Which frames become text.
                    //
                    // Only when the developer named the event does the name select —
                    // and this asymmetry is deliberate. Filtering on the default
                    // ('message') would make a stream that sends named frames stop
                    // rendering entirely: without a name it gets all of them
                    // concatenated, which is wrong for a multi-event protocol and is
                    // what a single-event one relies on. So opting into names is
                    // what turns on selection by name, and a stream that never
                    // mentions them reads every frame.
                    if (this._eventNameSet && eventName !== '' && eventName !== this._eventName) {
                        continue;
                    }

                    this._push(data);
                }
            }
        },

        // ── Public door to the state machine ───────────────────────
        //
        // The transitions below were private by convention, driven only by the
        // EventSource listener or the simulate timer. That made the component
        // unusable for the transport Laravel itself ships — Reverb/Echo over
        // WebSocket — even though the state machine was already decoupled from
        // EventSource. These are that decoupling, made public.

        /** Append a chunk. Starts the stream if it has not begun. */
        push(chunk) {
            if (this.isTerminal || this.status === 'idle') {
                this.start();
            }
            this._push(String(chunk ?? ''));
        },

        /**
         * Replace everything streamed so far, instead of adding to it.
         *
         * `push()` cannot express a rendering that is derived from the whole stream
         * rather than accumulated from its parts, and several are: masked text, where
         * a sentinel can break across a chunk boundary and only the full string can be
         * unmasked; incremental Markdown, where a closing fence changes what came
         * before it; anything that diffs.
         *
         * Setting `text` directly is not the workaround it looks like. It bypasses the
         * reduced-motion buffer, which is the one thing this component does that such a
         * caller most wants — so the caller who most needs to replace is the caller who
         * would silently lose it. This routes through the same `_reduce` path as a
         * push, so the two are indistinguishable to a reader who asked for less motion.
         *
         * Deliberately not a setter on `text`: a caller reading `text` mid-stream under
         * reduced motion sees the last flushed value, not the pending one, and a
         * property that reads back differently from what was assigned is a worse trap
         * than a named method.
         */
        replace(text) {
            if (this.isTerminal || this.status === 'idle') {
                this.start();
            }
            this._replace(String(text ?? ''));
        },

        /**
         * The one place `_announceText` is written.
         *
         * Under `announce="none"` the markup renders no live region, so anything
         * written here would be composed for an element that is not on the page. Four
         * call sites reach this — start, stop, finish and fail — and gating them
         * individually is how three of them stay gated and the fourth does not.
         */
        _announce(text) {
            if (this._announceMode === 'none') {
                return;
            }
            this._announceText = text;
        },

        /** Settle the stream successfully — announces the result once. */
        finish() {
            if (this.status === 'streaming') {
                this._finish();
            }
        },

        /** Settle the stream as failed, with a message the reader is told. */
        fail(message) {
            if (this.status !== 'failed') {
                this._fail(message || this._failMessages.generic);
            }
        },

        /** Append one chunk. Buffered (not shown) under reduced motion. */
        _push(chunk) {
            if (this.status !== 'streaming') {
                return;
            }
            if (this._reduce) {
                this._buffer += chunk;
            } else {
                this.text += chunk;
            }
        },

        _replace(text) {
            if (this.status !== 'streaming') {
                return;
            }
            if (this._reduce) {
                this._buffer = text;
            } else {
                this.text = text;
            }
        },

        /** Successful completion — flush any buffer, announce the result once. */
        _finish() {
            if (this.status !== 'streaming') {
                return;
            }
            if (this._reduce) {
                this.text = this._buffer;
                this._buffer = '';
            }
            this.status = 'done';
            this._announce(this._announceMode === 'result'
                ? (this.text || this._readyMessage)
                : this._readyMessage);
            this._close();
        },

        /**
         * Announce a named frame to the host.
         *
         * A CustomEvent on the element (it bubbles, so a listener may sit anywhere
         * above it), carrying the raw payload and, when it parses, the decoded one —
         * a server that frames JSON is the ordinary case, and making every listener
         * write the same try/catch is the kind of tax a primitive exists to absorb.
         */
        _emitFrame(eventName, data) {
            if (typeof CustomEvent === 'undefined' || !this.$el) {
                return;
            }

            let json;
            try {
                json = JSON.parse(data);
            } catch (_) {
                // Not JSON. That is ordinary — a token frame is plain text — so the
                // raw payload is handed over and `json` stays undefined.
                json = undefined;
            }

            this.$el.dispatchEvent(new CustomEvent('wirekit-stream-event', {
                bubbles: true,
                detail: { name: this._name, event: eventName, data, json },
            }));
        },

        /** Terminal failure — record + announce once. */
        _fail(message) {
            // Reveal whatever arrived before the failure, exactly as stop() and
            // _finish() do.
            //
            // This was the one terminal transition that did not flush, so under
            // reduced motion a stream that died at 90% showed the reader nothing —
            // the buffer held the whole partial answer and was dropped with it.
            // Three terminal states, two of them flushing, and the missing one was
            // the failure: the case where a partial answer is worth most, for the
            // reader who asked for less motion and got less content instead.
            if (this._reduce && this._buffer) {
                this.text = this._buffer;
                this._buffer = '';
            }

            this.error = message || this._failMessages.generic;
            this.status = 'failed';
            // A function, so a `$&` or `$$` in the message stays text.
            this._announce(this._failedMessage.replace(':message', () => this.error));
            this._close();
        },

        // Type the simulate text out token-by-token. Under reduced motion (a token
        // build is motion) the whole text is revealed at once with no timer. The
        // timer is null-guarded + cleared in _close(), the same cleanup discipline
        // as the EventSource.
        _runSimulation() {
            if (this._reduce) {
                this._push(this._simulate);
                this._finish();
                return;
            }
            // Word-level tokens (whitespace kept) read like real LLM streaming.
            const tokens = this._simulate.split(/(\s+)/).filter((t) => t !== '');
            let i = 0;
            if (typeof setInterval === 'undefined') {
                return; // headless: tests drive _push/_finish directly
            }
            this._simTimer = setInterval(() => {
                if (this.status !== 'streaming') {
                    this._clearSim();
                    return;
                }
                if (i >= tokens.length) {
                    this._clearSim();
                    this._finish();
                    return;
                }
                this._push(tokens[i]);
                i += 1;
            }, intervalDelay(this._simulateSpeed, 55));
        },

        _clearSim() {
            if (this._simTimer !== null) {
                clearInterval(this._simTimer);
                this._simTimer = null;
            }
        },

        _close() {
            // Null-guard: Alpine teardown or a terminal transition can race a
            // browser-queued `error` event; closing twice / after null must not throw.
            if (this._source) {
                this._source.close();
                this._source = null;
            }
            // Abort an in-flight fetch. Without this, stop() would leave the
            // request running and its chunks arriving into a component that has
            // already reached a terminal state.
            if (this._abort) {
                this._abort.abort();
                this._abort = null;
            }
            this._clearSim();
        },
    };
}
