/*
 * Writing file: the landing's latest posts as a file of cards standing on edge, in real CSS 3D.
 *
 * Adapted from Annnimate's "Card file hero". Every card eases toward its own lift on its own clock, so a
 * fast sweep of the pointer leaves a wave behind it. The newest post stands lifted out of the file once
 * the cards have dealt in. Clicking a card lifts it out the same way, then the browser carries that card
 * into the post's hero with a cross-document view transition (the post page opts in too).
 *
 * The cards are built from the [data-writing-post] list in the section, which is also what shows
 * without JS. A short list is repeated to fill the file; only the first copy of each post is focusable.
 */
import { gsap } from 'gsap';
import { CustomEase } from 'gsap/CustomEase';
import { getLanguage } from './language.js';

gsap.registerPlugin(CustomEase);
CustomEase.create('writingRise', 'M0,0 C0.3,0.9 0.1,1 1,1');

// Pitch, spacing and ratio come from the reference; the file is shorter since it holds a handful of posts
const COUNT = 9;
const ANGLE = 45;
const PITCH = 15;
const GAP = 0.42;
const CARD_RATIO = 1.42;
const PERSPECTIVE = 14;
const RAD = Math.PI / 180;
const LIFT_SHARE = 0.22;
const FALLOFF = 1.3;
const OPEN_COVER = 0.1;
const OPEN_LOWER = 0.1;
const NEIGHBOUR_BOOST = 1.4;
const DEAL_RISE = 0.85;
const CARD_LIFT_DUR = 0.55;
const DEAL_DUR = 0.95;
const DEAL_STAGGER = 0.026;
const RISE_DUR = 0.9;
const SINK_DUR = 0.55;
// How long a clicked card rises before the page hands it to the post
const GO_DELAY = 0.45;
const SNAP_DUR = 0.75;
const FLICK = 160;
const DRAG_THRESHOLD = 6;
const RESIZE_DEBOUNCE = 150;

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const coarse = window.matchMedia('(pointer: coarse)');

// Only the card a visitor clicked travels into the post; any other way off the landing skips the transition
window.addEventListener('pageswap', (event) => {
    if (event.viewTransition && !document.documentElement.hasAttribute('data-post-transition')) {
        event.viewTransition.skipTransition();
    }
});

// Coming back from the post through the bfcache: the old card still carries the transition name
window.addEventListener('pageshow', () => {
    document.documentElement.removeAttribute('data-post-transition');
    document.querySelectorAll('[data-writing-card]').forEach((card) => card.style.removeProperty('view-transition-name'));
});

