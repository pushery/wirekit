import { timerDelay } from '../utils/timer-delay.js';

/**
 * Clipboard button — copies a fixed value and shows a brief confirmation.
 *
 * A factory, because the handler takes several statements and an arrow function,
 * and Alpine's CSP build parses one expression in the template and accepts neither.
 *
 * The confirmation is optimistic: `copied` flips as soon as the write is
 * requested, not when it resolves, and the live region announces it then.
 *
 * Lifecycle resources held on `this`:
 *   - _resetTimer (setTimeout) — cleared in destroy(), null-guarded inside the
 *     callback against a post-destroy fire, and cleared before each new one so
 *     the confirmation belongs to the last click rather than the first.
 *
 * @param {Object} config
 * @param {string} config.value     text written to the clipboard
 * @param {number} config.duration  milliseconds the confirmation stays up
 */
export default function wirekitClipboardButton(config = {}) {
    return {
        copied: false,
        // Set when the write was refused, so the template can take back the success the
        // optimistic flip announced. Separate from `copied` because they are three states,
        // not two: idle, copied, failed.
        failed: false,
        _value: config.value == null ? '' : String(config.value),
        _duration: Number(config.duration) || 2000,
        _resetTimer: null,
        // The number of the last click. A refusal that settles for an earlier one is that
        // click's result, so it reaches the page as an event and leaves the button alone.
        _attempt: 0,

        // Neither confirmation is up. The resting icon and label show only then, so a refusal
        // replaces them with the failure state instead of falling back to the look of a button
        // nobody pressed, which is all a sighted reader saw of a refused write.
        get idle() {
            return ! this.copied && ! this.failed;
        },

        destroy() {
            if (this._resetTimer) {
                clearTimeout(this._resetTimer);
                this._resetTimer = null;
            }
        },

        copy() {
            const attempt = ++this._attempt;

            // Flip first. The label swap and the live region are the reader's
            // only feedback, and they must not wait on a promise that may never
            // settle in a denied or insecure context.
            //
            // A click after a refusal is the reader trying again, and its result replaces the
            // refusal. The reset below clears the timer that would have ended the refusal, so a
            // refusal left standing here would stay on the button for good.
            this.failed = false;
            this.copied = true;
            this._scheduleReset();

            // navigator.clipboard is absent outside a secure context, and
            // writeText rejects when the permission is denied. Neither belongs
            // in the developer's console as an uncaught error.
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(this._value).then(() => this._tell(true), () => {
                    if (attempt === this._attempt) {
                        this._announceFailure();
                    } else {
                        this._tell(false);
                    }
                });
            } else {
                // No clipboard API at all — outside a secure context, or an old engine. The
                // optimistic flip above already told the reader it worked, so it has to be
                // taken back here too, not only on a rejected promise.
                this._announceFailure();
            }
        },

        /**
         * Take back the success the optimistic flip announced.
         *
         * Flipping first is right — the label swap and the live region are the reader's only
         * feedback and must not wait on a promise that may never settle. What was missing is
         * the other half of that bargain: when the write is refused, "Copied to clipboard"
         * has been announced and nothing corrects it, so the reader believes they have
         * something they do not, pastes nothing, and has no way to find out why.
         *
         * One announcement on the success path, a second only on deviation — the same shape
         * the optimistic-UI contract in this package uses everywhere else.
         */
        _announceFailure() {
            this.copied = false;
            this.failed = true;
            this._tell(false);

            clearTimeout(this._resetTimer);
            this._resetTimer = setTimeout(() => {
                this.failed = false;
            }, timerDelay(this._duration));
        },

        /**
         * `wirekit:copied` on the button, bubbling, once the write has succeeded or been refused.
         *
         * Not at the optimistic flip: the page wants the result, and the label had to move before
         * it was known. Dispatched for every copy, a second one with the same result included.
         */
        _tell(succeeded) {
            const button = this.$root || this.$el;

            button?.dispatchEvent?.(new CustomEvent('wirekit:copied', { bubbles: true, detail: { succeeded } }));
        },

        _scheduleReset() {
            // A reset still pending from an earlier click would otherwise cut
            // this confirmation short.
            clearTimeout(this._resetTimer);

            this._resetTimer = setTimeout(() => {
                // Null-guard against a post-destroy fire — a queued callback can
                // outlive Alpine teardown and must not write to a dead scope.
                if (! this._resetTimer) {
                    return;
                }

                this._resetTimer = null;
                this.copied = false;
            }, timerDelay(this._duration));
        },
    };
}
