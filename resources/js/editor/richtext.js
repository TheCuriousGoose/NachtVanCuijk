/* What typing in the page needs beyond the browser: clean pasting, placeholders, bold and links. */
import { plainFromDom, tokenElement } from './markdown.js';

export const changed = (field) => field.dispatchEvent(new field.ownerDocument.defaultView.Event('input', { bubbles: true }));

export function selectionIn(field) {
    const selection = field.ownerDocument.getSelection();

    if (!selection.rangeCount) {
        return null;
    }

    const range = selection.getRangeAt(0);

    return field.contains(range.commonAncestorContainer) ? range : null;
}

export function restoreSelection(field, range) {
    field.focus({ preventScroll: true });

    if (range && field.contains(range.commonAncestorContainer)) {
        const selection = field.ownerDocument.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    } else {
        caretToEnd(field);
    }
}

export function caretToEnd(field) {
    const document = field.ownerDocument;
    let inner = field;

    // Into the last paragraph or list item, not behind it.
    while (inner.lastElementChild && /^(P|DIV|UL|OL|LI|H[1-6])$/.test(inner.lastElementChild.nodeName)) {
        inner = inner.lastElementChild;
    }

    const range = document.createRange();
    range.selectNodeContents(inner);

    if (inner.lastChild?.nodeName === 'BR') {
        range.setEndBefore(inner.lastChild);
    }

    range.collapse(false);
    const selection = document.getSelection();
    selection.removeAllRanges();
    selection.addRange(range);
}

function insertNode(field, node) {
    const range = selectionIn(field);

    if (!range) {
        return;
    }

    range.deleteContents();
    range.insertNode(node);
    range.setStartAfter(node);
    range.collapse(true);
    const selection = field.ownerDocument.getSelection();
    selection.removeAllRanges();
    selection.addRange(range);
}

export function insertToken(field, token, tokenValue) {
    insertNode(field, tokenElement(token, field.ownerDocument, tokenValue));
    changed(field);
}

/** Plain text only; {placeholders} in it become chips again. */
export function insertPlain(field, text, { tokens, tokenValue, rich }) {
    const document = field.ownerDocument;
    const clean = text.replace(/\r\n?/g, '\n').replace(/\t/g, ' ');
    const lines = rich ? clean.split('\n') : [clean.replace(/\s*\n\s*/g, ' ')];
    const pattern = tokens.length ? new RegExp(`(${tokens.map((token) => token.replace(/[{}]/g, '\\$&')).join('|')})`) : null;
    let blank = false;

    lines.forEach((line, index) => {
        if (index > 0) {
            if (line.trim() === '') {
                blank = true;

                return;
            }

            // An empty line starts a paragraph, a single new line stays within it.
            document.execCommand(blank ? 'insertParagraph' : 'insertLineBreak');
            blank = false;
        }

        (pattern ? line.split(pattern) : [line]).forEach((part) => {
            if (tokens.includes(part)) {
                insertNode(field, tokenElement(part, document, tokenValue));
            } else if (part !== '') {
                document.execCommand('insertText', false, part);
            }
        });
    });

    changed(field);
}

/** The selected text with placeholders as {datum}, so that copying never turns them into fixed words. */
export function selectedText(field) {
    const range = selectionIn(field);

    if (!range || range.collapsed) {
        return null;
    }

    const holder = field.ownerDocument.createElement('div');
    holder.append(range.cloneContents());

    return wordsOf(holder);
}

/** The words of copied content: an empty line between paragraphs, one line per list item. */
function wordsOf(element) {
    const parts = [];
    let loose = null;

    for (const child of [...element.childNodes]) {
        if (child.nodeType === 1 && /^(P|DIV|UL|OL|LI|H[1-6])$/.test(child.nodeName)) {
            loose = null;
            parts.push({ item: child.nodeName === 'LI', words: wordsOf(child) });
        } else {
            if (!loose) {
                loose = element.ownerDocument.createElement('span');
                parts.push({ item: false, holder: loose });
            }

            loose.append(child);
        }
    }

    return parts
        .map((part) => ({ item: part.item, words: part.holder ? plainFromDom(part.holder) : part.words }))
        .filter((part) => part.words.trim() !== '' || parts.length === 1)
        .reduce((text, part, index, all) => text + (index === 0 ? '' : part.item && all[index - 1].item ? '\n' : '\n\n') + part.words, '');
}

export function format(field, command) {
    field.ownerDocument.execCommand('styleWithCSS', false, false);
    field.ownerDocument.execCommand(command);
    changed(field);
}

/** The element around the cursor that matches, inside the field. */
function around(field, selector) {
    const node = selectionIn(field)?.startContainer;
    const found = (node?.nodeType === 1 ? node : node?.parentElement)?.closest(selector);

    return found && found !== field && field.contains(found) ? found : null;
}

/** Turns the line with the cursor into a subheading, or a subheading back into text. */
export function toggleHeading(field) {
    if (!selectionIn(field) || around(field, 'li')) {
        return;
    }

    field.ownerDocument.execCommand('formatBlock', false, around(field, 'h2, h3, h4, h5, h6') ? 'p' : 'h2');
    changed(field);
}

export function toggleList(field) {
    if (!selectionIn(field)) {
        return;
    }

    if (around(field, 'h2, h3, h4, h5, h6')) {
        field.ownerDocument.execCommand('formatBlock', false, 'p');
    }

    format(field, 'insertUnorderedList');
}

export function linkAt(field, range) {
    if (!range) {
        return null;
    }

    const element = (node) => (node.nodeType === 1 ? node : node.parentElement);
    const inside = element(range.startContainer).closest('a');

    if (inside && field.contains(inside) && inside !== field) {
        return inside;
    }

    return [...field.querySelectorAll('a')].find((link) => range.intersectsNode(link) && !range.collapsed) ?? null;
}

/** An address as people type it: "nachtvancuijk.nl" or "naam@school.nl" work too. */
export function tidyUrl(value) {
    const url = value.trim();

    if (url === '' || /^(\/|https?:\/\/|mailto:)/i.test(url)) {
        return url;
    }

    if (/^[^\s@/]+@[^\s@/]+\.[a-z]{2,}$/i.test(url)) {
        return `mailto:${url}`;
    }

    return /^[^\s/:]+\.[a-z]{2,}(\/\S*)?$/i.test(url) ? `https://${url}` : url;
}

// {discord} and the like stand for an address from the settings.
export const isSafeUrl = (url) => /^(\{(discord|instagram|facebook|email)\}|mailto:\{email\}|(\/(?![/\\])|https?:\/\/|mailto:)\S*)$/i.test(url);

export function setLink(field, range, url) {
    const document = field.ownerDocument;
    restoreSelection(field, range);
    const existing = linkAt(field, selectionIn(field));

    if (existing) {
        existing.setAttribute('href', url);
    } else if (selectionIn(field).collapsed) {
        const link = document.createElement('a');
        link.setAttribute('href', url);
        link.setAttribute('tabindex', '-1');
        link.textContent = url.replace(/^mailto:/, '');
        insertNode(field, link);
    } else {
        document.execCommand('createLink', false, url);
        field.querySelectorAll('a').forEach((link) => link.setAttribute('tabindex', '-1'));
    }

    changed(field);
}

export function removeLink(field, range) {
    restoreSelection(field, range);
    const link = linkAt(field, selectionIn(field));

    if (link) {
        link.replaceWith(...link.childNodes);
        changed(field);
    }
}
