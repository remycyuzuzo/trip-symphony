import { Editor } from '@tiptap/core';
import { Image } from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import { StarterKit } from '@tiptap/starter-kit';
import DOMPurify from 'dompurify';
import { createFundraiserBuilder, fundraiserFormBlock } from './fundraiser-form.mjs';
import { normalizeWordPaste } from './word-paste.mjs';

const imageTypes = new Set(['image/jpeg', 'image/png', 'image/webp']);
const imageByteLimit = 5 * 1024 * 1024;
const sanitizeOptions = {
    USE_PROFILES: { html: true },
    FORBID_TAGS: ['style', 'form', 'input'],
    FORBID_ATTR: ['data-pending-image'],
};

const EditorImage = Image.extend({
    addAttributes() {
        return {
            ...this.parent(),
            uploadId: {
                default: null,
                rendered: false,
                parseHTML: element => element.getAttribute('data-pending-image'),
            },
        };
    },
    parseHTML() {
        return [...this.parent(), { tag: 'span[data-pending-image]' }];
    },
    renderHTML({ node, HTMLAttributes }) {
        if (!node.attrs.uploadId) return this.parent({ node, HTMLAttributes });

        return ['span', { class: 'editor-image-upload' }, 'Uploading image…'];
    },
}).configure({ inline: true });

function cleanFragment(html) {
    const fragment = DOMPurify.sanitize(html, { ...sanitizeOptions, RETURN_DOM_FRAGMENT: true });
    const container = document.createElement('div');
    container.append(fragment);
    for (const heading of container.querySelectorAll('h1')) {
        const title = document.createElement('h2');
        title.append(...heading.childNodes);
        heading.replaceWith(title);
    }

    return container;
}

function cleanClipboard(html) {
    return cleanFragment(normalizeWordPaste(html, document));
}

function initialContent(source) {
    const content = cleanFragment(source);
    if (content.childElementCount) return content.innerHTML;

    return content.textContent.split(/\r?\n/).map(line => {
        const paragraph = document.createElement('p');
        paragraph.textContent = line;

        return paragraph.outerHTML;
    }).join('');
}

function validateImage(file) {
    if (!imageTypes.has(file.type) || !file.size || file.size > imageByteLimit) {
        throw new Error('Choose a JPEG, PNG or WebP image no larger than 5 MiB.');
    }
}

for (const region of document.querySelectorAll('[data-rich-text-editor]')) {
    setupEditor(region);
}

