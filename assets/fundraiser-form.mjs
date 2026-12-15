import { Node } from '@tiptap/core';

const choiceTypes = ['radio', 'checkbox', 'select'];
const displayTypes = ['heading', 'note'];
const fieldLimit = 50;

export function fundraiserFormBlock(edit) {
    return Node.create({
        name: 'fundraiserForm',
        group: 'block',
        atom: true,
        draggable: true,
        addAttributes() {
            return {
                definition: {
                    default: null,
                    parseHTML: element => {
                        try {
                            const value = JSON.parse(element.dataset.fundraiserForm);
                            return Array.isArray(value?.fields) ? value : null;
                        } catch {
                            return null;
                        }
                    },
                    renderHTML: attrs => ({ 'data-fundraiser-form': JSON.stringify(attrs.definition) }),
                },
            };
        },
        parseHTML() {
            return [{ tag: 'div[data-fundraiser-form]' }];
        },
        renderHTML({ HTMLAttributes }) {
            return ['div', HTMLAttributes];
        },
        addNodeView() {
            return ({ node, getPos }) => {
                const dom = document.createElement('div');
                dom.className = 'fundraiser-editor-block';
                dom.contentEditable = 'false';

                const copy = document.createElement('div');
                const title = document.createElement('strong');
                title.textContent = 'Fundraiser form';
                const summary = document.createElement('span');
                const fields = node.attrs.definition?.fields?.filter(field => field && !displayTypes.includes(field.type)) ?? [];
                summary.textContent = `${fields.length} ${fields.length === 1 ? 'field' : 'fields'}`;
                copy.append(title, summary);

                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = 'Edit form';
                button.setAttribute('aria-haspopup', 'dialog');
                button.addEventListener('click', () => {
                    const position = getPos();
                    if (typeof position === 'number') edit(position);
                });
                dom.append(copy, button);

                return { dom, stopEvent: event => button.contains(event.target) };
            };
        },
    });
}

export function createFundraiserBuilder(dialog) {
    const find = selector => dialog.querySelector(selector);
    const cards = find('[data-builder-questions]');
    const template = find('[data-builder-question-template]');
    const add = find('[data-builder-add]');
    const apply = find('[data-builder-apply]');
    const title = find('[data-builder-title]');
    const submitLabel = find('[data-builder-submit-label]');
    const error = find('[data-builder-error]');
    let save;

    function refresh() {
        const items = [...cards.children];
        for (const [index, card] of items.entries()) {
            card.querySelector('[data-question-number]').textContent = `Item ${index + 1}`;
            card.querySelector('[data-question-up]').disabled = index === 0;
            card.querySelector('[data-question-down]').disabled = index === items.length - 1;
        }
        add.disabled = items.length >= fieldLimit;
    }

    function addCard(field = {}) {
        const card = template.content.firstElementChild.cloneNode(true);
        const control = selector => card.querySelector(selector);
        card.dataset.fieldId = field.id ?? `f_${crypto.randomUUID().replaceAll('-', '')}`;
        const label = control('[data-question-label]');
        const type = control('[data-question-type]');
        label.value = field.label ?? '';
        type.value = field.type ?? 'text';
        if (!type.value) type.value = 'text';
        control('[data-question-options]').value = Array.isArray(field.choices) ? field.choices.join('\n') : '';
        control('[data-question-help]').value = field.help ?? '';
        control('[data-question-unit]').value = field.unit ?? '';
        control('[data-question-required]').checked = field.required === true;

        function updateType() {
            const display = displayTypes.includes(type.value);
            control('[data-question-options-row]').hidden = !choiceTypes.includes(type.value);
            control('[data-question-help-row]').hidden = display;
            control('[data-question-required-row]').hidden = display;
            control('[data-question-unit-row]').hidden = type.value !== 'number';
            label.maxLength = type.value === 'note' ? 3000 : 300;
            label.rows = type.value === 'note' ? 3 : 1;
        }
        type.addEventListener('change', updateType);
        updateType();
        control('[data-question-up]').addEventListener('click', () => {
            card.previousElementSibling?.before(card);
            refresh();
            (control('[data-question-up]').disabled ? label : control('[data-question-up]')).focus();
        });
        control('[data-question-down]').addEventListener('click', () => {
            card.nextElementSibling?.after(card);
            refresh();
            (control('[data-question-down]').disabled ? label : control('[data-question-down]')).focus();
        });
        control('[data-question-delete]').addEventListener('click', () => {
            const next = card.nextElementSibling ?? card.previousElementSibling;
            card.remove();
            refresh();
            (next?.querySelector('[data-question-label]') ?? add).focus();
        });
        cards.append(card);

        return label;
    }

    add.addEventListener('click', () => {
        if (cards.children.length >= fieldLimit) return;
        const label = addCard();
        refresh();
        label.focus();
    });
    find('[data-builder-cancel]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.matches('input:not([type=checkbox])')) event.preventDefault();
    });

    apply.addEventListener('click', () => {
        error.textContent = '';
        const submit = submitLabel.value.trim();
        if (!submit) {
            error.textContent = 'Enter the submit button text.';
            submitLabel.focus();
            return;
        }

        const fields = [];
        for (const card of cards.children) {
            const control = selector => card.querySelector(selector);
            const label = control('[data-question-label]');
            const type = control('[data-question-type]').value;
            const optionInput = control('[data-question-options]');
            const choices = choiceTypes.includes(type) ? optionInput.value.split(/\r?\n/).map(choice => choice.trim()).filter(Boolean) : [];
            if (!label.value.trim() || label.value.trim().length > label.maxLength) {
                error.textContent = 'Enter a label or text for every item within its character limit.';
                label.focus();
                return;
            }
            if (choiceTypes.includes(type) && (choices.length < 2 || choices.length > 30
                || choices.some(choice => choice.length > 250) || new Set(choices).size !== choices.length)) {
                error.textContent = 'Enter 2 to 30 different choices, one per line, of up to 250 characters each.';
                optionInput.focus();
                return;
            }
            const input = !displayTypes.includes(type);
            fields.push({
                id: card.dataset.fieldId,
                type,
                label: label.value.trim(),
                required: input && control('[data-question-required]').checked,
                help: input ? control('[data-question-help]').value.trim() : '',
                choices,
                unit: type === 'number' ? control('[data-question-unit]').value.trim() : '',
            });
        }
        if (!fields.some(field => !displayTypes.includes(field.type))) {
            error.textContent = 'Add at least one field a donor can fill in.';
            add.focus();
            return;
        }
        if (!save({ submit, fields })) {
            error.textContent = 'The form could not be placed at that position.';
            return;
        }
        dialog.close();
    });

    return {
        open(definition, editing, language, onSave) {
            save = onSave;
            cards.replaceChildren();
            title.textContent = editing ? 'Edit form' : 'Insert form';
            apply.textContent = editing ? 'Apply changes' : 'Insert form';
            submitLabel.value = definition?.submit ?? (language === 'fr' ? 'Envoyer' : 'Send');
            error.textContent = '';
            for (const field of definition?.fields?.slice(0, fieldLimit) ?? []) {
                if (field && typeof field === 'object') addCard(field);
            }
            if (!cards.children.length) addCard();
            refresh();
            dialog.showModal();
            cards.querySelector('[data-question-label]').focus();
        },
    };
}
