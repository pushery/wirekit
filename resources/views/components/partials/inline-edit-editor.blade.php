{{-- optimistic-ui: n/a — sub-component
     A partial of inline-edit; that component owns the editing state. --}}
{{-- Shared editor area for both paths: the built-in control types and a
     developer-supplied control in the `editor` slot.

     One partial rather than two branches, because the failure mode otherwise is
     silent and one-directional: the slot path loses a wiring detail the
     enum path sets — an aria-describedby, an aria-busy — and nothing renders
     differently enough for anyone to notice. A guard compares the two paths'
     emitted ARIA, and it renders the slot fixture to do it, so it cannot end up
     checking itself.

     @param string       $id
     @param string       $control
     @param string       $size
     @param string|null  $describedBy
     @param bool         $hasError   whether the field is marked invalid: by an error of the edit's
                                     own, or by the page's `aria-invalid="true"` on the edit
     @param bool         $required   forwarded to the composed primitive, which owns the
                                     native attribute and the label asterisk
     @param bool         $actions
     @param array        $options
     @param string       $actionClasses
     @param string|int   $rows        textarea height: 'auto' (content-sized) or a row count
     @param mixed|null   $editor      developer-supplied control, or null
     @param bool         $disabled    forwarded to the built-in control, so a disabled field submits
                                     nothing; a control in the `editor` slot is the caller's to disable
     @param ComponentAttributeBag|null $fieldAttributes  what the caller wrote for the field the
                                     reader types into (`inputmode`, `maxlength` and the like),
                                     forwarded to a built-in text, textarea or number control; a
                                     select takes none of them

     The built-in control takes `name=""` and so renders no name. It is the editing buffer, not
     the value: the component reports a confirmed value through its events, and the control
     left to its default would be named after its id, a field a surrounding form submits
     under a name the page never chose.

     It is disabled while the editor is closed (`x-bind:disabled="!editing"`). The editor stays
     in the page under `x-show`, and a form validates every field it owns, shown or not: an
     empty `required` buffer, or a number off its `step`, would stop the form around the
     component from submitting, and the browser cannot focus a hidden field to say why. A
     disabled field takes no part in that check. A control in the `editor` slot is the
     developer's, and so is its state while the editor is closed.

     Why the control is wrapped in `flex-1 min-w-0` rather than carrying it:
     `w-full` on the control alone reads as "fills the row" and does not, so
     clicking a value would visibly shrink its own field.

     Putting `flex-1` on the control does not fix it either, and the reason is
     worth stating because the class looks applied when you inspect the input:
     these are full form components, so each renders its own `space-y` wrapper
     around label, control and hint. That wrapper is the flex item; the input is
     a grandchild, and `flex-grow: 1` on a grandchild grows nothing.

     So the wrapper goes here, where it really is the flex item. `min-w-0` lets
     it shrink below the control's intrinsic width on a narrow row instead of
     pushing the buttons out of the container. --}}

{{-- One wrapper for all five paths, not five. It is the flex item the row's
     width has to land on, and every branch below needs exactly the same
     treatment — so a per-branch class is four chances for one of them to drift
     out of step. --}}
<div class="flex-1 min-w-0">
@wirekitLast($editor !== null)
    {{-- The developer's control. It is compiled inside the parent's x-data, so
         `draft`, `commit()` and `cancel()` resolve through Alpine's scope chain
         with no props needing to be threaded in — the same mechanism the
         dropdown trigger already relies on.

         What cannot be handed in from out here is the ARIA wiring, because
         Blade has no way to add attributes to slot content. So it is applied at
         runtime to whatever carries x-ref="control", which is also why that ref
         is part of the documented contract rather than a convenience. --}}
    {{ $editor }}
@elseif($control === 'textarea')
    {{-- `rows` defaults to `auto`, which is the textarea's own content-sizing mode
         (`.wk-autosize`, which is `field-sizing: content` behind an `@supports` —
         the property is newer than the supported baseline). Without it the
         editor would open at the config default of three rows regardless of how much
         text it replaces: a value that read as four wrapped lines would become a
         three-row box the reader has to scroll to see their own text in.

         The library already has this mode, which is why nothing is built here. The
         numeric value still works as a minimum, so a developer who wants a fixed
         height passes `rows="3"` and gets a fixed three-row box. --}}
    {{-- `list` ties a one-line field to the suggestions of a datalist, and `min`, `max` and `step` bound
         a number; a textarea takes none of them. --}}
    <x-wirekit::textarea
        :align-fields="false"
        :attributes="($fieldAttributes ?? new \Illuminate\View\ComponentAttributeBag([]))->except(['list', 'min', 'max', 'step'])"
        :required="$required ?? false"
        :disabled="$disabled ?? false"
        x-bind:disabled="!editing"
        name=""
        :id="$id"
        :size="$size"
        :rows="$rows"
        x-ref="control"
        x-model="draft"
        x-wk-ime
        x-on:keydown="onKeydown($event)"
        x-on:blur="onBlur()"
        :aria-label="$ariaLabel ?? null"
        :aria-labelledby="$ariaLabelledby ?? null"
        :aria-describedby="$describedBy"
        :aria-invalid="$hasError ? 'true' : null"
        class="w-full"
    />
