/*
 * The stored texts are a small piece of Markdown: paragraphs, subheadings, bold, italic, links,
 * simple lists, line breaks and {placeholders}. This module reads it, writes it and converts it to and from the
 * editable DOM. The rule that matters most: a paragraph nobody changed is written back exactly as
 * it was, byte for byte. It has no dependencies, so node can test it.
 */

const PUNCTUATION = /[!-/:-@[-`{-~\p{P}\p{S}]/u;
const ASCII_PUNCTUATION = /[!-/:-@[-`{-~]/;
const ALNUM = /[\p{L}\p{N}]/u;
const LIST_LINE = /^ {0,3}([-*+]|\d{1,9}[.)])(?:[ \t]+|$)/;

// A subheading; one without words is left to the plain text field.
const HEADING = /^ {0,3}(#{1,6})[ \t]+(?=[^ \t#])(.*?)(?:[ \t]+#+)?[ \t]*$/;
const HEADING_START = /^ {0,3}#{1,6}(?:[ \t]|$)/;

/** Markdown this editor cannot show in place. Such a text is edited as plain source instead. */
const UNSUPPORTED = [
    /^ {0,3}>/m, // quote
    /^ {0,3}(?:```|~~~)/m, // code fence
    /^(?: {4}|\t)/m, // indented code or nested list
    /^ {0,3}(?:=+|-{2,})[ \t]*$/m, // underlined heading or rule
    /^ {0,3}(?:(?:\*[ \t]*){3,}|(?:_[ \t]*){3,}|(?:-[ \t]*){3,})$/m, // rule
    /^[ \t]*\|?[ \t]*:?-{1,}:?[ \t]*\|/m, // table
    /^ {0,3}\[[^\]\n]+\]:/m, // link reference
    /(?<!\\)`/, // code
    /~~/, // struck through
    /(?<!\\)<[a-z!/?]/i, // html or <address>
    /(?<!\\)&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);/i, // entity
    /(?<!\\)!\[/, // picture
    /\]\[[^\]\n]*\]/, // reference link
];

export function isSupported(raw) {
    const text = String(raw ?? '').replace(/\r\n?/g, '\n');

    if (UNSUPPORTED.some((pattern) => pattern.test(text))) {
        return false;
    }

    // A list glued to a paragraph, or list items that run over several lines.
    return text.split(/\n[ \t]*\n/).every((chunk) => {
        const lines = chunk.split('\n').filter((line) => line.trim() !== '');
        const listed = lines.filter((line) => LIST_LINE.test(line)).length;

        // A subheading stands alone between empty lines.
        if (lines.some((line) => HEADING_START.test(line))) {
            return lines.length === 1 && HEADING.test(lines[0]);
        }

        return listed === 0 || listed === lines.length;
    });
}

/* Reading ------------------------------------------------------------------------------------- */

function flanking(source, start, end) {
    const before = start === 0 ? ' ' : source[start - 1];
    const after = end >= source.length ? ' ' : source[end];
    const beforeSpace = /\s/.test(before);
    const afterSpace = /\s/.test(after);
    const beforePunct = PUNCTUATION.test(before);
    const afterPunct = PUNCTUATION.test(after);
    const left = !afterSpace && (!afterPunct || beforeSpace || beforePunct);
    const right = !beforeSpace && (!beforePunct || afterSpace || afterPunct);

    if (source[start] === '_') {
        return { canOpen: left && (!right || beforePunct), canClose: right && (!left || afterPunct) };
    }

    return { canOpen: left, canClose: right };
}

/** Reads "(url "title")" after a link text; returns null when there is no complete destination. */
function destination(source, start) {
    if (source[start] !== '(') {
        return null;
    }

    let i = start + 1;
    const skip = () => {
        while (/[ \t\n]/.test(source[i] ?? '')) {
            i += 1;
        }
    };

    skip();
    let url = '';

    if (source[i] === '<') {
        const close = source.indexOf('>', i);

        if (close === -1) {
            return null;
        }

        url = source.slice(i + 1, close);
        i = close + 1;
    } else {
        let depth = 0;

        for (; i < source.length; i += 1) {
            const char = source[i];

            if (char === '\\' && ASCII_PUNCTUATION.test(source[i + 1] ?? '')) {
                url += source[i + 1];
                i += 1;
                continue;
            }

            if (/\s/.test(char) || (char === ')' && depth === 0)) {
                break;
            }

            depth += char === '(' ? 1 : char === ')' ? -1 : 0;
            url += char;
        }
    }

    skip();
    let title = null;

    if (source[i] === '"' || source[i] === "'") {
        const close = source.indexOf(source[i], i + 1);

        if (close === -1) {
            return null;
        }

        title = source.slice(i + 1, close);
        i = close + 1;
        skip();
    }

    return source[i] === ')' ? { url, title, end: i + 1 } : null;
}

function emphasis(nodes) {
    let i = 0;

    while (i < nodes.length) {
        const closer = nodes[i];

        if (closer.type !== 'delim' || !closer.canClose) {
            i += 1;
            continue;
        }

        let j = i - 1;

        for (; j >= 0; j -= 1) {
            const opener = nodes[j];

            if (opener.type !== 'delim' || opener.char !== closer.char || !opener.canOpen) {
                continue;
            }

            const odd = (opener.canClose || closer.canOpen) && (opener.length + closer.length) % 3 === 0
                && !(opener.length % 3 === 0 && closer.length % 3 === 0);

            if (!odd) {
                break;
            }
        }

        if (j < 0) {
            i += 1;
            continue;
        }

        const opener = nodes[j];
        const use = opener.count >= 2 && closer.count >= 2 ? 2 : 1;
        const node = { type: use === 2 ? 'strong' : 'em', marker: closer.char.repeat(use), children: flatten(nodes.slice(j + 1, i)) };

        opener.count -= use;
        closer.count -= use;
        nodes.splice(j + 1, i - j - 1, node);
        i = j + 2;

        if (opener.count === 0) {
            nodes.splice(j, 1);
            i -= 1;
        }

        if (closer.count === 0) {
            nodes.splice(i, 1);
        }
    }

    return flatten(nodes);
}

/** Turns what is left of the delimiters and brackets into text and joins neighbouring text. */
function flatten(nodes) {
    const out = [];

    for (const node of nodes) {
        let next = node;

        if (node.type === 'delim') {
            next = { type: 'text', value: node.char.repeat(node.count) };
        } else if (node.type === 'bracket') {
            next = { type: 'text', value: '[' };
        }

        const last = out[out.length - 1];

        if (next.type === 'text' && last?.type === 'text') {
            last.value += next.value;
        } else {
            out.push(next.type === 'text' ? { type: 'text', value: next.value } : next);
        }
    }

    return out;
}

export function parseInline(source, tokens = []) {
    const nodes = [];
    let text = '';
    const flush = () => {
        if (text !== '') {
            nodes.push({ type: 'text', value: text });
            text = '';
        }
    };
    let i = 0;

    while (i < source.length) {
        const char = source[i];

        if (char === '\\' && source[i + 1] === '\n') {
            flush();
            nodes.push({ type: 'break', marker: '\\\n' });
            i += 2;
        } else if (char === '\\' && ASCII_PUNCTUATION.test(source[i + 1] ?? '')) {
            text += source[i + 1];
            i += 2;
        } else if (char === '\n' && / {2,}$/.test(text)) {
            const spaces = text.match(/ +$/)[0];
            text = text.slice(0, -spaces.length);
            flush();
            nodes.push({ type: 'break', marker: `${spaces}\n` });
            i += 1;
        } else if (char === '{') {
            const token = tokens.find((candidate) => source.startsWith(candidate, i));

            if (token) {
                flush();
                nodes.push({ type: 'token', token });
                i += token.length;
            } else {
                text += char;
                i += 1;
            }
        } else if (char === '*' || char === '_') {
            let end = i;

            while (source[end] === char) {
                end += 1;
            }

            flush();
            nodes.push({ type: 'delim', char, count: end - i, length: end - i, ...flanking(source, i, end) });
            i = end;
        } else if (char === '[') {
            flush();
            nodes.push({ type: 'bracket' });
            i += 1;
        } else if (char === ']') {
            flush();
            let at = nodes.length - 1;

            while (at >= 0 && nodes[at].type !== 'bracket') {
                at -= 1;
            }

            const target = at >= 0 && !nodes[at].dead ? destination(source, i + 1) : null;

            if (target) {
                const children = emphasis(nodes.splice(at + 1));
                nodes.splice(at, 1, { type: 'link', href: target.url, title: target.title, children });
                // A link cannot hold a link.
                nodes.forEach((node) => {
                    if (node.type === 'bracket') {
                        node.dead = true;
                    }
                });
                i = target.end;
            } else {
                if (at >= 0) {
                    nodes[at] = { type: 'text', value: '[' };
                }

                text += ']';
                i += 1;
            }
        } else {
            text += char;
            i += 1;
        }
    }

    flush();

    return emphasis(nodes);
}

function readBlock(source, tokens) {
    const lines = source.split('\n');
    const heading = lines.length === 1 ? lines[0].match(HEADING) : null;

    if (heading) {
        return { type: 'heading', level: heading[1].length, inlines: trim(parseInline(heading[2], tokens)) };
    }

    if (lines.every((line) => LIST_LINE.test(line))) {
        const marker = lines[0].match(LIST_LINE)[1];
        const ordered = /\d/.test(marker);

        return {
            type: 'list',
            ordered,
            marker: ordered ? marker.slice(-1) : marker,
            start: ordered ? parseInt(marker, 10) : 1,
            items: lines.map((line) => trim(parseInline(line.replace(LIST_LINE, ''), tokens))),
        };
    }

    return { type: 'p', inlines: trim(parseInline(source, tokens)) };
}

/** Spaces around a paragraph mean nothing in Markdown. */
export function trim(inlines) {
    const out = inlines.map((node) => (node.type === 'text' ? { ...node } : node));

    while (out.length && (out[0].type === 'break' || (out[0].type === 'text' && out[0].value.trim() === ''))) {
        out.shift();
    }

    while (out.length && (out.at(-1).type === 'break' || (out.at(-1).type === 'text' && out.at(-1).value.trim() === ''))) {
        out.pop();
    }

    if (out[0]?.type === 'text') {
        out[0].value = out[0].value.replace(/^[ \t\n]+/, '');
    }

    if (out.at(-1)?.type === 'text') {
        out.at(-1).value = out.at(-1).value.replace(/[ \t\n]+$/, '');
    }

    return out;
}

export function parse(raw, tokens = []) {
    const eol = String(raw ?? '').includes('\r\n') ? '\r\n' : '\n';
    let text = String(raw ?? '').replace(/\r\n?/g, '\n');
    const prefix = text.match(/^(?:[ \t]*\n)*/)[0];
    text = text.slice(prefix.length);
    const suffix = text.match(/\s*$/)[0];
    text = text.slice(0, text.length - suffix.length);
    const parts = text === '' ? [] : text.split(/(\n(?:[ \t]*\n)+)/);
    const blocks = [];

    for (let i = 0; i < parts.length; i += 2) {
        blocks.push({ ...readBlock(parts[i], tokens), source: parts[i], sep: i === 0 ? '' : parts[i - 1] });
    }

    return { eol, prefix, suffix, blocks };
}

/* Writing ------------------------------------------------------------------------------------- */

/** Backslashes only where Markdown would otherwise read a character as formatting. */
function escapeText(value, lineStart, nextChar, prevChar) {
    // Web and e-mail addresses become links by themselves; a backslash would break them.
    const addresses = /(?:https?:\/\/|www\.)[^\s<]+|[\w.+-]+@[\w-]+\.[\w.-]+/g;
    const safe = [...value.matchAll(addresses)].map((match) => [match.index, match.index + match[0].length]);
    let out = '';

    for (let i = 0; i < value.length; i += 1) {
        const char = value[i];
        const before = i > 0 ? value[i - 1] : prevChar;
        const after = i + 1 < value.length ? value[i + 1] : nextChar;
        const atStart = i === 0 ? lineStart : value[i - 1] === '\n';
        const rest = value.slice(i);
        let escape = false;

        if (!safe.some(([from, to]) => i >= from && i < to)) {
            const spaced = (!before || /\s/.test(before)) && (!after || /\s/.test(after));

            if (char === '\\') {
                escape = after === '' || after === '\n' || ASCII_PUNCTUATION.test(after ?? '');
            } else if (char === '`') {
                escape = true;
            } else if (char === '*') {
                escape = !spaced;
            } else if (char === '_') {
                escape = !spaced && !(ALNUM.test(before || ' ') && ALNUM.test(after || ' '));
            } else if (char === ']') {
                escape = after === '(' || after === '[' || (after === ':' && /(^|\n)\s{0,3}\[[^\]\n]*$/.test(value.slice(0, i)));
            } else if (char === '<') {
                escape = /[a-z!/?]/i.test(after ?? '');
            } else if (char === '&') {
                escape = /^&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);/i.test(rest);
            } else if (char === '~') {
                escape = after === '~' || before === '~';
            }

            if (atStart && !escape) {
                escape = (char === '#' && /^#{1,6}(\s|$)/.test(rest))
                    || char === '>'
                    || ((char === '-' || char === '+') && /^[-+](\s|$)/.test(rest))
                    || (char === '*' && /^\*(\s|$)/.test(rest))
                    || ((char === '-' || char === '=') && /^(-{2,}|=+)[ \t]*(\n|$)/.test(rest));
            }

            // "2009. " at the start of a line would become a numbered list.
            if (!escape && (char === '.' || char === ')') && /\s|^$/.test(after ?? '')) {
                const start = value.lastIndexOf('\n', i) + 1;
                escape = (start > 0 || lineStart) && /^\d{1,9}$/.test(value.slice(start, i));
            }
        }

        out += escape ? `\\${char}` : char;
    }

    return out;
}

function escapeUrl(url) {
    const clean = url.trim().replace(/ /g, '%20').replace(/\n/g, '');
    let depth = 0;

    for (const char of clean) {
        depth += char === '(' ? 1 : char === ')' ? -1 : 0;

        if (depth < 0) {
            break;
        }
    }

    return depth === 0 ? clean : clean.replace(/[()]/g, '\\$&');
}

const firstChar = (node) => {
    if (!node) {
        return '';
    }

    if (node.type === 'text') {
        return node.value[0] ?? '';
    }

    return node.type === 'break' ? '\n' : node.type === 'token' ? '{' : node.type === 'link' ? '[' : '*';
};

/**
 * "** word **" is not bold, so spaces move outside the markers; punctuation too when a letter
 * follows right after ("**Let op!**nu" would stay literal).
 */
function tidyEmphasis(inlines) {
    let out = [];

    for (const node of inlines) {
        const last = out.at(-1);

        if ((node.type === 'strong' || node.type === 'em') && last?.type === node.type) {
            out[out.length - 1] = { ...last, children: mergeText([...last.children, ...node.children]) };
        } else {
            out.push(node);
        }
    }

    const moved = [];

    out.forEach((node, index) => {
        if (node.type !== 'strong' && node.type !== 'em') {
            moved.push(node);

            return;
        }

        const children = tidyEmphasis(node.children.flatMap((child) => (child.type === node.type ? child.children : [child])));
        let lead = '';
        let tail = '';
        const first = children[0];

        if (first?.type === 'text') {
            const spaces = first.value.match(/^\s*/)[0];
            lead = spaces;
            children[0] = { ...first, value: first.value.slice(spaces.length) };
        }

        const end = children.at(-1);

        if (end?.type === 'text') {
            const spaces = end.value.match(/\s*$/)[0];
            tail = spaces;
            children[children.length - 1] = { ...end, value: end.value.slice(0, end.value.length - spaces.length) };
        }

        const before = moved.at(-1);
        const after = out[index + 1];
        const head = children[0];

        if (lead === '' && head?.type === 'text' && before?.type === 'text' && ALNUM.test(before.value.at(-1) ?? ' ')) {
            const marks = head.value.match(/^(?:(?![\p{L}\p{N}\s])[\s\S])*/u)[0];
            lead = marks;
            children[0] = { ...head, value: head.value.slice(marks.length) };
        }

        const last = children.at(-1);

        if (tail === '' && last?.type === 'text' && ALNUM.test(firstChar(after) || ' ')) {
            const marks = last.value.match(/[^\p{L}\p{N}\s]*$/u)[0];
            tail = marks;
            children[children.length - 1] = { ...last, value: last.value.slice(0, last.value.length - marks.length) };
        }

        const kept = children.filter((child) => child.type !== 'text' || child.value !== '');

        if (lead) {
            moved.push({ type: 'text', value: lead });
        }

        if (kept.length) {
            moved.push({ ...node, children: kept });
        }

        if (tail) {
            moved.push({ type: 'text', value: tail });
        }
    });

    return mergeText(moved);
}

export function mergeText(inlines) {
    const out = [];

    for (const node of inlines) {
        const last = out.at(-1);

        if (node.type === 'text' && node.value === '') {
            continue;
        }

        if (node.type === 'text' && last?.type === 'text') {
            out[out.length - 1] = { type: 'text', value: last.value + node.value };
        } else {
            out.push(node);
        }
    }

    return out;
}

function writeInlines(inlines, lineStart = true, nextChar = '', prevChar = '') {
    let out = '';

    inlines.forEach((node, index) => {
        const next = index + 1 < inlines.length ? firstChar(inlines[index + 1]) : nextChar;
        const previous = out === '' ? prevChar : out.at(-1);
        const atStart = out === '' ? lineStart : out.endsWith('\n');

        if (node.type === 'text') {
            // "!" right before a link would turn it into a picture.
            let text = escapeText(node.value, atStart, next, previous);

            if (inlines[index + 1]?.type === 'link' && text.endsWith('!')) {
                text = `${text.slice(0, -1)}\\!`;
            }

            out += text;
        } else if (node.type === 'token') {
            out += node.token;
        } else if (node.type === 'break') {
            out += node.marker ?? '  \n';
        } else if (node.type === 'link') {
            const title = node.title ? ` "${node.title.replace(/"/g, "'")}"` : '';
            out += `[${writeInlines(node.children, false, ']', '[')}](${escapeUrl(node.href)}${title})`;
        } else {
            const marker = node.marker ?? (node.type === 'strong' ? '**' : '*');
            out += marker + writeInlines(node.children, false, marker[0], marker[0]) + marker;
        }
    });

    return out;
}

/** Headings and list items are one line: a new line within them becomes a space. */
const oneLine = (inlines) => mergeText(inlines.map((node) => {
    if (node.type === 'break') {
        return { type: 'text', value: ' ' };
    }

    return node.children ? { ...node, children: oneLine(node.children) } : node;
}));

export function writeBlock(block) {
    if (block.type === 'heading') {
        const words = writeInlines(trim(tidyEmphasis(oneLine(block.inlines))), false).replace(/\n/g, ' ');

        // A "#" at the end would be read as the closing marks of the heading.
        return words === '' ? '' : `${'#'.repeat(block.level)} ${words.replace(/(^|[ \t])(#*)#$/, '$1$2\\#')}`;
    }

    if (block.type === 'list') {
        return block.items
            .map((item, index) => {
                const marker = block.ordered ? `${block.start + index}${block.marker ?? '.'}` : (block.marker ?? '-');

                return `${marker} ${writeInlines(trim(tidyEmphasis(oneLine(item))), false).replace(/\n/g, ' ')}`;
            })
            .join('\n');
    }

    return writeInlines(trim(tidyEmphasis(block.inlines)));
}

/** A block with source is unchanged and is written back as it was. */
export function serialize(doc) {
    const body = doc.blocks
        .filter((block) => block.source !== undefined || writeBlock(block) !== '')
        .map((block, index) => (index === 0 ? '' : block.sep || '\n\n') + (block.source ?? writeBlock(block)))
        .join('');

    if (body === '') {
        return '';
    }

    const text = doc.prefix + body + doc.suffix;

    return doc.eol === '\r\n' ? text.replace(/\r?\n/g, '\r\n') : text;
}

/** What a block looks like, without how it was written. */
export function signature(block) {
    const inline = (node) => {
        if (node.type === 'text') {
            return ['t', node.value.replace(/\u00a0/g, ' ')];
        }

        if (node.type === 'token') {
            return ['k', node.token];
        }

        if (node.type === 'break') {
            return ['br'];
        }

        return [node.type, node.href ?? '', node.children.map(inline)];
    };

    if (block.type === 'list') {
        return JSON.stringify(['list', block.ordered, block.items.map((item) => item.map(inline))]);
    }

    return JSON.stringify([block.type === 'heading' ? `h${block.level}` : 'p', block.inlines.map(inline)]);
}

/* To and from the editable DOM ----------------------------------------------------------------- */

function inlineToDom(node, document, tokenValue) {
    if (node.type === 'text') {
        return document.createTextNode(node.value);
    }

    if (node.type === 'token') {
        return tokenElement(node.token, document, tokenValue);
    }

    if (node.type === 'break') {
        const br = document.createElement('br');
        br.setAttribute('data-md-break', node.marker);

        return br;
    }

    const element = document.createElement(node.type === 'link' ? 'a' : node.type);

    if (node.type === 'link') {
        element.setAttribute('href', node.href);
        element.setAttribute('tabindex', '-1');

        if (node.title) {
            element.setAttribute('title', node.title);
        }
    } else {
        element.setAttribute('data-md-marker', node.marker);
    }

    node.children.forEach((child) => element.appendChild(inlineToDom(child, document, tokenValue)));

    return element;
}

export function tokenElement(token, document, tokenValue) {
    const span = document.createElement('span');
    span.setAttribute('data-editor-token', token);
    span.setAttribute('contenteditable', 'false');
    span.appendChild(document.createTextNode(tokenValue(token)));

    return span;
}

/**
 * Fills an element with a text. memory remembers per paragraph how it was written, so that
 * fromDom() can give an untouched paragraph back unchanged.
 */
export function toDom(raw, element, { tokens = [], tokenValue = (token) => token, memory }) {
    const document = element.ownerDocument;
    const doc = parse(raw, tokens);
    const children = doc.blocks.map((block) => {
        let node;

        if (block.type === 'list') {
            node = document.createElement(block.ordered ? 'ol' : 'ul');

            if (block.ordered && block.start !== 1) {
                node.setAttribute('start', String(block.start));
            }

            block.items.forEach((item) => {
                const li = document.createElement('li');
                item.forEach((child) => li.appendChild(inlineToDom(child, document, tokenValue)));
                node.appendChild(li);
            });
        } else if (block.type === 'heading') {
            // As on the site, where a page has only one main heading.
            node = document.createElement(`h${Math.max(2, block.level)}`);
            node.setAttribute('data-md-level', String(block.level));
            block.inlines.forEach((child) => node.appendChild(inlineToDom(child, document, tokenValue)));
        } else {
            node = document.createElement('p');
            block.inlines.forEach((child) => node.appendChild(inlineToDom(child, document, tokenValue)));
        }

        memory.set(node, { block, signature: signature(block) });

        return node;
    });

    if (children.length === 0) {
        const paragraph = document.createElement('p');
        paragraph.appendChild(document.createElement('br'));
        children.push(paragraph);
    }

    element.textContent = '';
    children.forEach((child) => element.appendChild(child));
    memory.set(element, { eol: doc.eol, prefix: doc.prefix, suffix: doc.suffix });
}

const BLOCK_NAMES = new Set(['P', 'DIV', 'UL', 'OL', 'LI', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'BLOCKQUOTE', 'SECTION']);

const nameOf = (node) => node.nodeName.toUpperCase();

function inlinesFromDom(nodes) {
    const out = [];

    for (const node of nodes) {
        if (node.nodeType === 3) {
            out.push({ type: 'text', value: node.nodeValue.replace(/\u200b/g, '').replace(/\u00a0/g, ' ') });
            continue;
        }

        if (node.nodeType !== 1) {
            continue;
        }

        const name = nameOf(node);
        const token = node.getAttribute('data-editor-token');

        if (token) {
            out.push({ type: 'token', token });
        } else if (name === 'BR') {
            out.push({ type: 'break', marker: node.getAttribute('data-md-break') || '  \n' });
        } else {
            const children = inlinesFromDom([...node.childNodes]);

            if (name === 'STRONG' || name === 'B') {
                out.push({ type: 'strong', marker: node.getAttribute('data-md-marker') || '**', children });
            } else if (name === 'EM' || name === 'I') {
                out.push({ type: 'em', marker: node.getAttribute('data-md-marker') || '*', children });
            } else if (name === 'A' && node.getAttribute('href')) {
                out.push({ type: 'link', href: node.getAttribute('href'), title: node.getAttribute('title') || null, children });
            } else {
                out.push(...children);
            }
        }
    }

    return mergeText(out);
}

/** The elements that each make one paragraph or list; loose text in between counts as one too. */
function blocksFromDom(element) {
    const blocks = [];
    let loose = [];
    const flush = () => {
        if (loose.length) {
            blocks.push({ node: null, block: { type: 'p', inlines: trim(inlinesFromDom(loose)) } });
            loose = [];
        }
    };

    for (const node of [...element.childNodes]) {
        if (node.nodeType !== 1 || !BLOCK_NAMES.has(nameOf(node))) {
            loose.push(node);
            continue;
        }

        flush();
        const name = nameOf(node);

        if (name === 'UL' || name === 'OL') {
            const items = [...node.childNodes]
                .filter((child) => child.nodeType === 1)
                .map((child) => trim(inlinesFromDom([...child.childNodes])))
                .filter((item) => item.length);

            if (items.length) {
                blocks.push({ node, block: { type: 'list', ordered: name === 'OL', start: Number(node.getAttribute('start') || 1), items } });
            }
        } else if ([...node.childNodes].some((child) => child.nodeType === 1 && BLOCK_NAMES.has(nameOf(child)))) {
            blocks.push(...blocksFromDom(node));
        } else if (/^H[1-6]$/.test(name)) {
            const tag = Number(name[1]);
            const written = Number(node.getAttribute('data-md-level'));
            const level = written && Math.max(2, written) === tag ? written : tag;
            blocks.push({ node, block: { type: 'heading', level, inlines: trim(inlinesFromDom([...node.childNodes])) } });
        } else {
            blocks.push({ node, block: { type: 'p', inlines: trim(inlinesFromDom([...node.childNodes])) } });
        }
    }

    flush();

    return blocks;
}

export function fromDom(element, memory) {
    const field = memory.get(element) ?? { eol: '\n', prefix: '', suffix: '' };
    const blocks = blocksFromDom(element)
        .filter(({ block }) => block.type === 'list' || block.inlines.some((inline) => inline.type !== 'break'))
        .map(({ node, block }) => {
            const known = node ? memory.get(node) : null;

            if (!known) {
                return block;
            }

            return signature(block) === known.signature ? known.block : { ...known.block, ...block, source: undefined };
        });

    return serialize({ ...field, blocks });
}

/* One line texts: titles and labels, plain text with placeholders. ------------------------------ */

export function plainToDom(raw, element, { tokens = [], tokenValue = (token) => token }) {
    const document = element.ownerDocument;
    const pattern = tokens.length
        ? new RegExp(`(${tokens.map((token) => token.replace(/[{}]/g, '\\$&')).join('|')})`)
        : null;
    const parts = pattern ? String(raw ?? '').split(pattern) : [String(raw ?? '')];
    element.textContent = '';
    parts.forEach((part) => {
        if (part !== '') {
            element.appendChild(tokens.includes(part) ? tokenElement(part, document, tokenValue) : document.createTextNode(part));
        }
    });
}

export function plainFromDom(element) {
    let out = '';
    const walk = (node) => {
        if (node.nodeType === 3) {
            out += node.nodeValue;
        } else if (node.nodeType === 1) {
            const token = node.getAttribute('data-editor-token');

            if (token) {
                out += token;
            } else {
                [...node.childNodes].forEach(walk);
            }
        }
    };
    [...element.childNodes].forEach(walk);

    return out.replace(/\u200b/g, '').replace(/\u00a0/g, ' ').replace(/[\r\n]+/g, ' ');
}
