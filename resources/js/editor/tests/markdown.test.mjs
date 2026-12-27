// Run with: npm run test:js
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fromDom, isSupported, parse, plainFromDom, plainToDom, serialize, signature, toDom, writeBlock } from '../markdown.js';

const TOKENS = ['{editie}', '{datum}', '{tijd}', '{eindtijd}', '{locatie}', '{adres}', '{frietkar}'];

/* Just enough of the DOM for the converters. */
class Text {
    nodeType = 3;
    nodeName = '#text';

    constructor(value, ownerDocument) {
        this.nodeValue = value;
        this.ownerDocument = ownerDocument;
    }

    get textContent() {
        return this.nodeValue;
    }
}

class Element {
    nodeType = 1;
    childNodes = [];
    attributes = new Map();

    constructor(name, ownerDocument) {
        this.nodeName = name.toUpperCase();
        this.ownerDocument = ownerDocument;
    }

    appendChild(child) {
        this.childNodes.push(child);

        return child;
    }

    setAttribute(name, value) {
        this.attributes.set(name, String(value));
    }

    getAttribute(name) {
        return this.attributes.get(name) ?? null;
    }

    get textContent() {
        return this.childNodes.map((child) => child.textContent).join('');
    }

    set textContent(value) {
        this.childNodes = value === '' ? [] : [new Text(value, this.ownerDocument)];
    }
}

const document = {
    createElement: (name) => new Element(name, document),
    createTextNode: (value) => new Text(value, document),
};

const element = (name, ...children) => {
    const node = document.createElement(name);
    children.forEach((child) => node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child));

    return node;
};

const open = (raw) => {
    const field = document.createElement('div');
    const memory = new WeakMap();
    toDom(raw, field, { tokens: TOKENS, tokenValue: () => 'waarde', memory });

    return { field, memory, save: () => fromDom(field, memory) };
};

/** What a text means, however it is written. */
const meaning = (raw) => parse(raw, TOKENS).blocks.map(signature);

const rewritten = (raw) => serialize({
    ...parse(raw, TOKENS),
    blocks: parse(raw, TOKENS).blocks.map((block) => ({ ...block, source: undefined })),
});

const CORPUS = [
    '',
    'Voor en door studenten',
    'Vul je gegevens in en geef door of je mee-eet bij de frietkar ({frietkar}).',
    "Of je nu een professional bent.\n\nSamen met 100+ man kan je gamen van **{tijd} t/m {eindtijd}** met competities.",
    'Je vindt ons op [Instagram](https://www.instagram.com/nachtvancuijk/) en [Facebook](https://www.facebook.com/NachtvanCuijk/).',
    "{locatie}\n\n{adres}",
    "Eerste regel\r\nzelfde alinea\r\n\r\nTweede alinea met *nadruk* en __vet__.",
    "Regel een  \nRegel twee\\\nRegel drie",
    "- appels\n- peren\n\n1. een\n2. twee",
    '[Doneer](https://betaalverzoek.rabobank.nl/betaalverzoek/?id=BlMByC_nSmuAv0-vN8_oJg "Rabobank")',
    'snake_case, 5 * 3 = 15, prijs* en a_b_c blijven gewone tekst',
    '2009. Dat was een jaar.',
    '  Met spaties ervoor en erna  ',
    "\n\nBegint met witregels\n\n\n\nen heeft er veel.\n\n",
    '**[vette link](/over-ons)** en [**vet** in link](/contact)',
    'Een ***beide*** woord',
    'Geschreven \\*met sterretjes\\* en \\[haakjes\\]',
    'Kijk op https://nachtvancuijk.nl/een_pagina of mail info@nacht_van_cuijk.nl',
    'Make-A-Wish (zie {datum}) - leuk!',
];

test('a text nobody touched is written back byte for byte', () => {
    for (const raw of CORPUS) {
        assert.equal(serialize(parse(raw, TOKENS)), raw.trim() === '' ? '' : raw);
        assert.equal(open(raw).save(), raw.trim() === '' ? '' : raw);
    }
});

test('rewriting a paragraph keeps what it means', () => {
    for (const raw of CORPUS) {
        assert.deepEqual(meaning(rewritten(raw)), meaning(raw), JSON.stringify(raw));
    }
});

test('changing one paragraph leaves the others exactly as written', () => {
    const raw = "Eerste  met *nadruk* en a_b.\r\n\r\n\r\nTweede\r\nalinea.\r\n\r\nDerde __vet__.";
    const view = open(raw);
    view.field.childNodes[1].appendChild(document.createTextNode(' Extra.'));

    assert.equal(view.save(), "Eerste  met *nadruk* en a_b.\r\n\r\n\r\nTweede\r\nalinea. Extra.\r\n\r\nDerde __vet__.");
});

