/*
 * Linked panels (adapted from Annnimate's "Linked Panels"): a stack of panels drawn as ONE SVG path,
 * joined by concave necks that stretch on hover and snap when a panel is pulled away.
 * Every [data-anm-linked-panels] element is a stack; its data-anm-* attributes configure it.
 *
 * Drawn as separate shapes, a neck and its panel meet on a tangent seam that shimmers in motion;
 * one path re-solved from live geometry on every frame has no seam.
 */
import { gsap } from 'gsap';
import { CustomEase } from 'gsap/CustomEase';

gsap.registerPlugin(CustomEase);

if (!CustomEase.get('annnimate')) {
    CustomEase.create('annnimate', 'M0,0 C0.3,0.9 0.1,1 1,1');
}

const SVG_NS = 'http://www.w3.org/2000/svg';
const HALF_PI = Math.PI / 2;
const BISECT_STEPS = 24;
const HOVER_OUT_SCALE = 0.85;
const MORE_RISE = 10;
// Under full tension the neck keeps this share of its width, which is also
// the width the two stubs start from when it snaps.
const SNAP_WIDTH = 0.2;
const THIN_CURVE = 1.4;
// Until the neck snaps, a pull moves the panels only this fraction of the
// pointer travel, so the stretch reads as resistance.
const PULL_GIVE = 0.62;
const PULL_SLOP = 4;
const FREE_TRAVEL = 1.4;
const SNAP_DUR = 0.62;
const SPRING_DUR = 0.9;
// How far an overshooting ease may push a returning segment into its
// neighbour, as a share of the rest gap, so panels never overlap.
const SQUASH_LIMIT = 0.75;
const RETURN_DUR = 0.95;
const HEAL_AT = 0.42;
const HEAL_DUR = 0.7;
const RESIZE_DEBOUNCE_MS = 150;

// --- Geometry: boxes live in (u, v) space, v runs along the stack ---
function round(n) { return Math.round(n * 100) / 100; }
function clamp01(n) { return Math.max(0, Math.min(1, n)); }

function pt(u, v) { return { u, v }; }
function seg(a, b) { return { t: 'L', a, b }; }
function arc(cu, cv, r, a0, a1) { return { t: 'A', cu, cv, r, a0, a1 }; }
function startOf(p) { return p.t === 'L' ? p.a : pt(p.cu + p.r * Math.cos(p.a0), p.cv + p.r * Math.sin(p.a0)); }
function endOf(p) { return p.t === 'L' ? p.b : pt(p.cu + p.r * Math.cos(p.a1), p.cv + p.r * Math.sin(p.a1)); }

function reversePrims(prims) {
    return prims.slice().reverse().map((p) => (p.t === 'L' ? seg(p.b, p.a) : arc(p.cu, p.cv, p.r, p.a1, p.a0)));
}

function flipPrimsV(prims) {
    return prims.map((p) => (p.t === 'L'
        ? seg(pt(p.a.u, -p.a.v), pt(p.b.u, -p.b.v))
        : arc(p.cu, -p.cv, p.r, -p.a0, -p.a1)));
}

function flipPrimsU(prims) {
    return prims.map((p) => (p.t === 'L'
        ? seg(pt(-p.a.u, p.a.v), pt(-p.b.u, p.b.v))
        : arc(-p.cu, p.cv, p.r, Math.PI - p.a0, Math.PI - p.a1)));
}

function boxFlipV(b) { return { u0: b.u0, u1: b.u1, v0: -b.v1, v1: -b.v0, r: b.r }; }
function boxFlipU(b) { return { u0: -b.u1, u1: -b.u0, v0: b.v0, v1: b.v1, r: b.r }; }

// The fillet under box A's right side that lands on a neck edge at u = un.
// With room on A's flat edge it is a plain quarter turn; once the neck reaches
// the corner it rolls along A's corner circle, so the convex and concave arcs
// always share a tangent (the hourglass necks of a tag).
function filletBelow(box, un, rn) {
    const R = box.r;
    const cu = box.u1 - R;
    const cv = box.v1 - R;

    if (un + rn <= cu) {
        const flat = [arc(cu, cv, R, 0, HALF_PI), seg(pt(cu, box.v1), pt(un + rn, box.v1))];
        if (rn > 0) {
            flat.push(arc(un + rn, box.v1 + rn, rn, -HALF_PI, -Math.PI));
        }
        return { v: box.v1 + rn, prims: flat };
    }

    const du = un + rn - cu;
    const reach = R + rn;
    const fv = cv + Math.sqrt(Math.max(0, reach * reach - du * du));
    const phi = Math.atan2(fv - cv, du);
    const rolled = [arc(cu, cv, R, 0, phi)];
    if (rn > 0) {
        rolled.push(arc(un + rn, fv, rn, phi + Math.PI, Math.PI));
    }
    return { v: fv, prims: rolled };
}

