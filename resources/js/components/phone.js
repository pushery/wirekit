import { enteredValue } from '../utils/field-entry.js';
import { onFormReset } from '../utils/form-reset.js';
import { watchModelEvents } from '../utils/model-events.js';
import { hasModelBinding, observeServerValue, ownValues, WK_SERVER_VALUE_ATTRIBUTE } from '../utils/server-value.js';
import { asciiOfTypedText } from '../utils/typed-digits.js';
import { watchCurrent } from '../utils/watch-current.js';

// A plus before the first digit names the country, whatever stands in front of it: the brackets of
// `(+49) 151 …`, a `tel:`, or the marks of a text direction around a pasted number. Read after the
// digits were made ASCII, as DialingCodes::fromField() reads it.
const PLUS_BEFORE_THE_DIGITS = /^[^\d+]*\+/;

/**
 * Phone field — a country and a number that together bind one E.164 value.
 *
 * Two focusable things, one value. The country control and the number box are separate tab
 * stops inside one group, and everything awkward about this component comes from that: what is
 * shown is a familiar local number, what is bound is E.164, and they are different strings.
 *
 * The assembly rule lives in PHP, in Support\DialingCodes::toE164() and fromField(). This mirrors
 * it so the field can answer while somebody is still typing, and a browser check holds the two
 * against each other. Two copies of one rule drift; a test that runs both is the only defense, and
 * saying so here is the reminder that this file is a mirror rather than the original.
 *
 * What it deliberately does not do:
 *
 *   - It never reformats what is in the box. A half-typed number is the normal state of this
 *     field for as long as it is in use, and a field that reformats mid-word moves the caret
 *     out from under the next keystroke. Layer A does no grouping at all, so the question does
 *     not arise yet; the comment is here because the first person to add grouping needs it. The
 *     one rewrite takes an international prefix out of the box and into the country picker
 *     (`onInput()`).
 *   - It never decides whether a number is reachable. That needs per-region length data this
 *     package does not carry.
 *
 * Lifecycle resources held on `this`, released in destroy():
 *   - _modelEvents — `change` and `blur` on the bound input for `wire:model.change` and
 *     `wire:model.blur`, which listen on that input alone (utils/model-events.js). The field is
 *     one text field to them: `change` when the reader leaves it after an edit, then `blur`.
 *   - _stopFormReset — the listener that puts the starting country and number back when the
 *     form is reset (utils/form-reset.js).
 *   - _stopServerValue — the observer on the value the server renders on the root
 *     (utils/server-value.js).
 *
 * @param {Object} config
 * @param {string} config.country   ISO 3166-1 alpha-2 code the field starts on
 * @param {Object} config.regions   code -> { dial: number, trunk: string|null } for every offered region,
 *                                  in the order the picker lists them
 * @param {string[]} [config.order] the offered regions of `countryOrder`, in its order
 * @param {Object} [config.main]    dialing code -> the main region of a code several regions share
 *                                  (DialingCodes::mainRegions())
 * @param {Object} [config.lengths] dialing code -> the digits of a national number, where that count
 *                                  settles what a first 8 means (DialingCodes::nationalLengths())
 * @param {string} [config.value]   an existing E.164 value to start from, or ''; without it, the
 *                                  root's `data-wk-server-value`
 */