test('typing and taking it away again gives the original back', () => {
    const view = open('Een __vette__ tekst.');
    const paragraph = view.field.childNodes[0];
    paragraph.appendChild(document.createTextNode('x'));
    assert.equal(view.save(), 'Een __vette__ tekst.x');
    paragraph.childNodes.pop();
    assert.equal(view.save(), 'Een __vette__ tekst.');
});

test('a new paragraph gets an empty line, a removed one takes its line along', () => {
    const view = open("Een.\n\nTwee.");
    view.field.appendChild(element('p', 'Drie.'));
    assert.equal(view.save(), 'Een.\n\nTwee.\n\nDrie.');
    view.field.childNodes.splice(0, 1);
    assert.equal(view.save(), 'Twee.\n\nDrie.');
});

test('bold and links made by the browser become markdown', () => {
    const view = open('Kom gamen in Cuijk.');
    const paragraph = view.field.childNodes[0];
    const link = element('a', 'Cuijk');
    link.setAttribute('href', 'https://cuijk.nl/een pad');
    paragraph.childNodes = [];
    [new Text('Kom ', document), element('b', 'gamen '), new Text('in ', document), link, new Text('.', document), element('br')]
        .forEach((node) => paragraph.appendChild(node));

    assert.equal(view.save(), 'Kom **gamen** in [Cuijk](https://cuijk.nl/een%20pad).');
});

test('spaces and punctuation move out of bold so that it stays bold', () => {
    const view = open('x');
    view.field.textContent = '';
    view.field.appendChild(element('p', element('strong', ' Let op!'), 'nu'));
    const saved = view.save();
    assert.equal(saved, '**Let op**!nu');
    assert.equal(parse(saved).blocks[0].inlines[0].type, 'strong');
});

test('two bold parts next to each other are one', () => {
    const view = open('x');
    view.field.textContent = '';
    view.field.appendChild(element('p', element('b', 'Nacht '), element('b', 'van Cuijk')));
    assert.equal(view.save(), '**Nacht van Cuijk**');
});

test('characters typed as text are not read as formatting', () => {
    const typed = [
        '**niet vet**', '# geen kop', '- geen lijst', '1. geen lijst', '> geen citaat', '[niet](een-link)',
        '<b>geen html</b>', '`geen code`', 'R&amp;D', '~~niet door~~', '_niet schuin_', 'C:\\map\\*', '---',
    ];

    for (const text of typed) {
        const view = open('x');
        view.field.textContent = '';
        view.field.appendChild(element('p', text));
        const saved = view.save();
        const blocks = parse(saved).blocks;

        assert.equal(blocks.length, 1, saved);
        assert.equal(blocks[0].type, 'p', saved);
        assert.deepEqual(blocks[0].inlines, [{ type: 'text', value: text }], saved);
        assert.ok(isSupported(saved), saved);
    }
});

test('ordinary dutch text gets no backslashes', () => {
    const text = 'Gamen van 17:00 t/m 7:00 (100+ man!), 2 keer per jaar - gezellig. Kom ook & neem blikjes mee.';

    assert.equal(writeBlock({ type: 'p', inlines: [{ type: 'text', value: text }] }), text);
});

test('placeholders are chips on screen and stay placeholders in storage', () => {
    const view = open('Op {datum} om {tijd}, {onbekend}.');
    const paragraph = view.field.childNodes[0];
    const chips = paragraph.childNodes.filter((node) => node.nodeType === 1);

    assert.deepEqual(chips.map((chip) => chip.getAttribute('data-editor-token')), ['{datum}', '{tijd}']);
    assert.equal(chips[0].textContent, 'waarde');
    paragraph.appendChild(document.createTextNode(' Tot dan.'));
    assert.equal(view.save(), 'Op {datum} om {tijd}, {onbekend}. Tot dan.');
});

test('emptying a text gives an empty text', () => {
    const view = open('Weg ermee.');
    view.field.textContent = '';
    view.field.appendChild(element('p', element('br')));

    assert.equal(view.save(), '');
});

test('lists are kept and can grow', () => {
    const view = open('- appels\n- peren');
    view.field.childNodes[0].appendChild(element('li', 'kiwi'));

    assert.equal(view.save(), '- appels\n- peren\n- kiwi');
});

