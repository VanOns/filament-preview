import assert from 'node:assert/strict'
import { before, beforeEach, describe, it } from 'node:test'
import { markedTextAt } from '../../resources/js/dom-utils.js'
import { box, installLayout, offsetParent, resetLayout, stack, style, styleReads, textBox } from './layout.js'

// What the click lands on, in a page laid out by tests/js/layout.js: positions are in pixels from the
// top left of the viewport, and each case lists the elements under the point, topmost first.

const $ = (selector) => document.querySelector(selector)

/**
 * The tag of the marked element that a click at a point edits, or null. A tag rather than the element,
 * since node:test can't print a failed comparison of happy-dom elements.
 */
const hitAt = (x, y) => markedTextAt(x, y)?.element.localName ?? null

const page = (html) => {
    document.body.innerHTML = html
}

/** A paragraph of one line at the top of a 600px wide wrapper, the usual text under an overlay. */
const paragraphUnder = (overlay) => {
    page(`<div class="wrapper"><p data-preview-field="1">Paragraph under the overlay</p>${overlay}</div>`)
    style($('.wrapper'), { position: 'relative' })
    box($('.wrapper'), { left: 0, top: 0, width: 600, height: 100 })
    box($('p'), { left: 0, top: 0, width: 600, height: 24 })
    textBox($('p'), { left: 0, top: 0, width: 400, height: 24 })

    return $('p')
}

before(installLayout)
beforeEach(resetLayout)

describe('overlapping text', () => {
    it('edits a heading overlapped by the transparent box of a paragraph', () => {
        page(
            `<div><h1 data-preview-field="1">Hero heading</h1><p data-preview-field="2">Intro paragraph text</p></div>`,
        )
        box($('h1'), { left: 0, top: 0, width: 600, height: 48 })
        textBox($('h1'), { left: 0, top: 0, width: 250, height: 48 })
        box($('p'), { left: 0, top: 8, width: 600, height: 64 })
        textBox($('p'), { left: 0, top: 48, width: 200, height: 24 })
        stack($('p'), $('h1'), $('div'))

        assert.equal(hitAt(10, 36), 'h1')
    })

    it('edits the text of a card below its stretched link', () => {
        page(
            `<article><h2><a href="/x" data-preview-field="1">Card title</a></h2><p data-preview-field="2">Card description</p></article>`,
        )
        style($('article'), { position: 'relative' })
        box($('article'), { left: 0, top: 0, width: 400, height: 48 })
        box($('a'), { left: 0, top: 0, width: 100, height: 24 })
        textBox($('a'), { left: 0, top: 0, width: 100, height: 24 })
        box($('p'), { left: 0, top: 24, width: 400, height: 24 })
        textBox($('p'), { left: 0, top: 24, width: 160, height: 24 })
        style(
            $('a'),
            { content: '""', position: 'absolute', left: '0px', top: '0px', width: '400px', height: '48px' },
            '::after',
        )
        stack($('a'), $('p'), $('article'))

        assert.equal(hitAt(10, 36), 'p')
    })

    it('edits the heading of a card whose stretched link is a styled button', () => {
        page(`<article><h2 data-preview-field="1">Card title</h2><a href="/x" class="btn">Read more</a></article>`)
        style($('article'), { position: 'relative' })
        box($('article'), { left: 0, top: 0, width: 400, height: 48 })
        box($('h2'), { left: 0, top: 0, width: 400, height: 24 })
        textBox($('h2'), { left: 0, top: 0, width: 100, height: 24 })
        box($('a'), { left: 0, top: 24, width: 100, height: 24 })
        style($('a'), { backgroundColor: 'rgb(37, 99, 235)' })
        style(
            $('a'),
            { content: '""', position: 'absolute', left: '0px', top: '0px', width: '400px', height: '48px' },
            '::after',
        )
        stack($('a'), $('h2'), $('article'))

        assert.equal(hitAt(10, 12), 'h2')
    })
})

