import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import { readWord } from '../assets/word-import.mjs';

const fixture = new URL('./fixtures/word-article.docx', import.meta.url);

test('Word import preserves formatting and a picture between two text runs', async () => {
    const file = new File([await readFile(fixture)], 'word-article.docx');
    const { html, embeddedImages } = await readWord(file, image => {
        assert.equal(image.type, 'image/png');
        assert.ok(image.size > 0);
    });

    assert.equal(embeddedImages.size, 1);
    const [[src, image]] = embeddedImages;
    assert.ok(html.includes('<h2>Word import test</h2>'));
    assert.ok(html.includes(`<p><strong>Before the picture </strong><img alt="Illustration for the Word import test" src="${src}" /><em> after the picture.</em></p>`));
    const bytes = new Uint8Array(await image.arrayBuffer());
    assert.deepEqual([...bytes.slice(0, 8)], [137, 80, 78, 71, 13, 10, 26, 10]);
});

test('Word import reports an image that fails validation', async () => {
    const file = new File([await readFile(fixture)], 'word-article.docx');

    await assert.rejects(readWord(file, () => { throw new Error('Unusable image'); }), /Word import failed/);
});