test('other markdown is left to the text field in the sidebar', () => {
    const others = [
        '> citaat', '## Kop\ntekst eronder', 'tekst\n## Kop', '##', 'Kop\n===', '```\ncode\n```', 'met `code`', '<b>html</b>', 'a &amp; b', '![foto](x.png)',
        'Kop\n===', 'a\n- lijst eraan vast', '- een\n  verder', '    ingesprongen', '| a |\n|---|', '---', '~~door~~',
    ];

    for (const raw of others) {
        assert.equal(isSupported(raw), false, JSON.stringify(raw));
    }

    for (const raw of CORPUS) {
        assert.equal(isSupported(raw), true, JSON.stringify(raw));
    }
});

test('one line texts keep their characters and placeholders', () => {
    const title = document.createElement('h2');

    for (const raw of ['Game tot {eindtijd}', 'Word jij 1 van de *nachtbrakers*? <&>', '{datum}{tijd}', '']) {
        plainToDom(raw, title, { tokens: TOKENS, tokenValue: () => 'waarde' });
        assert.equal(plainFromDom(title), raw);
    }
});

test('random typing survives the round trip', () => {
    const pieces = ['a', 'b', ' ', ' ', '*', '_', '[', ']', '(', ')', '\\', '#', '-', '.', '1', '!', '<', '>', '&', ';', '`', '~', '{datum}', ':', '+', '"'];
    let seed = 7;
    const random = (limit) => {
        seed = (seed * 48271) % 2147483647;

        return seed % limit;
    };

    for (let round = 0; round < 3000; round += 1) {
        const text = Array.from({ length: 1 + random(12) }, () => pieces[random(pieces.length)]).join('').trim();

        if (text === '') {
            continue;
        }

        const view = open('x');
        view.field.textContent = '';
        const parts = text.split(/(\{datum\})/).filter(Boolean).map((part) => {
            if (part !== '{datum}') {
                return part;
            }

            const chip = element('span', 'waarde');
            chip.setAttribute('data-editor-token', part);

            return chip;
        });
        view.field.appendChild(element('p', ...parts));
        const saved = view.save();
        const blocks = parse(saved, TOKENS).blocks;
        const seen = blocks.flatMap((block) => (block.inlines ?? []).map((node) => (node.type === 'token' ? node.token : node.value ?? `<${node.type}>`))).join('');

        assert.equal(seen, text, `typed ${JSON.stringify(text)}, stored ${JSON.stringify(saved)}`);
    }
});

const TERMS = '## 1. Tickets\n\n1.1. Eerste regel op {datum}.\\\n1.2. Tweede regel.\n\n### Onder *andere*\n\n- punt\n- nog een punt\n\n## 2. Media ##';

test('a long text with subheadings is edited in place and stays byte for byte', () => {
    for (const raw of [TERMS, TERMS.replace(/\n/g, '\r\n'), '# Groot\n\n  ## Ingesprongen   ']) {
        assert.ok(isSupported(raw), JSON.stringify(raw));
        assert.equal(open(raw).save(), raw);
        assert.deepEqual(meaning(rewritten(raw)), meaning(raw));
    }

    assert.deepEqual(open(TERMS).field.childNodes.map((node) => node.nodeName), ['H2', 'P', 'H3', 'UL', 'H2']);
    assert.equal(open('# Groot').field.childNodes[0].nodeName, 'H2');
});

test('changing a subheading keeps its level and leaves the rest as written', () => {
    const { field, save } = open(TERMS);
    field.childNodes[2].childNodes[0].nodeValue = 'Onder de ';
    assert.equal(save(), TERMS.replace('### Onder *andere*', '### Onder de *andere*'));

    const big = open('# Groot');
    big.field.childNodes[0].textContent = 'Groter';
    assert.equal(big.save(), '# Groter');
});

test('a new subheading, and one that ends in a hash, read back as typed', () => {
    const { field, save } = open('Tekst.');
    field.appendChild(element('h2', 'Over C #'));
    field.appendChild(element('p', '## geen kop'));
    const saved = save();
    assert.equal(saved, 'Tekst.\n\n## Over C \\#\n\n\\## geen kop');
    assert.ok(isSupported(saved));
    assert.deepEqual(open(saved).field.childNodes.map((node) => node.textContent), ['Tekst.', 'Over C #', '## geen kop']);
});

test('a new line inside a heading or list item becomes a space', () => {
    const wrapped = element('br');
    wrapped.setAttribute('data-md-break', '\\\n');
    const field = document.createElement('div');
    field.appendChild(element('h2', 'Twee', element('br'), 'regels'));
    field.appendChild(element('ul', element('li', 'een', wrapped, 'twee')));
    assert.equal(fromDom(field, new WeakMap()), '## Twee regels\n\n- een twee');
});

test('an emptied subheading disappears', () => {
    const { field, save } = open('## Kop\n\nTekst.');
    field.childNodes[0].childNodes = [element('br')];
    assert.equal(save(), 'Tekst.');
});