function initWritingFile(container) {
    const stage = container.querySelector('[data-writing-stage]');
    const deck = container.querySelector('[data-writing-deck]');
    const items = Array.from(container.querySelectorAll('[data-writing-post]'));

    if (!stage || !deck || !items.length) {
        return;
    }

    let cards = [];
    let count = 0;
    let featured = 0;
    const geo = { sw: 0, sh: 0, w: 0, h: 0, ox: 0, oy: 0, persp: 1, gap: 0, coverLift: 0, stepX: 1, lefts: [], rightEdge: 0 };
    const hover = { f: 0, amp: 0 };
    const view = { offset: 0 };
    let openIndex = -1;
    let hoverF = null;
    let isTouch = coarse.matches;
    let dirty = false;
    let drag = null;
    let justDragged = false;
    let dealt = false;
    let leaving = false;
    let dealTl = null;
    let snapTween = null;
    let resizeTimer = null;

    const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v));

    function readPost(li) {
        const link = li.querySelector('a');
        const img = li.querySelector('img');
        const pick = (selector) => li.querySelector(selector)?.textContent.trim() ?? '';

        return {
            href: link.href,
            lang: li.getAttribute('lang') || 'en',
            title: pick('.writing-title'),
            excerpt: pick('.writing-excerpt'),
            date: pick('.writing-meta time'),
            src: img ? img.getAttribute('src') : '',
        };
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        node.className = className;
        if (text) {
            node.textContent = text;
        }

        return node;
    }

    function makeCard(post, i, isCopy) {
        const card = el('a', 'writing-card3d');
        card.href = post.href;
        card.lang = post.lang;
        card.setAttribute('data-writing-card', String(i));
        card.setAttribute('aria-label', post.title);

        if (isCopy) {
            card.tabIndex = -1;
            card.setAttribute('aria-hidden', 'true');
        }

        if (post.src) {
            const img = el('img', 'writing-card3d-img');
            img.src = post.src;
            img.alt = '';
            img.decoding = 'async';
            card.appendChild(img);
        } else {
            card.classList.add('is-plain');
            card.appendChild(el('span', 'writing-card3d-mark', 'n/h'));
        }

        card.append(el('span', 'writing-card3d-title', post.title), el('span', 'writing-card3d-date mono', post.date));

        if (post.excerpt) {
            card.appendChild(el('span', 'writing-card3d-line', post.excerpt));
        }

        return card;
    }

    // The posts showing in the visitor's language, newest first
    function visiblePosts() {
        const language = getLanguage();

        return items.filter((li) => !li.dataset.lang || li.dataset.lang === language).map(readPost);
    }

    function build() {
        const posts = visiblePosts();
        gsap.killTweensOf(cards);
        deck.textContent = '';
        cards = [];
        openIndex = -1;
        count = Math.max(COUNT, posts.length);

        // The newest post sits in the middle of the file, the rest of the list follows it to the right
        featured = Math.floor((count - 1) / 2);

        for (let i = 0; i < count; i++) {
            const offset = (((i - featured) % posts.length) + posts.length) % posts.length;
            const isCopy = i < featured || i >= featured + posts.length;
            const card = makeCard(posts[offset], i, isCopy);
            deck.appendChild(card);

            const c = { el: card, deal: dealt ? 0 : 1, lift: 0, open: 0, openShown: -1, i };
            c.liftTo = gsap.quickTo(c, 'lift', { duration: CARD_LIFT_DUR, ease: 'writingRise', onUpdate: requestRender });
            cards.push(c);
        }

        view.offset = isTouch ? featured : (count - 1) / 2;
        measure();

        if (dealt) {
            cards[featured].open = 1;
            openIndex = featured;
        }

        render();
    }

    function restPose(i) {
        const s = (i - view.offset) * geo.gap;

        return { tx: geo.ox, ty: geo.oy, rx: -PITCH, px: s * Math.cos(ANGLE * RAD), pz: s * Math.sin(ANGLE * RAD), ry: 90 - ANGLE, ly: 0 };
    }

    function bump(d) {
        const t = d / FALLOFF;

        return Math.exp(-Math.LN2 * t * t);
    }

    function liftOf(c) {
        const f = isTouch ? view.offset : hover.f;
        const next = cards[c.i + 1];
        const near = Math.max(cards[c.i - 1]?.open ?? 0, next?.open ?? 0);
        let share = Math.max(c.lift, hover.amp * bump(c.i - f));

        if (near > 0) {
            share = Math.max(share, near * NEIGHBOUR_BOOST * bump(1));
        }

        const px = geo.h * LIFT_SHARE * share;

        if (c.open <= 0) {
            return px;
        }

        const top = maxLift(c.i);
        const target = Math.min(geo.coverLift + (next ? liftOf(next) : 0), top) - OPEN_LOWER * geo.h;

        return Math.min(px + (target - px) * c.open, top);
    }

    function toTransform(c) {
        const p = restPose(c.i);
        const ly = -liftOf(c) - c.deal * geo.h * DEAL_RISE;

        return `translate3d(${p.tx - geo.w / 2}px,${p.ty - geo.h / 2}px,0px) rotateX(${p.rx}deg) translate3d(${p.px}px,0px,${p.pz}px) rotateY(${p.ry}deg) translate3d(0px,${ly}px,0px)`;
    }

    function project(p, lx, ly) {
        const ry = p.ry * RAD;
        const rx = p.rx * RAD;
        const x = lx * Math.cos(ry) + p.px;
        const z = -lx * Math.sin(ry) + p.pz;
        const y = ly + p.ly;
        const y2 = y * Math.cos(rx) - z * Math.sin(rx);
        const z2 = y * Math.sin(rx) + z * Math.cos(rx);
        const k = geo.persp / (geo.persp - z2);

        return { x: geo.sw / 2 + (p.tx + x - geo.sw / 2) * k, y: geo.sh / 2 + (p.ty + y2 - geo.sh / 2) * k };
    }

    function measure() {
        const r = stage.getBoundingClientRect();
        const portrait = r.width / r.height < 0.9;
        geo.sw = r.width;
        geo.sh = r.height;
        geo.w = portrait ? Math.min(r.width * 0.56, r.height * 0.34) : Math.min(r.width * 0.25, r.height * 0.42);
        geo.h = geo.w * CARD_RATIO;
        geo.ox = r.width * (portrait ? 0.5 : 0.5);
        geo.oy = r.height * (portrait ? 0.86 : 1.0);
        geo.persp = Math.max(r.width, r.height) * PERSPECTIVE;
        geo.gap = geo.w * GAP;
        stage.style.perspective = `${geo.persp}px`;
        container.style.setProperty('--writing-cw', `${geo.w}px`);

        if (!isTouch) {
            view.offset = (count - 1) / 2;
        }

        cacheRest();
        geo.coverLift = coverLift();
    }

    // How far a card must rise so the cards in front cover only OPEN_COVER of it
    function coverLift() {
        const k = Math.min(count - 2, Math.floor(count / 2));

        if (k < 0) {
            return geo.h * 0.8;
        }

        const p = restPose(k);
        const o = project(p, -geo.w / 2, -geo.h / 2);
        const ux = project(p, -geo.w / 2 + 100, -geo.h / 2);
        const vy = project(p, -geo.w / 2, -geo.h / 2 + 100);
        const n = project(restPose(k + 1), -geo.w / 2, -geo.h / 2);
        const u = [(ux.x - o.x) / 100, (ux.y - o.y) / 100];
        const v = [(vy.x - o.x) / 100, (vy.y - o.y) / 100];
        const det = u[0] * v[1] - u[1] * v[0];
        const a = ((n.x - o.x) * v[1] - (n.y - o.y) * v[0]) / det;
        const b = (u[0] * (n.y - o.y) - u[1] * (n.x - o.x)) / det;
        const shown = Math.max(1, geo.w - a) / geo.w;

        return Math.max(0, geo.h - b - (OPEN_COVER * geo.h) / shown);
    }

    function cacheRest() {
        const saved = view.offset;
        view.offset = (count - 1) / 2;
        geo.lefts = cards.map((c) => project(restPose(c.i), -geo.w / 2, -geo.h / 2));
        geo.rightEdge = project(restPose(count - 1), geo.w / 2, -geo.h / 2).x;
        geo.stepX = count > 1 ? Math.max(1, (geo.lefts[count - 1].x - geo.lefts[0].x) / (count - 1)) : geo.w;
        view.offset = saved;
    }

    // The highest lift that keeps a card's top corners clear of the section header
    function maxLift(i) {
        const p = restPose(i);
        const header = container.querySelector('.writing-file-top');
        const margin = header ? header.getBoundingClientRect().bottom - stage.getBoundingClientRect().top + 24 : 48;
        let best = Infinity;

        for (const lx of [-geo.w / 2, geo.w / 2]) {
            p.ly = 0;
            const y0 = project(p, lx, -geo.h / 2).y;
            p.ly = -100;
            const y1 = project(p, lx, -geo.h / 2).y;
            best = Math.min(best, ((y0 - margin) * 100) / Math.max(0.001, y0 - y1));
        }

        return Math.max(0, best);
    }

    function render() {
        dirty = false;
        cards.forEach((c) => {
            c.el.style.transform = toTransform(c);
            const hidden = c.deal >= 1;

            if (hidden !== c.hidden) {
                c.el.style.visibility = hidden ? 'hidden' : '';
                c.hidden = hidden;
            }

            if (c.open !== c.openShown) {
                c.el.style.setProperty('--writing-open', String(Math.min(1, c.open)));
                c.openShown = c.open;
            }
        });
    }

    function requestRender() {
        dirty = true;
    }

    function tick() {
        if (dirty) {
            render();
        }
    }

    function indexAt(mx) {
        const L = geo.lefts;

        if (!L.length || mx < L[0].x || mx > geo.rightEdge) {
            return null;
        }

        let i = L.length - 1;
        while (i > 0 && mx < L[i].x) {
            i--;
        }

        const next = i < L.length - 1 ? L[i + 1].x : geo.rightEdge;

        return i - 0.5 + (mx - L[i].x) / Math.max(1, next - L[i].x);
    }

    function cardIndex(target) {
        const card = target?.closest?.('[data-writing-card]');

        return card && container.contains(card) ? parseInt(card.getAttribute('data-writing-card'), 10) : -1;
    }

    function liftAround(f) {
        cards.forEach((c) => c.liftTo(f === null ? 0 : bump(c.i - f)));
    }

    function openCard(i, duration = RISE_DUR) {
        if (i < 0 || i >= cards.length) {
            return;
        }

        openIndex = i;
        cards.forEach((c) => {
            if (c.i !== i && c.open > 0) {
                gsap.to(c, { open: 0, duration: SINK_DUR, ease: 'writingRise', overwrite: 'auto', onUpdate: requestRender });
            }
        });
        gsap.to(cards[i], { open: 1, duration, ease: 'writingRise', overwrite: 'auto', onUpdate: requestRender });
    }

    function slideTo(i) {
        snapTween?.kill();
        snapTween = gsap.to(view, { offset: clamp(i, 0, count - 1), duration: SNAP_DUR, ease: 'writingRise', onUpdate: requestRender });
    }

    // Lift the card out of the file, then let the browser carry it into the post's hero
    function goTo(i) {
        const card = cards[i];

        if (!card || leaving) {
            return;
        }

        const href = card.el.href;
        const canMorph = 'onpagereveal' in window && !reduceMotion.matches;

        if (reduceMotion.matches) {
            window.location.href = href;

            return;
        }

        leaving = true;
        openCard(i, GO_DELAY + 0.2);

        gsap.delayedCall(GO_DELAY, () => {
            if (canMorph) {
                card.el.style.viewTransitionName = 'post-image';
                document.documentElement.setAttribute('data-post-transition', '');
            }

            leaving = false;
            window.location.href = href;
        });
    }

    function handlePointerMove(event) {
        if (event.pointerType === 'touch' || isTouch) {
            dragMove(event);

            return;
        }

        hoverF = cardIndex(event.target) === -1 ? null : indexAt(event.clientX - stage.getBoundingClientRect().left);
        liftAround(hoverF);
    }

    function handlePointerLeave() {
        hoverF = null;

        if (!isTouch) {
            liftAround(null);
        }
    }

    function handlePointerDown(event) {
        justDragged = false;

        if (!isTouch || cardIndex(event.target) === -1) {
            return;
        }

        snapTween?.kill();
        drag = { x: event.clientX, start: view.offset, moved: false, lastX: event.clientX, lastT: performance.now(), v: 0 };
    }

    function dragMove(event) {
        if (!drag) {
            return;
        }

        const dx = event.clientX - drag.x;

        if (!drag.moved && Math.abs(dx) < DRAG_THRESHOLD) {
            return;
        }

        const now = performance.now();
        drag.moved = true;
        drag.v = (event.clientX - drag.lastX) / Math.max(1, now - drag.lastT);
        drag.lastX = event.clientX;
        drag.lastT = now;
        view.offset = clamp(drag.start - dx / geo.stepX, 0, count - 1);
        requestRender();
    }

    function handlePointerUp() {
        if (!drag) {
            return;
        }

        if (drag.moved) {
            justDragged = true;
            slideTo(Math.round(view.offset - (drag.v * FLICK) / geo.stepX));
        }

        drag = null;
    }

    function handleClick(event) {
        const i = cardIndex(event.target);

        // New tabs and windows keep the plain link
        if (i === -1 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
            return;
        }

        event.preventDefault();

        if (justDragged) {
            justDragged = false;

            return;
        }

        // On a phone the first tap brings a card to the middle, the second opens it
        if (isTouch && i !== Math.round(view.offset)) {
            slideTo(i);
            openCard(i);

            return;
        }

        goTo(i);
    }

    function handleFocusIn(event) {
        const i = cardIndex(event.target);

        if (i === -1) {
            return;
        }

        if (isTouch) {
            slideTo(i);
        }

        openCard(i);
    }

    function handleResize() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            measure();
            render();
        }, RESIZE_DEBOUNCE);
    }

    function deal() {
        dealt = true;

        if (reduceMotion.matches) {
            cards.forEach((c) => (c.deal = 0));
            cards[featured].open = 1;
            openIndex = featured;
            render();

            return;
        }

        dealTl = gsap.timeline({ onUpdate: requestRender });
        dealTl.fromTo(cards, { deal: 1 }, { deal: 0, duration: DEAL_DUR, ease: 'writingRise', stagger: DEAL_STAGGER }, 0);
        dealTl.call(() => openCard(featured), null, DEAL_DUR * 0.7);
    }

    container.classList.add('is-ready');
    build();

    // The cards live on the section, so the bubbling events cover them; drags end anywhere on the page
    container.addEventListener('pointermove', handlePointerMove);
    container.addEventListener('pointerleave', handlePointerLeave);
    container.addEventListener('pointerdown', handlePointerDown);
    window.addEventListener('pointerup', handlePointerUp);
    window.addEventListener('pointercancel', handlePointerUp);
    container.addEventListener('click', handleClick);
    container.addEventListener('focusin', handleFocusIn);
    window.addEventListener('resize', handleResize);
    window.addEventListener('blur', handlePointerLeave);
    window.addEventListener('language:change', build);
    coarse.addEventListener('change', () => {
        isTouch = coarse.matches;
        build();
    });
    gsap.ticker.add(tick);

    const io = new IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
            io.disconnect();
            deal();
        }
    }, { threshold: 0.25 });
    io.observe(container);
}

document.querySelectorAll('[data-writing-file]').forEach(initWritingFile);
