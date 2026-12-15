import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Window } from 'happy-dom';
import { normalizeWordPaste } from '../assets/word-paste.mjs';

const document = new Window().document;

function pasted(html) {
    const template = document.createElement('template');
    template.innerHTML = normalizeWordPaste(html, document);
    return template.content;
}

test('ordinary HTML is left for the existing paste handler', () => {
    const html = '<p><strong>Regular paste</strong><img src="https://example.test/image.png"></p>';
    assert.equal(normalizeWordPaste(html, document), html);
});

test('Word headings and numbered and bulleted paragraphs become semantic HTML', () => {
    const content = pasted(
        '<style><!-- @list l0:level1 {mso-level-number-format:decimal;} ' +
        '@list l0:level2 {mso-level-number-format:bullet;} --></style>' +
        '<p class="MsoHeading1"><strong>Project update</strong><o:p>&nbsp;</o:p></p>' +
        '<p style="mso-list:l0 level1 lfo1"><![if !supportLists]><span style="mso-list:Ignore">4.&nbsp;</span><![endif]>Planning</p>' +
        '<p style="mso-list:l0 level2 lfo1"><span style="mso-list:Ignore">•&nbsp;</span>Materials</p>' +
        '<p style="mso-list:l0 level2 lfo1"><span style="mso-list:Ignore">•&nbsp;</span>Volunteers</p>' +
        '<p style="mso-list:l0 level1 lfo1"><span style="mso-list:Ignore">5.&nbsp;</span>Delivery</p>' +
        '<p class="MsoNormal" style="mso-outline-level:3">Timeline</p>' +
        '<p style="mso-list:l0 level1 lfo2"><span style="mso-list:Ignore">1.&nbsp;</span>Report</p>',
    );
    assert.equal(content.querySelector('h2').innerHTML, '<strong>Project update</strong>');
    assert.equal(content.querySelector('h3').textContent, 'Timeline');
    const lists = content.querySelectorAll('ol');
    assert.equal(lists.length, 2);
    assert.equal(lists[0].getAttribute('start'), '4');
    assert.deepEqual([...lists[0].querySelectorAll('li > p')].map(item => item.textContent), ['Planning', 'Materials', 'Volunteers', 'Delivery']);
    assert.equal(lists[0].querySelector('li > ul').children.length, 2);
    assert.equal(lists[1].textContent, 'Report');
});

test('Word tables preserve header cells, spans, and list content without fixed Word widths', () => {
    const content = pasted(
        '<table class="MsoTableGrid" style="width:900pt" cellpadding="3"><thead><tr><td colspan="2" width="900">Results</td></tr></thead>' +
        '<tbody><tr><td rowspan="2"><p style="mso-list:l2 level1 lfo3"><span style="mso-list:ignore">3.&nbsp;</span>Follow up</p></td>' +
        '<td><p class="MsoNormal"><em>On track</em></p></td></tr><tr><td>Next steps</td></tr></tbody></table>',
    );
    assert.equal(content.querySelector('thead th').getAttribute('colspan'), '2');
    assert.equal(content.querySelector('tbody td[rowspan="2"] ol').getAttribute('start'), '3');
    assert.equal(content.querySelector('tbody em').textContent, 'On track');
    assert.equal(content.querySelector('table').hasAttribute('style'), false);
    assert.equal(content.querySelector('thead th').hasAttribute('width'), false);
});

test('Word keeps images at their original positions and exposes missing bytes to the upload handler', () => {
    const content = pasted(
        '<p class="MsoNormal"><strong>Before</strong>' +
        '<!--[if gte vml 1]><v:shape id="photo"><v:imagedata src="file:///photo.png"></v:imagedata></v:shape><![endif]-->' +
        '<img src="file:///photo.png" v:shapes="photo" alt="Photo"><em>After</em></p>' +
        '<p class="MsoNormal">Before VML <!--[if gte vml 1]><v:shape id="chart" alt="Chart"><v:imagedata src="file:///chart.png"></v:imagedata></v:shape><![endif]--> after VML.</p>' +
        '<p class="MsoNormal"><img alt="Available image" src="data:image/png;base64,AAAA" srcset="https://example.test/external.png 2x">' +
        '<img alt="Linked image" src="https://example.test/external.png"></p>',
    );
    const images = [...content.querySelectorAll('img')];
    assert.deepEqual(images.map(image => image.getAttribute('alt')), ['Photo', 'Chart', 'Available image', 'Linked image']);
    assert.equal(images[0].previousElementSibling.textContent, 'Before');
    assert.equal(images[0].nextElementSibling.textContent, 'After');
    assert.equal(images[0].hasAttribute('src'), false);
    assert.equal(images[1].parentElement.textContent.trim(), 'Before VML  after VML.');
    assert.equal(images[2].getAttribute('src'), 'data:image/png;base64,AAAA');
    assert.equal(images[2].hasAttribute('srcset'), false);
    assert.equal(images[3].hasAttribute('src'), false);
});