function filletAbove(box, un, rn) {
    const f = filletBelow(boxFlipV(box), un, rn);
    return { v: -f.v, prims: reversePrims(flipPrimsV(f.prims)) };
}

// The fillet radius that lands box A's fillet on the neck edge at v = m.
function radiusBelowAt(box, un, m) {
    const R = box.r;
    const cu = box.u1 - R;
    const flat = m - box.v1;
    if (un + flat <= cu) {
        return Math.max(0, flat);
    }
    const a = un - cu;
    const b = m - (box.v1 - R);
    const den = 2 * (R - a);
    if (den <= 1e-6) {
        return 0;
    }
    return Math.max(0, (a * a + b * b - R * R) / den);
}

function radiusAboveAt(box, un, m) { return radiusBelowAt(boxFlipV(box), un, -m); }

// When the two fillets would overlap on the neck edge, both shrink to the
// radius at which they meet in one point: a short gap pinches to a waist
// instead of folding over itself.
function neckSide(A, B, un, rn) {
    let fa = filletBelow(A, un, rn);
    let fb = filletAbove(B, un, rn);
    if (fa.v > fb.v) {
        let lo = fb.v;
        let hi = fa.v;
        for (let i = 0; i < BISECT_STEPS; i++) {
            const mid = (lo + hi) / 2;
            if (radiusBelowAt(A, un, mid) < radiusAboveAt(B, un, mid)) {
                lo = mid;
            } else {
                hi = mid;
            }
        }
        const m = (lo + hi) / 2;
        fa = filletBelow(A, un, radiusBelowAt(A, un, m));
        fb = filletAbove(B, un, radiusAboveAt(B, un, m));
    }
    return fa.prims.concat([seg(pt(un, fa.v), pt(un, fb.v))], fb.prims);
}

function stubBelow(A, c, width, length, rn) {
    const un = c + width / 2;
    const f = filletBelow(A, un, rn);
    const tipV = Math.max(f.v, A.v1 + length - width / 2);
    return f.prims.concat([seg(pt(un, f.v), pt(un, tipV)), arc(c, tipV, width / 2, 0, HALF_PI)]);
}

function stubAbove(B, c, width, length, rn) {
    return reversePrims(flipPrimsV(stubBelow(boxFlipV(B), c, width, length, rn)));
}

function neckSpan(A, B) {
    const lo = Math.max(A.u0, B.u0);
    const hi = Math.min(A.u1, B.u1);
    return { c: (lo + hi) / 2, room: Math.max(0, hi - lo) };
}

function stubPrims(A, B, j, below) {
    const span = neckSpan(A, B);
    const w = span.room * j.neck * SNAP_WIDTH * j.stub;
    const len = j.snapHalf * j.stub;
    const rn = j.fillet * j.stub;
    return below ? stubBelow(A, span.c, w, len, rn) : stubAbove(B, span.c, w, len, rn);
}

// The right half of one connected run of boxes, from its top centre to its
// bottom centre. The left half is the same walk on mirrored boxes.
function rightHalf(boxes, js, first, last) {
    const top = boxes[first];
    const bot = boxes[last];
    const above = first > 0 ? js[first - 1] : null;
    const below = last < boxes.length - 1 ? js[last] : null;
    let prims = [];

    if (above && above.stub > 0) {
        prims = stubPrims(boxes[first - 1], top, above, false);
    } else {
        prims.push(seg(pt((top.u0 + top.u1) / 2, top.v0), pt(top.u1 - top.r, top.v0)));
        prims.push(arc(top.u1 - top.r, top.v0 + top.r, top.r, -HALF_PI, 0));
    }

    for (let i = first; i < last; i++) {
        const span = neckSpan(boxes[i], boxes[i + 1]);
        const half = (span.room * js[i].neck) / 2;
        prims = prims.concat(neckSide(boxes[i], boxes[i + 1], span.c + half, js[i].fillet));
    }

    if (below && below.stub > 0) {
        prims = prims.concat(stubPrims(bot, boxes[last + 1], below, true));
    } else {
        prims.push(arc(bot.u1 - bot.r, bot.v1 - bot.r, bot.r, 0, HALF_PI));
        prims.push(seg(pt(bot.u1 - bot.r, bot.v1), pt((bot.u0 + bot.u1) / 2, bot.v1)));
    }
    return prims;
}

