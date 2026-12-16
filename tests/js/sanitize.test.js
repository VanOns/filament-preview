import assert from 'node:assert/strict'
import { beforeEach, describe, it } from 'node:test'
import { readValue } from '../../resources/js/dom-utils.js'
import { describeRichText, isSafeUrl, sanitizePastedHtml } from '../../resources/js/sanitize.js'

/** The value of a rich text field after an edit, from the HTML the preview showed. */
const edit = (html, toolbar) => {
    document.body.innerHTML = `<div id="rich">${html}</div>`
    const element = document.getElementById('rich')

    return readValue(element, { type: 'rich', toolbar }, describeRichText(element))
}

beforeEach(() => {
    document.body.innerHTML = ''
})

describe('rich text edits', () => {
    it('drops front-end classes, ids and lazy loading, unwraps spans and keeps images', () => {
        assert.equal(
            edit(
                '<p class="prose" id="intro">Hello <span class="hl">world</span> <strong data-foo="1">bold</strong><img src="/a.png" alt="A" loading="lazy" class="c"></p>',
                ['bold'],
            ),
            '<p>Hello world <strong>bold</strong><img src="/a.png" alt="A"></p>',
        )
    })

    it('removes scripts and event handlers', () => {
        assert.equal(
            edit('<p>Hi <a href="/x" onclick="x()">link</a><script>bad()</script></p>', ['link']),
            '<p>Hi <a href="/x">link</a></p>',
        )
    })

    it('drops script URLs hidden with control characters, tabs or entities', () => {
        assert.equal(
            edit(
                '<p><a href="&#1;javascript:alert(2)">a</a> <a href="java&#9;script:alert(3)">b</a> <a href=" JAVASCRIPT:alert(4)">c</a> <a href="mailto:x@example.com">d</a></p>',
                ['link'],
            ),
            '<p><a>a</a> <a>b</a> <a>c</a> <a href="mailto:x@example.com">d</a></p>',
        )
    })

    it('keeps the markup of the nodes of Filament rich editor', () => {
        const html =
            '<p class="lead prose">Lead</p>' +
            '<p>Hi <span data-type="mention" data-id="7" data-label="Ann" data-char="@" class="mention">@Ann</span> ' +
            '<span class="color" data-color="red" style="--color: #f00; --dark-color: #f88; font-size: 40px">red</span></p>' +
            '<div class="grid-layout" data-cols="2" data-from-breakpoint="md" style="--cols: repeat(2, minmax(0, 1fr))"><div class="grid-layout-col" data-col-span="1" style="--col-span: span 1 / span 1"><p>Col</p></div></div>' +
            '<details><summary>Sum</summary><div data-type="detailsContent"><p>Body</p></div></details>' +
            '<pre><code class="language-php hljs">echo 1;</code></pre>' +
            '<ol start="3"><li>three</li></ol>' +
            '<p><img src="/a.png" data-id="5" width="200" style="width: 200px; border: 1px solid red"></p>' +
            '<table><tbody><tr><td colwidth="150">cell</td></tr></tbody></table>'
        const expected =
            '<p class="lead">Lead</p>' +
            '<p>Hi <span data-type="mention" data-id="7" data-label="Ann" data-char="@">@Ann</span> ' +
            '<span class="color" data-color="red" style="--color: #f00; --dark-color: #f88">red</span></p>' +
            '<div class="grid-layout" data-cols="2" data-from-breakpoint="md" style="--cols: repeat(2, minmax(0, 1fr))"><div class="grid-layout-col" data-col-span="1" style="--col-span: span 1 / span 1"><p>Col</p></div></div>' +
            '<details><summary>Sum</summary><div data-type="detailsContent"><p>Body</p></div></details>' +
            '<pre><code class="language-php">echo 1;</code></pre>' +
            '<ol start="3"><li>three</li></ol>' +
            '<p><img src="/a.png" data-id="5" width="200" style="width: 200px"></p>' +
            '<table><tbody><tr><td colwidth="150">cell</td></tr></tbody></table>'

        assert.equal(edit(html, ['bold', 'codeBlock', 'orderedList']), expected)
    })

    it('keeps known rel tokens and adds noopener to links that open in a new tab', () => {
        assert.equal(
            edit(
                '<p><a href="/a" rel="ugc nofollow me">a</a> <a href="/b" target="_blank">b</a> <a href="/c" target="_blank" rel="sponsored">c</a></p>',
                ['link'],
            ),
            '<p><a href="/a" rel="ugc nofollow">a</a> <a href="/b" target="_blank" rel="noopener">b</a> <a href="/c" target="_blank" rel="sponsored noopener">c</a></p>',
        )
    })

    it('drops colours that load something, such as url() or image-set()', () => {
        assert.equal(
            edit(
                '<p><span class="color" style="--color: url(//evil.example/x)">a</span> <mark style="--color: image-set(\'x.png\' 1x)">b</mark> <span class="color" style="--color: #f00">c</span></p>',
                ['bold'],
            ),
            '<p><span class="color">a</span> <mark>b</mark> <span class="color" style="--color: #f00">c</span></p>',
        )
    })
})

describe('isSafeUrl', () => {
    it('allows only web, mail, phone and relative URLs', () => {
        assert.deepEqual(
            [
                '\u0001javascript:x',
                'java\nscript:x',
                'data:text/html,x',
                'vbscript:x',
                '/page',
                'page?a=1',
                'https://example.com',
                'tel:123',
            ].map(isSafeUrl),
            [false, false, false, false, true, true, true, true],
        )
    })
})

describe('pasted HTML', () => {
    it('turns paragraphs pasted into a single block into inline text', () => {
        assert.equal(
            sanitizePastedHtml('<p>One</p><p><b>Two</b></p><ul><li>Three</li></ul>', ['bold', 'bulletList'], {
                inline: true,
            }),
            'One <b>Two</b> Three',
        )
    })
})