describe('text below something visible', () => {
    it('does not edit text behind a sticky header with a background', () => {
        paragraphUnder('<header></header>')
        box($('header'), { left: 0, top: 0, width: 600, height: 40 })
        style($('header'), { backgroundColor: 'rgb(255, 255, 255)', position: 'absolute' })
        stack($('header'), $('p'), $('.wrapper'))

        assert.equal(hitAt(20, 10), null)
    })

    for (const color of ['rgb(0, 0, 0)', 'oklab(0 0 0 / 0.5)']) {
        it(`does not edit text behind a header with background ${color}`, () => {
            paragraphUnder('<header></header>')
            box($('header'), { left: 0, top: 0, width: 600, height: 40 })
            style($('header'), { backgroundColor: color, position: 'absolute' })
            stack($('header'), $('p'), $('.wrapper'))

            assert.equal(hitAt(20, 10), null)
        })
    }

    it('does not edit text behind a ::before with a background, outside the box of its element', () => {
        paragraphUnder('<span class="banner">x</span>')
        box($('.banner'), { left: 0, top: 60, width: 10, height: 24 })
        style(
            $('.banner'),
            {
                content: '""',
                position: 'absolute',
                left: '0px',
                top: '0px',
                width: '600px',
                height: '40px',
                backgroundColor: 'rgb(255, 255, 255)',
            },
            '::before',
        )
        stack($('.banner'), $('p'), $('.wrapper'))

        assert.equal(hitAt(20, 10), null)
    })

    it('does not edit text under the decorative ::before of a transparent overlay', () => {
        paragraphUnder('<div class="overlay"></div>')
        box($('.overlay'), { left: 0, top: 0, width: 600, height: 100 })
        style($('.overlay'), { position: 'absolute' })
        style(
            $('.overlay'),
            {
                content: '""',
                position: 'absolute',
                left: '0px',
                top: '0px',
                width: '40px',
                height: '24px',
                backgroundColor: 'rgb(255, 0, 0)',
            },
            '::before',
        )
        stack($('.overlay'), $('p'), $('.wrapper'))

        assert.equal(hitAt(10, 10), null)
    })

    for (const overlay of [
        '<canvas width="600" height="40"></canvas>',
        '<img alt="" width="600" height="40" src="/a.gif">',
        '<svg width="600" height="40"><rect width="600" height="40"></rect></svg>',
    ]) {
        it(`does not edit text under ${overlay.slice(0, overlay.indexOf(' '))}>`, () => {
            paragraphUnder(overlay)
            const element = $('.wrapper').lastElementChild
            const elements = [...element.querySelectorAll('*')].reverse()

            for (const node of [element, ...elements]) box(node, { left: 0, top: 0, width: 600, height: 40 })
            stack(...elements, element, $('p'), $('.wrapper'))

            assert.equal(hitAt(20, 10), null)
        })
    }
})

describe('text below something invisible', () => {
    it('edits text under an overlay with a fully transparent oklab background, such as bg-black/0', () => {
        const paragraph = paragraphUnder('<div class="overlay"></div>')
        box($('.overlay'), { left: 0, top: 0, width: 600, height: 100 })
        style($('.overlay'), { position: 'absolute', backgroundColor: 'oklab(0 0 0 / 0)' })
        stack($('.overlay'), paragraph, $('.wrapper'))

        assert.equal(hitAt(20, 10), 'p')
    })

    it('edits text away from a small decorative dot on a transparent overlay', () => {
        const paragraph = paragraphUnder('<div class="overlay"></div>')
        box($('.overlay'), { left: 0, top: 0, width: 600, height: 100 })
        style($('.overlay'), { position: 'absolute' })
        style(
            $('.overlay'),
            {
                content: '""',
                position: 'absolute',
                left: '588px',
                top: '4px',
                width: '8px',
                height: '8px',
                backgroundColor: 'rgb(255, 0, 0)',
            },
            '::before',
        )
        stack($('.overlay'), paragraph, $('.wrapper'))

        assert.equal(hitAt(20, 10), 'p')
    })

    const invisibleLayers = {
        'a hover overlay with opacity 0': (layer) => {
            style(layer, { position: 'static' })
            style(
                layer,
                {
                    content: '""',
                    position: 'absolute',
                    left: '0px',
                    top: '0px',
                    width: '600px',
                    height: '100px',
                    backgroundColor: 'rgba(0, 0, 0, 0.3)',
                    opacity: '0',
                },
                '::after',
            )
        },
        'a sibling with a background and opacity 0': (layer) => {
            box(layer, { left: 0, top: 0, width: 600, height: 100 })
            style(layer, { position: 'absolute', backgroundColor: 'rgb(255, 255, 255)', opacity: '0' })
        },
        'a hidden sibling with a background': (layer) => {
            box(layer, { left: 0, top: 0, width: 600, height: 100 })
            style(layer, { position: 'absolute', backgroundColor: 'rgb(255, 255, 255)', visibility: 'hidden' })
        },
    }

    for (const [name, setUp] of Object.entries(invisibleLayers)) {
        it(`edits text under ${name}`, () => {
            const paragraph = paragraphUnder('<div class="layer"></div>')
            setUp($('.layer'))
            stack($('.layer'), paragraph, $('.wrapper'))

            assert.equal(hitAt(20, 10), 'p')
        })
    }

    it('edits text under a child with a background inside a parent with opacity 0', () => {
        const paragraph = paragraphUnder('<div class="menu"><div class="item"></div></div>')
        box($('.menu'), { left: 0, top: 0, width: 600, height: 100 })
        box($('.item'), { left: 0, top: 0, width: 600, height: 100 })
        style($('.menu'), { position: 'absolute', opacity: '0' })
        style($('.item'), { backgroundColor: 'rgb(255, 255, 255)' })
        stack($('.item'), $('.menu'), paragraph, $('.wrapper'))

        assert.equal(hitAt(20, 10), 'p')
    })
})