function samePoint(a, b) { return Math.abs(a.u - b.u) < 0.01 && Math.abs(a.v - b.v) < 0.01; }

function emitPath(prims, horizontal, pad) {
    const out = [];
    let cur = null;
    const xy = (p) => (horizontal ? [p.v + pad, p.u + pad] : [p.u + pad, p.v + pad]);
    const goTo = (p) => {
        const q = xy(p);
        if (!cur) {
            out.push('M', round(q[0]), round(q[1]));
        } else if (!samePoint(cur, p)) {
            out.push('L', round(q[0]), round(q[1]));
        }
        cur = p;
    };

    prims.forEach((p) => {
        goTo(startOf(p));
        const e = endOf(p);
        const sweep = p.t === 'A' ? p.a1 - p.a0 : 0;
        if (p.t === 'L' || p.r < 0.01 || Math.abs(sweep) < 1e-4) {
            goTo(e);
            return;
        }
        // Swapping the axes for a horizontal stack is a mirror, which flips every arc's sweep
        const q = xy(e);
        out.push('A', round(p.r), round(p.r), 0, Math.abs(sweep) > Math.PI ? 1 : 0,
            (sweep > 0) !== horizontal ? 1 : 0, round(q[0]), round(q[1]));
        cur = e;
    });
    out.push('Z');
    return out.join(' ');
}

// Segment boxes in, one path string out. Every broken neck starts a new
// sub-path, so a detached segment is simply a second closed shape.
function buildPath(boxes, js, horizontal, pad) {
    const parts = [];
    const mirrored = boxes.map(boxFlipU);
    let first = 0;
    for (let i = 0; i < boxes.length; i++) {
        if (i < boxes.length - 1 && js[i].bond > 0) {
            continue;
        }
        const right = rightHalf(boxes, js, first, i);
        const left = reversePrims(flipPrimsU(rightHalf(mirrored, js, first, i)));
        parts.push(emitPath(right.concat(left), horizontal, pad));
        first = i + 1;
    }
    return parts.join(' ');
}

