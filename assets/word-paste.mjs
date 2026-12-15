const wordMarkup = /\bmso-[\w-]+\s*:|\bWord\.Document\b|\b(?:Mso(?:Normal|Heading|Title|List|Table)|WordSection\d)|<v:imagedata\b/i;
const listStyle = /(?:^|;)\s*mso-list\s*:\s*([\w-]+)\s+level([1-9])(?:\s+(lfo\d+))?\b/i;
const listMarker = /(?:^|;)\s*mso-list\s*:\s*ignore\b/i;
const embeddedImage = /^data:image\/(?:jpeg|png|webp);base64,/i;

function officeElements(root, name) {
    return [...root.querySelectorAll('*')].filter(node => node.tagName.toLowerCase() === name);
}

export function normalizeWordPaste(html, document) {
    if (!wordMarkup.test(html)) return html;

    // Parse the clipboard into inert markup. The editor sanitizes the result before insertion.
    const template = document.createElement('template');
    template.innerHTML = html;
    const root = template.content;
    normalizeLists(root, document);

    for (const paragraph of root.querySelectorAll('p')) {
        if (paragraph.parentElement?.localName === 'li') continue;
        const style = paragraph.getAttribute('style') ?? '';
        const heading = paragraph.className.match(/\b(?:Mso)?Heading([1-9])\b/i)?.[1]
            ?? style.match(/\bmso-(?:style-name\s*:\s*["']?\s*heading\s+|outline-level\s*:\s*)([1-9])\b/i)?.[1];
        if (heading || /\bMsoTitle\b/i.test(paragraph.className)) {
            const level = Math.max(2, Math.min(4, Number(heading ?? 2)));
            const replacement = document.createElement('h' + level);
            replacement.append(...paragraph.childNodes);
            paragraph.replaceWith(replacement);
        }
    }

    for (const node of officeElements(root, 'o:p')) {
        node.replaceWith(...(node.textContent.trim() ? node.childNodes : []));
    }
    for (const cell of root.querySelectorAll('thead td')) {
        const header = document.createElement('th');
        for (const attribute of ['colspan', 'rowspan']) {
            if (cell.hasAttribute(attribute)) header.setAttribute(attribute, cell.getAttribute(attribute));
        }
        header.append(...cell.childNodes);
        cell.replaceWith(header);
    }
    for (const part of root.querySelectorAll('table, tr, td, th, col, colgroup')) {
        for (const attribute of ['width', 'height', 'style', 'border', 'cellspacing', 'cellpadding']) {
            part.removeAttribute(attribute);
        }
    }

    normalizeImages(root, document);

    return template.innerHTML;
}

function normalizeLists(root, document) {
    const definitions = new Map();
    for (const style of root.querySelectorAll('style')) {
        for (const [, id, level, body] of style.textContent.matchAll(/@list\s+([\w-]+):level([1-9])\s*\{([^}]*)\}/gi)) {
            const format = body.match(/mso-level-number-format\s*:\s*([\w-]+)/i)?.[1].toLowerCase();
            definitions.set(id.toLowerCase() + ':' + level, format === 'bullet' ? 'ul' : 'ol');
        }
    }

    for (const block of [root, ...root.querySelectorAll('div, section, blockquote, td, th')]) {
        const stack = [];
        let group = null;
        for (const paragraph of [...block.childNodes]) {
            if (paragraph.nodeType === 8 || (paragraph.nodeType === 3 && !paragraph.textContent.trim())) continue;
            const match = paragraph.localName === 'p' && (paragraph.getAttribute('style') ?? '').match(listStyle);
            if (!match) {
                stack.length = 0;
                group = null;
                continue;
            }

            const [, listId, wordLevel, override = ''] = match;
            const id = listId.toLowerCase();
            const level = Number(wordLevel);
            const key = id + ':' + override.toLowerCase();
            if (key !== group) stack.length = 0;
            group = key;

            const markers = [...paragraph.querySelectorAll('[style]')].filter(node => listMarker.test(node.getAttribute('style')));
            const marker = markers[0]?.textContent.trim() ?? '';
            const kind = definitions.get(id + ':' + wordLevel) ?? (/^[a-z0-9]+[.)]/i.test(marker) ? 'ol' : 'ul');
            while (stack.length && (stack.at(-1).level > level
                || (stack.at(-1).level === level && stack.at(-1).list.localName !== kind))) {
                stack.pop();
            }
            if (!stack.length || stack.at(-1).level < level) {
                const list = document.createElement(kind);
                const start = marker.match(/^(\d{1,9})[.)]$/)?.[1];
                if (kind === 'ol' && Number(start) > 1) list.setAttribute('start', start);
                if (stack.length) stack.at(-1).item.append(list);
                else paragraph.before(list);
                stack.push({ level, list, item: null });
            }

            const current = stack.at(-1);
            const item = document.createElement('li');
            for (const node of markers) node.remove();
            item.append(paragraph);
            current.list.append(item);
            current.item = item;
        }
    }
}

function normalizeImages(root, document) {
    const fallbackImages = new Map();
    for (const image of root.querySelectorAll('img')) {
        const shapes = image.getAttribute('v:shapes');
        if (shapes) {
            for (const id of shapes.split(/\s+/)) fallbackImages.set(id, image);
        }
    }
    function convert(image, shape) {
        const id = shape?.id;
        const alt = image.getAttribute('alt') ?? shape?.getAttribute('alt') ?? '';
        const source = image.getAttribute('src') ?? '';
        const fallback = fallbackImages.get(id);
        if (fallback) {
            if (!fallback.getAttribute('alt')) fallback.setAttribute('alt', alt);
            if (!embeddedImage.test(fallback.getAttribute('src') ?? '') && embeddedImage.test(source)) {
                fallback.setAttribute('src', source);
            }
            return null;
        }

        const placeholder = document.createElement('img');
        placeholder.setAttribute('alt', alt);
        if (embeddedImage.test(source)) placeholder.setAttribute('src', source);
        if (id) fallbackImages.set(id, placeholder);

        return placeholder;
    }

    function shapeOf(image) {
        let shape = image.parentElement;
        while (shape && shape.tagName.toLowerCase() !== 'v:shape') shape = shape.parentElement;
        return shape;
    }

    for (const image of officeElements(root, 'v:imagedata')) {
        const shape = shapeOf(image);
        const replacement = convert(image, shape);
        if (replacement) (shape ?? image).replaceWith(replacement);
    }
    const comments = document.createTreeWalker(root, document.defaultView.NodeFilter.SHOW_COMMENT);
    for (let comment = comments.nextNode(); comment; comment = comments.nextNode()) {
        if (!/\[if[^\]]*\bvml\b[^\]]*\]>.*<v:imagedata\b/is.test(comment.data)) continue;
        const fallback = document.createElement('template');
        fallback.innerHTML = comment.data;
        for (const image of officeElements(fallback.content, 'v:imagedata')) {
            const replacement = convert(image, shapeOf(image));
            if (replacement) comment.before(replacement);
        }
    }

    for (const image of root.querySelectorAll('img')) {
        // Word can supply a disk path or remote URL. Use only actual clipboard bytes.
        if (!embeddedImage.test(image.getAttribute('src') ?? '')) image.removeAttribute('src');
        image.removeAttribute('srcset');
    }
}
