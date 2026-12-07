import { Controller } from '@hotwired/stimulus';

/**
 * The unit of a count field follows another field of the same form — kilometres, hours or cycles,
 * picked a few fields away.
 *
 * ⚠️ **ui-bundle's `CustomCountType` attaches `form--unit-from` when given `unit_from`** (ui-bundle
 * ≥ 2.8), and ships no controller, like its decimal types: each project re-exports this one under
 * `assets/controllers/form/unit-from_controller.js`, so its identifier is `form--unit-from`. Without
 * it, the add-on keeps what the server wrote — the `unit` option, or nothing.
 *
 * The add-on shows the LABEL of the source's chosen option (a select, or a group of radio buttons),
 * or the text of a plain input, and hides while it is empty — the placeholder of a select says
 * nothing about a unit. It follows each `change`: Select2 dispatches one on the native select.
 *
 * Markup (ui-bundle's `input_group_addon_widget`):
 *
 *   <div data-controller="form--unit-from" data-form--unit-from-source-value="plan[usageUnit]">
 *       <input …>
 *       <div data-form--unit-from-target="addon"><span data-form--unit-from-target="unit">km</span></div>
 *   </div>
 *
 * ⚠️ Hidden through `style`, never a `hidden` class: the bundles cannot count on the consumer's
 * Tailwind generating one.
 */
export default class extends Controller {
    static targets = ['addon', 'unit'];
    static values = { source: String };

    connect() {
        this.sync = this.sync.bind(this);
        this.sources = this.findSources();
        this.sources.forEach((source) => source.addEventListener('change', this.sync));
        this.sync();
    }

    disconnect() {
        this.sources.forEach((source) => source.removeEventListener('change', this.sync));
    }

    /** Every element named like the source in the same form — one select, or each radio of a group. */
    findSources() {
        const scope = this.element.closest('form') ?? document;

        return [...scope.querySelectorAll('[name]')].filter((element) => element.name === this.sourceValue);
    }

    sync() {
        if (!this.hasUnitTarget || 0 === this.sources.length) {
            return;
        }

        const unit = this.unitOf(this.sources);
        this.unitTarget.textContent = unit;

        if (this.hasAddonTarget) {
            this.addonTarget.style.display = '' === unit ? 'none' : '';
        }
    }

    /** The label of the chosen option, or the text typed — '' when nothing is chosen. */
    unitOf(sources) {
        const [first] = sources;

        if (first instanceof HTMLSelectElement) {
            const option = first.selectedOptions[0];

            return option && '' !== option.value ? option.textContent.trim() : '';
        }

        const checked = sources.find((source) => ['radio', 'checkbox'].includes(source.type) && source.checked);

        if (checked) {
            const label = checked.labels?.[0];

            return label ? label.textContent.trim() : checked.value;
        }

        return ['radio', 'checkbox'].includes(first.type) ? '' : first.value.trim();
    }
}