function initLinkedPanels(container) {
    const segEls = Array.from(container.querySelectorAll('[data-anm-lp-segment]'));
    const image = container.querySelector('[data-anm-lp-image]');

    if (!segEls.length) {
        return;
    }

    const config = container.dataset;
    const radius = parseFloat(config.anmRadius || '16');
    const neckPercent = parseFloat(config.anmNeck || '80');
    const neckRadius = parseFloat(config.anmNeckRadius || '20');
    const gap = parseFloat(config.anmGap || '8');
    const stretch = parseFloat(config.anmStretch || '14');
    const detach = parseFloat(config.anmDetach || '90');
    const duration = parseFloat(config.anmDuration || '1.1');
    const ease = config.anmEase || 'elastic.out(1, 0.55)';

    let horizontal = false;
    let pad = 0;
    let reducedMotion = false;
    let resizeTimer = null;
    let returnTl = null;
    let drag = null;
    const pull = { k: -1, sign: 1, disp: 0 };
    const segs = segEls.map((el) => ({
        el, more: el.querySelector('[data-anm-lp-more]'), base: null, r: 0, grow: 0, h: 0, off: 0, len: 0,
    }));
    const joins = segs.slice(1).map(() => ({ rest: 0, bond: 1, stub: 0, gap: 0, tension: 0 }));

    const dur = (d) => (reducedMotion ? 0 : d);

    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('class', 'lp-surface');
    svg.setAttribute('aria-hidden', 'true');
    const shape = document.createElementNS(SVG_NS, 'path');
    shape.setAttribute('class', image ? 'lp-shape lp-shape-clear' : 'lp-shape');
    svg.appendChild(shape);
    container.insertBefore(svg, container.firstChild);

    function toLocal(b, r, off, len) {
        const box = horizontal
            ? { u0: b.y, u1: b.y + b.h, v0: b.x + off, v1: b.x + b.w + off + len }
            : { u0: b.x, u1: b.x + b.w, v0: b.y + off, v1: b.y + b.h + off + len };
        box.r = Math.max(0, Math.min(r, (box.u1 - box.u0) / 2, (box.v1 - box.v0) / 2));
        return box;
    }

    // A hovered segment grows and pushes its neighbours away by `stretch` on
    // each side. The weighted anchor keeps the hovered segment where it is,
    // so the content under the cursor never slides away from it.
    function layoutOffsets() {
        let acc = 0;
        let weight = 0;
        let anchor = 0;
        segs.forEach((s, i) => {
            s.len = s.grow * s.h;
            s.off = acc;
            weight += Math.max(0, s.h);
            anchor += Math.max(0, s.h) * acc;
            if (i < joins.length) {
                acc += s.len + stretch * Math.max(s.h, segs[i + 1].h);
            }
        });
        const shift = weight > 1e-4 ? anchor / weight : 0;
        const pulled = joins[pull.sign > 0 ? pull.k - 1 : pull.k];
        const disp = pulled ? Math.max(pull.disp, -pulled.rest * SQUASH_LIMIT) : pull.disp;
        segs.forEach((s, i) => {
            s.off -= shift;
            if (disp && (pull.sign > 0 ? i >= pull.k : i <= pull.k)) {
                s.off += disp * pull.sign;
            }
        });
    }

    function solveJoins(boxes) {
        return joins.map((j, i) => {
            j.gap = boxes[i + 1].v0 - boxes[i].v1;
            j.tension = clamp01((j.gap - j.rest) / detach);
            const thin = 1 - (1 - SNAP_WIDTH) * Math.pow(j.tension, THIN_CURVE);
            const intact = j.bond > 0;
            return {
                bond: j.bond,
                neck: (neckPercent / 100) * (intact ? thin * j.bond : 1),
                fillet: neckRadius * (intact ? j.bond : 1),
                stub: intact ? 0 : j.stub,
                snapHalf: (j.rest + detach) / 2,
            };
        });
    }

    function render() {
        layoutOffsets();
        const boxes = segs.map((s) => toLocal(s.base, s.r, s.off, s.len));
        const d = buildPath(boxes, solveJoins(boxes), horizontal, pad);
        shape.setAttribute('d', d);
        if (image) {
            image.style.clipPath = `path("${d}")`;
        }
        segs.forEach((s) => {
            gsap.set(s.el, horizontal ? { x: s.off, y: 0, force3D: true } : { y: s.off, x: 0, force3D: true });
            if (s.more) {
                s.more.style.setProperty('--lp-hide', `${round(s.grow - s.len)}px`);
                s.more.style.setProperty('--lp-rise', `${round((1 - s.h) * MORE_RISE)}px`);
            }
        });
    }

    function measure() {
        horizontal = window.getComputedStyle(container).flexDirection.startsWith('row');
        let maxGrow = 0;
        segs.forEach((s) => {
            s.base = { x: s.el.offsetLeft, y: s.el.offsetTop, w: s.el.offsetWidth, h: s.el.offsetHeight };
            s.r = parseFloat(s.el.dataset.anmRadius || radius);
            s.grow = s.more ? (horizontal ? s.more.offsetWidth : s.more.offsetHeight) : 0;
            // A vertical pull would fight page scrolling on touch, so touch only pulls horizontal stacks
            s.el.style.touchAction = horizontal ? 'pan-y' : '';
            maxGrow = Math.max(maxGrow, s.grow);
        });
        joins.forEach((j, i) => {
            const a = segs[i].base;
            const b = segs[i + 1].base;
            j.rest = horizontal ? b.x - (a.x + a.w) : b.y - (a.y + a.h);
        });
        pad = Math.ceil(Math.max(maxGrow + stretch * 2, detach * (1 + FREE_TRAVEL))) + 24;
        container.style.setProperty('--lp-pad', `${pad}px`);
        svg.setAttribute('width', String(container.offsetWidth + pad * 2));
        svg.setAttribute('height', String(container.offsetHeight + pad * 2));
    }

    function refresh() {
        measure();
        render();
    }

    const axisOf = (e) => (horizontal ? e.clientX : e.clientY);

    function hover(s, on) {
        gsap.to(s, {
            h: on ? 1 : 0,
            duration: dur(on ? duration : duration * HOVER_OUT_SCALE),
            ease,
            overwrite: 'auto',
            onUpdate: render,
        });
    }

    function snap(j) {
        j.bond = 0;
        gsap.fromTo(j, { stub: 1 }, { stub: 0, duration: dur(SNAP_DUR), ease: 'annnimate', overwrite: 'auto', onUpdate: render });
    }

    // Released before the snap, the panels spring back. Released after it,
    // they drift home and the neck grows back as a thin thread that thickens:
    // a merge has no break to watch, so it gets the slow crossing instead.
    function release(j) {
        if (returnTl) {
            returnTl.kill();
        }
        returnTl = gsap.timeline({ onUpdate: render });
        if (j.bond > 0) {
            returnTl.to(pull, { disp: 0, duration: dur(SPRING_DUR), ease });
            if (j.bond < 1) {
                returnTl.to(j, { bond: 1, duration: dur(HEAL_DUR), ease: 'annnimate' }, 0);
            }
            return;
        }
        returnTl.to(pull, { disp: 0, duration: dur(RETURN_DUR), ease });
        returnTl.call(() => { gsap.killTweensOf(j, 'stub'); j.stub = 0; }, null, dur(RETURN_DUR * HEAL_AT));
        returnTl.to(j, { bond: 1, duration: dur(HEAL_DUR), ease: 'annnimate' }, dur(RETURN_DUR * HEAL_AT));
    }

    // Grabbing a segment still springing home picks it up where it is,
    // instead of finishing the return first and teleporting it to rest.
    function resumePull() {
        const j = pull.sign > 0 ? joins[pull.k - 1] : joins[pull.k];
        const disp = Math.max(0, pull.disp);
        drag.sign = pull.sign;
        drag.j = j;
        segEls[drag.k].classList.add('lp-dragging');
        gsap.killTweensOf(j, 'bond');
        if (j.bond > 0) {
            drag.start -= (disp / PULL_GIVE) * pull.sign;
        } else {
            drag.snapDisp = disp;
        }
    }

    // Pulling forward detaches the neck behind the grabbed segment (it and
    // everything after it move); pulling back detaches the neck in front.
    function claimDirection(d) {
        const sign = d > 0 ? 1 : -1;
        const j = sign > 0 ? joins[drag.k - 1] : joins[drag.k];
        if (!j) {
            return false;
        }
        drag.sign = sign;
        drag.j = j;
        pull.k = drag.k;
        pull.sign = sign;
        segEls[drag.k].classList.add('lp-dragging');
        return true;
    }

    function onPointerDown(e) {
        if (e.button !== 0 || (e.pointerType === 'touch' && !horizontal)) {
            return;
        }
        const k = segEls.indexOf(e.currentTarget);
        drag = { k, id: e.pointerId, start: axisOf(e), sign: 0, j: null, snapAt: 0, snapDisp: 0 };
        if (returnTl && returnTl.isActive() && k === pull.k) {
            resumePull();
        } else if (returnTl) {
            returnTl.progress(1);
        }
        if (returnTl) {
            returnTl.kill();
        }
        returnTl = null;
        e.currentTarget.setPointerCapture(e.pointerId);
    }

    function onPointerMove(e) {
        if (!drag || e.pointerId !== drag.id) {
            return;
        }
        const d = axisOf(e) - drag.start;
        if (!drag.sign && (Math.abs(d) < PULL_SLOP || !claimDirection(d))) {
            return;
        }
        const travel = Math.max(0, d * drag.sign);
        if (drag.j.bond > 0) {
            pull.disp = travel * PULL_GIVE;
            render();
            if (drag.j.tension >= 1) {
                drag.snapAt = travel;
                drag.snapDisp = pull.disp;
                snap(drag.j);
            }
            return;
        }
        // Once snapped, the free half follows the pointer 1:1 from where it broke
        const free = drag.snapDisp + (travel - drag.snapAt);
        pull.disp = Math.max(0, Math.min(free, detach * (1 + FREE_TRAVEL)));
        render();
    }

    function onPointerUp(e) {
        if (!drag || e.pointerId !== drag.id) {
            return;
        }
        segEls[drag.k].classList.remove('lp-dragging');
        if (drag.j) {
            release(drag.j);
        }
        drag = null;
    }

    segs.forEach((s) => {
        s.el.addEventListener('pointerenter', (e) => { if (e.pointerType !== 'touch') { hover(s, true); } });
        s.el.addEventListener('pointerleave', (e) => { if (e.pointerType !== 'touch') { hover(s, false); } });
        s.el.addEventListener('focus', () => hover(s, true));
        s.el.addEventListener('blur', () => hover(s, false));
        s.el.addEventListener('pointerdown', onPointerDown);
        s.el.addEventListener('pointermove', onPointerMove);
        s.el.addEventListener('pointerup', onPointerUp);
        s.el.addEventListener('pointercancel', onPointerUp);
        s.el.addEventListener('lostpointercapture', onPointerUp);
    });

    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(refresh, RESIZE_DEBOUNCE_MS);
    });

    // Switching language swaps the visible copy, which changes every panel's height
    window.addEventListener('language:change', refresh);
    document.fonts?.ready.then(refresh);

    gsap.matchMedia().add('(prefers-reduced-motion: reduce)', () => {
        reducedMotion = true;
        return () => { reducedMotion = false; };
    });

    container.style.setProperty('--lp-gap', `${gap}px`);
    if (config.anmFill) {
        container.style.setProperty('--lp-fill', config.anmFill);
    }
    refresh();
}

document.querySelectorAll('[data-anm-linked-panels]').forEach(initLinkedPanels);