export default function wirekitPhone(config = {}) {
    // The numbers this field hands to its model, so the answer to one is not taken for a number
    // the server set (utils/server-value.js).
    const own = ownValues();

    return {
        country: String(config.country || '').toUpperCase(),

        /** What is in the box: the typed text, without the international prefix once it names a country. */
        national: '',

        _regions: config.regions && typeof config.regions === 'object' ? config.regions : {},
        _order: Array.isArray(config.order) ? config.order : [],
        _main: config.main && typeof config.main === 'object' ? config.main : {},
        _lengths: config.lengths && typeof config.lengths === 'object' ? config.lengths : {},

        _modelEvents: null,
        _stopFormReset: null,
        _stopServerValue: null,
        // The country and number a form reset returns to: the ones the field started on, or the
        // ones of the number the server rendered last.
        _resetCountry: '',
        _resetNational: '',
        // The number the server rendered last, which a country change does not hand back to it.
        _serverValue: '',

        init() {
            // The number is not in `x-data`, so that the expression stays the same for every
            // number: a Livewire morph that changed it would start the field again, and the answer
            // to a `wire:model.live` change would put back the digits of the request over the ones
            // typed since. `$root` is checked rather than assumed, as a unit harness hands a stub.
            const seed = config.value !== undefined
                ? config.value
                : (typeof this.$root?.getAttribute === 'function' ? this.$root.getAttribute(WK_SERVER_VALUE_ATTRIBUTE) : null);
            const start = this._split(seed);

            this.country = start.country;
            this.national = start.national;
            this._serverValue = String(seed ?? '');
            this._resetCountry = this.country;
            this._resetNational = this.national;

            // What the box holds that the page did not write, typed while the page's scripts were
            // still loading or filled back in by the browser, is read as typed text is. A reset
            // still returns to the server's number (utils/field-entry.js).
            const entry = enteredValue(this.$root?.querySelector?.('input[x-ref="number"]'));

            if (entry !== null) {
                this.national = entry;
                this._readPrefix();
            }

            this._modelEvents = watchModelEvents(this.$root, () => this.$refs?.bound);
            this._stopFormReset = onFormReset(this.$root, () => this.$refs?.bound, () => this._restore());

            // A number the server sets reaches the box and the country, and becomes what a form
            // reset returns to. The number on screen needs nothing, and neither does the answer to
            // a change of the reader's: with `.live` the reader can be digits further when it
            // arrives, and Livewire leaves its property alone then too.
            this._stopServerValue = observeServerValue(this.$root, (value) => {
                const split = this._split(value);

                this._serverValue = value;
                this._resetCountry = split.country;
                this._resetNational = split.national;

                const answered = hasModelBinding(this.$refs?.bound) && own.answers(value);

                if (answered || value === this.e164) {
                    return;
                }

                this.country = split.country;
                this.national = split.national;
            });

            // Armed last, and the `else` above exists for it. The two assignments in that branch
            // are the round-trip split rather than a reader's choice: a watcher armed before them
            // fires on page load, emitting an input event and moving focus on a page nobody has
            // touched. A `return` in that branch would skip this line on exactly the values that
            // need it most -- an editable saved record.
            watchCurrent(this, 'country', () => this.afterCountryChange());

            if (entry !== null) {
                this._handOn();
            }
        },

        /**
         * Hand on a number entered before the field started: the bound field sends its E.164 value,
         * and a reader who has left the field already gets the `change` and the `blur` they would
         * have had.
         */
        _handOn() {
            // After the directives of the field have run: the bound field is not there before, and a
            // caller's model writes its own value into it as Alpine starts it.
            queueMicrotask(() => {
                const bound = this.$refs?.bound;

                if (! bound || this.e164 === this._serverValue) {
                    return;
                }

                bound.value = this.e164;
                this.emit(bound);

                if (! this.$root.contains(this.$root.ownerDocument?.activeElement)) {
                    this._modelEvents?.commit();
                    bound.dispatchEvent(new FocusEvent('blur'));
                }
            });
        },

        destroy() {
            this._modelEvents?.dispose();
            this._modelEvents = null;
            this._stopFormReset?.();
            this._stopFormReset = null;
            this._stopServerValue?.();
            this._stopServerValue = null;
        },

        /**
         * A value read into the country and the number the box shows.
         *
         * An E.164 value is split back into a country and a national part, so a round-trip through
         * a form does not degrade. Without this, editing a saved record shows the raw +4915… in a
         * box whose label says "phone number". Text no number can be made of comes back into the box
         * as the field sent it; anything else leaves the box empty on the country the field starts
         * on.
         *
         * @param {*} value
         * @returns {{ country: string, national: string }}
         */
        _split(value) {
            const incoming = String(value == null ? '' : value);
            const country = String(config.country || '').toUpperCase();

            if (! incoming.startsWith('+')) {
                return { country, national: this._assemble(country, incoming) === '' ? incoming : '' };
            }

            const match = this._regionForE164(incoming);

            // A value whose country code is not among the offered regions is shown as is rather
            // than silently reassigned to the default country. The reader then sees the number
            // they stored; a quiet reassignment would change what the form submits without anyone
            // touching the field.
            return match
                ? { country: match.region, national: this._shownNumber(match.region, match.rest) }
                : { country, national: incoming };
        },

        /**
         * The digits the box shows for a number split off an E.164 value, chosen so that assembling
         * them gives that value again: DialingCodes::shownNumber(). Where a region dials `8` first and
         * its number begins with an `8`, the box holds that digit in front, unless the box would then
         * hold a whole number that begins with it, which is shown as written from abroad instead.
         *
         * @param {string} region
         * @param {string} rest  the digits after the dialing code
         * @returns {string}
         */
        _shownNumber(region, rest) {
            if (this._trunkFor(region) !== '8' || ! rest.startsWith('8')) {
                return rest;
            }

            const code = this._regions[region].dial;

            return rest.length + 1 === this._lengths[code] ? '+' + code + rest : '8' + rest;
        },

        /**
         * Back to the starting country and number after a form reset.
         *
         * The number box is a native field, which the reset empties to its own default, and its
         * `x-model` then reads that empty value into `national`, which leaves the hidden field
         * empty. The number is written into the box as well, so whichever of the two runs last
         * reads the same one.
         */
        _restore() {
            this.country = this._resetCountry;
            this.national = this._resetNational;

            const number = this.$refs?.number;

            if (number && typeof number === 'object' && 'value' in number) {
                number.value = this.national;
            }
        },

        /**
         * The country changed. Re-publish the bound value, and put focus where the reader was
         * going anyway.
         *
         * The picker is a combobox bound through `x-modelable`, so a choice arrives as a property
         * change rather than as a call -- there is no hook to hang this on but a watcher.
         */
        afterCountryChange() {
            const bound = this.$refs.bound;

            // $nextTick, because `e164` reaches that input through `x-bind:value` and a watcher
            // runs inside the same reactive flush. Dispatching now would have Livewire read the
            // value from before the change -- the field would be one country behind, forever, and
            // only for the picker: typing a prefix into the box goes through `onInput`, which is
            // called from the template after the binding has settled.
            // A country the server set, together with its number, is already what the server
            // holds, and handing it back would only cost a request.
            if (bound && this.e164 !== this._serverValue) {
                this.$nextTick(() => this.emit(bound));
            }

            const number = this.$refs.number;

            // The combobox pattern returns focus to its own field, which is right for a menu and
            // wrong here: after picking a country the next act is always to keep typing the
            // number. This one hop is the component's only deviation from that pattern.
            //
            // Guarded on where focus actually is, not on the fact that the value moved. A country
            // the server changed -- a Livewire round trip, a reset -- must not yank the reader out
            // of whatever they are doing elsewhere on the page.
            if (number && this.$root && this.$root.contains(document.activeElement) && document.activeElement !== number) {
                number.focus();
            }
        },

        /** The dialing code for the current country, or null when it is not an offered region. */
        get dialCode() {
            const entry = this._regions[this.country];

            return entry && typeof entry.dial === 'number' ? entry.dial : null;
        },

        /** `+49`, for the button. Empty when the country is not one this field offers. */
        get dialDisplay() {
            return this.dialCode === null ? '' : '+' + this.dialCode;
        },

        /**
         * The value bound to the server, read as DialingCodes::fromField() reads the two parts.
         *
         * A number with a plus before its first digit names its own country, whatever stands in front
         * of the plus: where a region of the field dials its code it is assembled there, and otherwise
         * it is bound as it is written, the plus and its digits, as `_split()` shows a stored value of
         * such a region unchanged. It is never a number in the country the field stands on. Any other
         * number is one of the field's country, by the rule that mirrors DialingCodes::toE164()
         * (`_assemble()`).
         *
         * Returns '' for an empty box, not a bare '+49', which would look like an answer. Text no
         * number can be made of is bound as it is typed, so that the server can tell it from an emptied
         * box.
         */
        get e164() {
            const text = String(this.national ?? '');

            if (text.trim() === '') {
                return '';
            }

            // Read in ASCII digits, whatever script the keyboard typed them in (utils/typed-digits.js).
            const typed = asciiOfTypedText(text);

            if (PLUS_BEFORE_THE_DIGITS.test(typed)) {
                const match = this._regionForE164(typed);
                const digits = typed.replace(/\D+/g, '');
                const number = match ? this._assemble(match.region, match.rest, true) : (digits === '' ? '' : '+' + digits);

                return number || text;
            }

            return this._assemble(this.country, typed) || text;
        },

        /**
         * E.164 from a region and the digits typed for it, the rule `e164` binds.
         *
         * Digits that start with an international prefix name their own country as a plus does
         * (`_internationalOf`): `0043 1 234567` on a field that stands on Germany is a number in
         * Austria, assembled with Austria's own trunk prefix. Digits that name no offered country
         * make no number rather than one in the wrong country.
         *
         * `abroad` says that the digits followed a prefix dialed from abroad: the digit dialed first at
         * home is dropped all the same, as in `+44 (0)20 …`, unless it is the `8`, which there is part
         * of the number.
         *
         * @returns {string}  the E.164 value, or '' where no number can be made
         */
        _assemble(region, national, abroad = false) {
            const entry = this._regions[region];
            const code = entry && typeof entry.dial === 'number' ? entry.dial : null;

            if (code === null) {
                return '';
            }

            let digits = asciiOfTypedText(national).replace(/\D+/g, '');

            if (digits === '') {
                return '';
            }

            const international = this._internationalOf(digits, code);

            if (international !== null) {
                const match = this._regionForE164('+' + international);

                return match ? this._assemble(match.region, match.rest, true) : '';
            }

            const trunk = this._trunkFor(region);
            // A first `8` is part of the number after a prefix dialed from abroad, and where every
            // number has the same count of digits and these are that many.
            const partOfNumber = trunk === '8' && (abroad || digits.length === this._lengths[code]);

            if (trunk !== null && ! partOfNumber && digits.startsWith(trunk)) {
                digits = digits.slice(trunk.length);
            }

            return digits === '' ? '' : '+' + code + digits;
        },

        /**
         * The digits after an international prefix, or null where they start with none. `00` is
         * the prefix most of the world dials, and no national number starts with it. The North
         * American plan, the regions with the code 1, dials abroad with `011`, and none of its
         * national numbers starts with a zero, so there that prefix is unambiguous too. Mirrors
         * DialingCodes::toE164().
         *
         * @param {string} digits
         * @param {?number} code  the dialing code of the field's region
         * @returns {?string}
         */
        _internationalOf(digits, code) {
            if (digits.startsWith('00')) {
                return digits.slice(2);
            }

            return code === 1 && digits.startsWith('011') ? digits.slice(3) : null;
        },



        /**
         * Re-pick the country when somebody types an international prefix.
         *
         * Typing `+43…` or `0043…` into a field that says Germany, or `011 43…` into one that says
         * the United States, should follow the reader rather than argue with them. The country changes silently: announcing it on every keystroke would
         * make the field unusable with a screen reader, because the prefix arrives one digit at
         * a time and several countries share a leading digit.
         */
        onInput(boundEl) {
            this._readPrefix();

            // The emit happens here rather than as a second statement in the template.
            // Alpine's CSP grammar parses one expression, so `onInput(); emit($refs.bound)`
            // never runs on the CSP bundle: the first keystroke logs `Alpine Expression
            // Error`, and the value never reaches `wire:model`.
            this.emit(boundEl);
        },

        /**
         * An international prefix in the box names the country: the picker follows it, and the box
         * keeps the digits after the code. A plus before the first digit names one, whatever stands
         * in front of it, and so do `00` and, on the North American plan, `011`
         * (`_internationalOf`).
         */
        _readPrefix() {
            const typed = asciiOfTypedText(this.national);
            const international = this._internationalOf(typed.replace(/\D+/g, ''), this.dialCode);
            const named = PLUS_BEFORE_THE_DIGITS.test(typed) ? typed : (international !== null ? '+' + international : null);

            if (named !== null) {
                const match = this._regionForE164(named);

                if (match) {
                    this.country = match.region;
                    this.national = this._shownNumber(match.region, match.rest);
                }
            }
        },

        /**
         * Tell the hidden input it changed, so a `wire:model` on it hears about it.
         *
         * This is not housekeeping. The bound value lives on a hidden input written by an
         * Alpine binding, and an attribute binding dispatches nothing — Livewire listens for an
         * `input` event and never receives one. Without this call the field looks right, submits
         * right through a plain form POST, and binds nothing at all through `wire:model`: the
         * property stays at whatever it was, and no error is raised on either side.
         *
         * Called from the template rather than from a watcher, because the value is a getter over
         * two pieces of state and a watcher would have to guess which of them moved.
         */
        emit(boundEl) {
            if (boundEl && typeof boundEl.dispatchEvent === 'function') {
                own.note(this.e164);
                boundEl.dispatchEvent(new Event('input', { bubbles: true }));
            }
        },

        /** The trunk prefix for a region, or null where it has none — never '' for "unknown". */
        _trunkFor(region) {
            const entry = this._regions[region];

            if (!entry || entry.trunk == null || entry.trunk === '') {
                return null;
            }

            return String(entry.trunk);
        },


        /**
         * Split an E.164 string into the region it belongs to and the rest.
         *
         * Dialing codes are one to three digits and several regions share one — `US`, `CA` and
         * the Caribbean are all 1 — so this matches the longest code first and, among regions
         * sharing it, takes the one already selected, the first of `countryOrder`, the main region
         * of the code, or the first the picker lists, as DialingCodes::split() does. Picking
         * arbitrarily would make the field jump to Canada while a reader in the United States
         * types their own number.
         */
        _regionForE164(value) {
            const digits = asciiOfTypedText(value).replace(/\D+/g, '');

            if (digits === '') {
                return null;
            }

            for (let length = 3; length >= 1; length--) {
                const candidate = digits.slice(0, length);

                if (candidate.length < length) {
                    continue;
                }

                const regions = Object.keys(this._regions).filter(
                    (region) => String(this._regions[region].dial) === candidate
                );

                if (regions.length === 0) {
                    continue;
                }

                const region = [this.country, ...this._order, this._main[candidate]].find((code) => regions.includes(code)) ?? regions[0];

                return { region, rest: digits.slice(length) };
            }

            return null;
        },
    };
}