@elseif($control === 'select')
    {{-- `onBlur()` is the only path by which an editor hears that the reader left, and it
         carries the close-and-discard as well as the commit decision. Its own first line
         excludes a select from committing on blur — which is about saving, not about
         closing, and is the sentence that made this omission read as deliberate. Without
         the binding a click anywhere else left the editor open with an uncommitted draft;
         in a table of inline-edit cells, several of them at once. --}}
    <x-wirekit::select
        :align-fields="false"
        :required="$required ?? false"
        :disabled="$disabled ?? false"
        x-bind:disabled="!editing"
        name=""
        :id="$id"
        :size="$size"
        x-ref="control"
        x-model="draft"
        x-on:keydown="onKeydown($event)"
        x-on:blur="onBlur()"
        :aria-label="$ariaLabel ?? null"
        :aria-labelledby="$ariaLabelledby ?? null"
        :aria-describedby="$describedBy"
        :aria-invalid="$hasError ? 'true' : null"
        :aria-errormessage="($fieldAttributes ?? null)?->get('aria-errormessage')"
        class="w-full"
    >
        @foreach($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
        @endforeach
    </x-wirekit::select>
@elseif($control === 'number')
    {{-- The arrow keys belong to the spinbutton. The keydown handler
         deliberately does not claim them — taking ArrowUp here would stop the
         control doing the one thing it exists for. --}}
    <x-wirekit::number-input
        :align-fields="false"
        :attributes="$fieldAttributes ?? new \Illuminate\View\ComponentAttributeBag([])"
        :required="$required ?? false"
        :disabled="$disabled ?? false"
        x-bind:disabled="!editing"
        name=""
        :id="$id"
        :size="$size"
        x-ref="control"
        x-model="draft"
        x-wk-ime
        x-on:keydown="onKeydown($event)"
        x-on:blur="onBlur()"
        :aria-label="$ariaLabel ?? null"
        :aria-labelledby="$ariaLabelledby ?? null"
        :aria-describedby="$describedBy"
        :aria-invalid="$hasError ? 'true' : null"
        class="w-full"
    />
@else
    {{-- `min`, `max` and `step` bound a number, and a text field takes none of them. --}}
    <x-wirekit::input
        :align-fields="false"
        :attributes="($fieldAttributes ?? new \Illuminate\View\ComponentAttributeBag([]))->except(['min', 'max', 'step'])"
        :required="$required ?? false"
        :disabled="$disabled ?? false"
        x-bind:disabled="!editing"
        name=""
        :id="$id"
        :size="$size"
        x-ref="control"
        x-model="draft"
        x-wk-ime
        x-on:keydown="onKeydown($event)"
        x-on:blur="onBlur()"
        :aria-label="$ariaLabel ?? null"
        :aria-labelledby="$ariaLabelledby ?? null"
        :aria-describedby="$describedBy"
        :aria-invalid="$hasError ? 'true' : null"
        class="w-full"
    />
@endwirekitLast
</div>

@if($actions)
    {{-- aria-disabled rather than disabled: a disabled button drops out of the
         tab order mid-interaction, so a keyboard user loses their place exactly
         while waiting to find out whether the save worked. --}}

    {{-- Why the buttons watch for a departure too:
         the handler asks whether focus is still somewhere inside the component,
         so tabbing from the control onto Confirm does not count as leaving —
         which is the whole reason these buttons are reachable at all. But that
         alone would make them a place a draft can sit forever: tab past Cancel
         and nothing is left watching, so the editor would stay open behind the
         reader with an uncommitted value. Asking the same question from here
         keeps the documented rule whole — leaving really does close and
         discard, whichever element the reader left from. --}}
    <button
        type="button"
        x-on:click="commit()"
        x-on:blur="onBlur()"
        :aria-disabled="saving"
        :aria-busy="saving"
        class="{{ $actionClasses }} text-[color:var(--color-wk-success-text)]"
        aria-label="{{ __('wirekit::Confirm') }}"
    >
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
        </svg>
    </button>

    <button
        type="button"
        x-on:click="cancel()"
        x-on:blur="onBlur()"
        :aria-disabled="saving"
        class="{{ $actionClasses }} text-[color:var(--color-wk-text-muted)]"
        aria-label="{{ __('wirekit::Cancel') }}"
    >
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
        </svg>
    </button>
@endif