function setupEditor(region) {
    const find = selector => region.querySelector(selector);
    const source = find('[data-editor-source]');
    const contentType = region.dataset.contentType;
    const shell = find('[data-editor-shell]');
    const surface = find('[data-editor-surface]');
    const htmlToggle = find('[data-html-toggle]');
    const htmlPanel = find('[data-html-panel]');
    const htmlSource = find('[data-html-source]');
    const fullscreen = find('[data-fullscreen-dialog]');
    const fullscreenToggle = find('[data-fullscreen-toggle]');
    const status = find('[data-editor-status]');
    const blockStyle = find('[data-block-style]');
    const altPanel = find('[data-alt-panel]');
    const altText = find('[data-alt-text]');
    const linkPanel = find('[data-link-panel]');
    const linkUrl = find('[data-link-url]');
    const pickers = [...region.querySelectorAll('[data-pick-image], [data-pick-word]')];
    const saveButtons = source.form.querySelectorAll('[type="submit"]');
    const formats = [...region.querySelectorAll('[data-format]')];
    const formButton = find('[data-pick-fundraiser-form]');
    const formBuilder = formButton ? createFundraiserBuilder(find('[data-fundraiser-builder]')) : null;
    let busy = false;
    let initialHtml = '';
    let nextUploadId = 0;

    const editor = new Editor({
        element: surface,
        extensions: [
            StarterKit.configure({ heading: { levels: [2, 3, 4] }, link: { openOnClick: false } }),
            EditorImage,
            TableKit,
            ...(formBuilder ? [fundraiserFormBlock(editFundraiserForm)] : []),
        ],
        content: initialContent(source.value),
        editorProps: {
            attributes: {
                role: 'textbox',
                'aria-multiline': 'true',
                'aria-labelledby': source.id + '-label',
            },
            transformPastedHTML: html => cleanClipboard(html).innerHTML,
            handlePaste: (_view, event) => paste(event.clipboardData),
            handleDrop: (view, event, _slice, moved) => {
                const files = [...(event.dataTransfer?.files ?? [])];
                if (moved || !files.length) return false;
                const point = view.posAtCoords({ left: event.clientX, top: event.clientY });
                if (files.length === 1 && files[0].name.toLowerCase().endsWith('.docx')) {
                    importWord(files[0], point?.pos);
                } else if (files.every(file => file.type.startsWith('image/'))) {
                    insertFiles(files, point?.pos);
                } else {
                    report('Drop a Word .docx file or JPEG, PNG or WebP images.', true);
                }

                return true;
            },
        },
        onUpdate: ({ editor }) => { if (!busy) source.value = editor.getHTML(); },
        onTransaction: ({ editor }) => refreshTools(editor),
    });

    function refreshTools(editor) {
        const editingSource = !htmlPanel.hidden;
        const toolsDisabled = busy || editingSource;
        const level = editor.getAttributes('heading').level ?? 0;
        blockStyle.value = String(level);
        blockStyle.disabled = toolsDisabled;
        htmlToggle.disabled = busy;
        for (const button of pickers) button.disabled = toolsDisabled;
        if (formButton) formButton.disabled = toolsDisabled;
        const selectedImage = editor.isActive('image');
        altPanel.hidden = !selectedImage || toolsDisabled;
        const alt = editor.getAttributes('image').alt ?? '';
        if (document.activeElement !== altText) altText.value = alt;

        for (const button of formats) {
            const action = button.dataset.format;
            const history = action === 'undo' || action === 'redo';
            button.disabled = toolsDisabled || (history && !editor.can()[action]());
            if (!history) button.setAttribute('aria-pressed', String(editor.isActive(action)));
        }
    }

    function report(message, error = false) {
        status.textContent = message;
        status.toggleAttribute('data-error', error);
    }

    function editFundraiserForm(position = null) {
        if (busy || !htmlPanel.hidden) return;
        if (position === null) {
            editor.state.doc.descendants((node, offset) => {
                if (position === null && node.type.name === 'fundraiserForm') position = offset;
            });
        }
        const existing = position === null ? null : editor.state.doc.nodeAt(position);
        const caret = editor.state.selection.head;
        const language = source.form.querySelector('[name$="[language]"]').value;
        formBuilder.open(existing?.attrs.definition, Boolean(existing), language, definition => {
            if (existing) {
                return editor.commands.command(({ tr }) => {
                    tr.setNodeAttribute(position, 'definition', definition);
                    return true;
                });
            }
            return editor.commands.insertContentAt(caret, { type: 'fundraiserForm', attrs: { definition } });
        });
    }

    if (formButton) formButton.addEventListener('click', () => editFundraiserForm());

    function applySource() {
        if (htmlSource.value === initialHtml) return;
        editor.commands.setContent(initialContent(htmlSource.value));
        initialHtml = htmlSource.value;
    }

    htmlToggle.addEventListener('click', () => {
        const showSource = htmlPanel.hidden;
        if (showSource) {
            const template = document.createElement('template');
            template.innerHTML = editor.getHTML();
            initialHtml = [...template.content.children].map(block => block.outerHTML).join('\n');
            htmlSource.value = initialHtml;
            linkPanel.hidden = true;
        } else {
            applySource();
        }

        surface.hidden = showSource;
        htmlPanel.hidden = !showSource;
        htmlToggle.setAttribute('aria-pressed', String(showSource));
        refreshTools(editor);
        if (showSource) htmlSource.focus();
        else editor.commands.focus();
    });

    const fullscreenIcon = fullscreenToggle.querySelector('use');
    const iconPath = fullscreenIcon.getAttribute('href').split('#')[0];
    function updateFullscreenButton() {
        const label = fullscreen.open ? 'Exit fullscreen' : 'Enter fullscreen';
        fullscreenToggle.setAttribute('aria-label', label);
        fullscreenToggle.title = label;
        fullscreenIcon.setAttribute('href', iconPath + (fullscreen.open ? '#minimize' : '#maximize'));
        fullscreenToggle.focus({ preventScroll: true });
    }

    fullscreenToggle.addEventListener('click', () => {
        if (fullscreen.open) {
            fullscreen.close();
        } else {
            fullscreen.append(shell);
            fullscreen.showModal();
            updateFullscreenButton();
        }
    });
    fullscreen.addEventListener('close', () => {
        fullscreen.before(shell);
        updateFullscreenButton();
    });

    async function upload(file) {
        validateImage(file);
        const data = new FormData();
        data.set('image', file);
        const response = await fetch(region.dataset.uploadUrl, {
            method: 'POST',
            headers: { 'X-CSRF-Token': region.dataset.uploadToken },
            body: data,
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok || typeof result.src !== 'string') {
            throw new Error(result.error ?? 'The image could not be uploaded. Try signing in again.');
        }

        return result.src;
    }

    function queueImage(uploads, readFile) {
        const id = String(++nextUploadId);
        uploads.push({ id, readFile });

        return id;
    }

    function markImageForUpload(image, uploads, readFile) {
        const placeholder = document.createElement('span');
        placeholder.dataset.pendingImage = queueImage(uploads, readFile);
        for (const name of ['alt', 'title', 'width', 'height']) {
            if (image.hasAttribute(name)) placeholder.setAttribute(name, image.getAttribute(name));
        }
        image.replaceWith(placeholder);
    }

    function finishImage(id, src) {
        const { state, view } = editor;
        let position = null;
        state.doc.descendants((node, offset) => {
            if (node.attrs.uploadId === id) position = offset;
        });
        if (position === null) return;

        // Keep upload results out of the undo history. The original insertion is a single edit.
        const transaction = state.tr.setMeta('addToHistory', false);
        if (src) {
            transaction.setNodeAttribute(position, 'src', src).setNodeAttribute(position, 'uploadId', null);
        } else {
            transaction.delete(position, position + 1);
        }
        view.dispatch(transaction);
    }

    async function insertWhileBusy(message, prepare, position = editor.state.selection) {
        if (busy) return;
        busy = true;
        const range = typeof position === 'number' ? position : { from: position.from, to: position.to };
        const active = document.activeElement;
        let uploads = [];
        editor.setEditable(false, false);
        linkPanel.hidden = true;
        for (const button of saveButtons) button.disabled = true;
        refreshTools(editor);
        report(message);

        try {
            const { content, uploads: pending, note = '', skipped = false } = await prepare();
            uploads = pending;
            if (!editor.commands.insertContentAt(range, content)) throw new Error('The content could not be inserted.');

            let failures = 0;
            let lastError = '';
            if (uploads.length) report('Uploading images…');
            for (const { id, readFile } of uploads) {
                let src;
                try {
                    src = await upload(await readFile());
                } catch (error) {
                    failures++;
                    lastError = error.message;
                }
                finishImage(id, src);
            }
            const result = failures > 1 ? `${failures} images couldn’t be uploaded.` : lastError;
            report([result, note].filter(Boolean).join(' '), failures > 0 || skipped);
        } catch (error) {
            for (const { id } of uploads) finishImage(id);
            report(error.message || 'The content could not be inserted.', true);
        } finally {
            busy = false;
            source.value = editor.getHTML();
            for (const button of saveButtons) button.disabled = false;
            editor.setEditable(true, false);
            refreshTools(editor);
            if (document.activeElement === active || document.activeElement === document.body) editor.commands.focus();
        }
    }

    function insertFiles(files, position) {
        insertWhileBusy('Uploading images…', () => {
            const uploads = [];
            const content = files.map(file => ({
                type: 'image',
                attrs: { uploadId: queueImage(uploads, () => file), alt: '' },
            }));

            return { content, uploads };
        }, position);
    }

    function paste(clipboard) {
        const files = [...(clipboard?.files ?? [])].filter(file => file.type.startsWith('image/'));
        const html = clipboard?.getData('text/html') ?? '';
        if (!/<(?:img|v:imagedata)\b/i.test(html)) {
            if (!html && files.length) {
                insertFiles(files);

                return true;
            }
            if (files.length) {
                report('Some images weren’t placed by the clipboard. Use Import a document to preserve their positions.', true);
            }

            return false;
        }

        const content = cleanClipboard(html);
        const images = [...content.querySelectorAll('img')];
        if (!images.length && /<v:imagedata\b/i.test(html)) {
            report('Some images weren’t placed by the clipboard. Use Import a document to preserve their positions.', true);
        }
        const missing = images.filter(image => !image.getAttribute('src'));
        const isEmbedded = src => /^data:image\//i.test(src ?? '');
        const hasEmbedded = images.some(image => isEmbedded(image.getAttribute('src')));
        if (!missing.length && !hasEmbedded) return false;

        insertWhileBusy('Preparing pasted content…', () => {
            const uploads = [];
            const recover = !hasEmbedded && missing.length === files.length;
            let nextFile = 0;
            for (const image of images) {
                const src = image.getAttribute('src');
                if (isEmbedded(src)) {
                    markImageForUpload(image, uploads, async () => {
                        if (src.length > imageByteLimit * 1.4) throw new Error('A pasted image is too large.');
                        const blob = await (await fetch(src)).blob();

                        return new File([blob], 'pasted-image', { type: blob.type });
                    });
                } else if (!src && recover) {
                    const file = files[nextFile++];
                    markImageForUpload(image, uploads, () => file);
                } else if (!src) {
                    image.remove();
                }
            }

            const skipped = !recover && missing.length > 0;
            return {
                content: content.innerHTML,
                uploads,
                skipped,
                note: skipped ? 'Some pasted images couldn’t be used. Import the Word file or insert the images separately.' : '',
            };
        });

        return true;
    }

    function importWord(file, position) {
        insertWhileBusy('Importing Word document…', async () => {
            const { readWord } = await import('./word-import.mjs');
            const { html, embeddedImages } = await readWord(file, validateImage);
            const content = cleanFragment(html);
            const uploads = [];
            for (const image of content.querySelectorAll('img')) {
                const embedded = embeddedImages.get(image.getAttribute('src'));
                markImageForUpload(image, uploads, () => {
                    if (!embedded) throw new Error('A Word image could not be read.');

                    return embedded;
                });
            }

            return { content: content.innerHTML, uploads, note: 'Word content inserted. Review it before saving.' };
        }, position);
    }

    const actions = {
        bold: chain => chain.toggleBold(),
        italic: chain => chain.toggleItalic(),
        underline: chain => chain.toggleUnderline(),
        strike: chain => chain.toggleStrike(),
        bulletList: chain => chain.toggleBulletList(),
        orderedList: chain => chain.toggleOrderedList(),
        blockquote: chain => chain.toggleBlockquote(),
        undo: chain => chain.undo(),
        redo: chain => chain.redo(),
    };
    for (const button of formats) {
        button.addEventListener('click', () => {
            const action = button.dataset.format;
            if (action === 'link') {
                linkPanel.hidden = false;
                linkUrl.value = editor.getAttributes('link').href ?? '';
                linkUrl.focus();
            } else {
                actions[action](editor.chain().focus()).run();
            }
        });
    }
    blockStyle.addEventListener('change', () => {
        const level = Number(blockStyle.value);
        const chain = editor.chain().focus();
        (level ? chain.setHeading({ level }) : chain.setParagraph()).run();
    });
    const closeLink = () => { linkPanel.hidden = true; editor.commands.focus(); };
    find('[data-link-apply]').addEventListener('click', () => {
        const href = linkUrl.value.trim();
        if (!/^(?:https?:\/\/[^/]|mailto:[^\s]|tel:[+\d]|\/(?!\/)|#)/i.test(href)) {
            report('Enter a valid website address, email link or page link.', true);
            return;
        }
        const chain = editor.chain().focus();
        if (editor.state.selection.empty && !editor.isActive('link')) {
            chain.insertContent({ type: 'text', text: href, marks: [{ type: 'link', attrs: { href } }] }).run();
        } else {
            chain.extendMarkRange('link').setLink({ href }).run();
        }
        report('');
        closeLink();
    });
    linkUrl.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        find('[data-link-apply]').click();
    });
    find('[data-link-remove]').addEventListener('click', () => {
        editor.chain().focus().extendMarkRange('link').unsetLink().run();
        closeLink();
    });
    find('[data-link-cancel]').addEventListener('click', closeLink);
    find('[data-alt-apply]').addEventListener('click', () => {
        editor.chain().focus().updateAttributes('image', { alt: altText.value.trim() }).run();
    });
    altText.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        find('[data-alt-apply]').click();
    });

    const imageInput = find('[data-image-file]');
    const wordInput = find('[data-word-file]');
    find('[data-pick-image]').addEventListener('click', () => { if (!busy) imageInput.click(); });
    find('[data-pick-word]').addEventListener('click', () => { if (!busy) wordInput.click(); });
    imageInput.addEventListener('change', () => {
        if (imageInput.files.length) insertFiles([...imageInput.files]);
        imageInput.value = '';
    });
    wordInput.addEventListener('change', () => {
        if (wordInput.files.length) importWord(wordInput.files[0]);
        wordInput.value = '';
    });
    const thumbnailInput = source.form.querySelector('[data-thumbnail-input]');
    const thumbnail = source.form.querySelector('[data-thumbnail-preview]');
    if (thumbnailInput && thumbnail) {
        const savedThumbnail = thumbnail.getAttribute('src');
        let previewUrl;
        thumbnailInput.addEventListener('change', () => {
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            const file = thumbnailInput.files[0];
            previewUrl = file && imageTypes.has(file.type) ? URL.createObjectURL(file) : null;
            const src = previewUrl ?? savedThumbnail;
            if (src) thumbnail.src = src;
            else thumbnail.removeAttribute('src');
            thumbnail.hidden = !src;
        });
    }
    source.form.addEventListener('submit', event => {
        const editingSource = !htmlPanel.hidden;
        if (editingSource) applySource();
        if (busy || editor.isEmpty) {
            event.preventDefault();
            report(busy ? 'Wait until the upload finishes.' : 'Enter the ' + contentType + ' body.', true);
            if (editingSource) htmlSource.focus();
            else if (!busy) editor.commands.focus();
        }
    });
    source.required = false;
    source.hidden = true;
    shell.hidden = false;
    refreshTools(editor);
}