describe('the place of a positioned ::before', () => {
    const decoration = { content: '""', position: 'absolute', backgroundColor: 'rgb(255, 0, 0)' }

    it('counts its margins', () => {
        const paragraph = paragraphUnder('<div class="overlay"></div>')
        box($('.overlay'), { left: 0, top: 0, width: 600, height: 100 })
        style($('.overlay'), { position: 'absolute' })
        style(
            $('.overlay'),
            { ...decoration, left: '0px', top: '0px', marginLeft: '300px', width: '40px', height: '24px' },
            '::before',
        )
        stack($('.overlay'), paragraph, $('.wrapper'))

        assert.equal(hitAt(10, 10), 'p')
    })

    it('is placed against its positioned ancestor rather than a static table cell', () => {
        paragraphUnder('<table><tbody><tr><td>cell</td></tr></tbody></table>')
        box($('table'), { left: 0, top: 24, width: 40, height: 24 })
        box($('td'), { left: 0, top: 24, width: 40, height: 24 })
        offsetParent($('td'), $('td'))
        style($('td'), { ...decoration, left: '0px', top: '0px', width: '200px', height: '24px' }, '::before')
        stack($('td'), $('tr'), $('tbody'), $('table'), $('p'), $('.wrapper'))

        assert.equal(hitAt(10, 10), null)
    })

    it('does not count when moved with a transform, such as centred with translateX(-50%)', () => {
        const paragraph = paragraphUnder('<div class="overlay"></div>')
        box($('.overlay'), { left: 0, top: 0, width: 600, height: 100 })
        style($('.overlay'), { position: 'absolute' })
        // Placed from 300px, then moved back 20px: it really covers 280-320px, so the text at 330px shows.
        style(
            $('.overlay'),
            {
                ...decoration,
                left: '300px',
                top: '0px',
                width: '40px',
                height: '24px',
                transform: 'matrix(1, 0, 0, 1, -20, 0)',
            },
            '::before',
        )
        stack($('.overlay'), paragraph, $('.wrapper'))

        assert.equal(hitAt(330, 10), 'p')
    })
})

describe('performance', () => {
    it('reads computed styles about once per element under the point', () => {
        const fields = Array.from({ length: 30 }, (_, i) => `<span data-preview-field="${i}"> </span>`).join('')
        const layers = Array.from({ length: 30 }, () => '<div class="layer"></div>').join('')
        page(`<div class="wrapper">${fields}${layers}</div>`)
        const elements = [...document.querySelectorAll('.layer')].reverse()
        const spans = [...document.querySelectorAll('span')].reverse()

        for (const element of [...elements, ...spans]) box(element, { left: 0, top: 0, width: 600, height: 200 })
        stack(...elements, ...spans, $('.wrapper'), document.body, document.documentElement)
        const before = styleReads()

        markedTextAt(100, 100)

        const reads = styleReads() - before
        assert.ok(reads <= (elements.length + spans.length + 3) * 3, `${reads} reads`)
    })
})
