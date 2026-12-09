/*
 * Work timeline (adapted from Annnimate's "Alternating Timeline"): a centre line draws down the page with the scroll.
 * Only the line scrubs. Each project's text and photo play on their own clock once the line's head reaches its dot,
 * so a reveal lands with the same feel whether you scroll slowly or flick past, and plays back faster above it.
 * Everything reads from the line's progress, so the dots, the text and the photos never disagree.
 */
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { CustomEase } from 'gsap/CustomEase';

gsap.registerPlugin(ScrollTrigger, CustomEase);

if (!CustomEase.get('annnimate')) {
    CustomEase.create('annnimate', 'M0,0 C0.3,0.9 0.1,1 1,1');
}
if (!CustomEase.get('annnimateInOut')) {
    CustomEase.create('annnimateInOut', 'M0,0 C0.7,0 0.16,1 1,1');
}

// How far down the viewport (in %) the line's head draws
const DRAW_AT = 65;
const DURATION = 0.9;
const STAGGER = 0.08;
const SCRUB = 0.5;
// Text rises this share of its own height through its mask
const TEXT_FROM = 110;
// The photo's frame opens from the bottom while the image rises and settles
const CLIP_FROM = 100;
const IMG_RISE = 18;
const IMG_ZOOM = 1.12;
const IMG_STRETCH = 1.25;
// Scrolling back plays every reveal this many times faster, so going back never feels like waiting
const REVERSE_SPEED = 1.7;
// A photo waits until its frame's bottom is this far inside the viewport (phones stack it under the text)
const PHOTO_PAD = 24;
// Dot states: upcoming dim, reached solid, active grows into a ring
const DOT_UPCOMING = 0.28;
const RING_REST = 7 / 22;
const CORE_ACTIVE = 0.58;
const DOT_IN = 0.55;
const DOT_OUT = 0.32;

function initWorkTimeline(container) {
    const line = container.querySelector('[data-wt-line]');
    const fill = container.querySelector('[data-wt-fill]');
    const entries = Array.from(container.querySelectorAll('[data-wt-entry]')).map((el) => ({
        el,
        dot: el.querySelector('[data-wt-dot]'),
        ring: el.querySelector('[data-wt-ring]'),
        core: el.querySelector('[data-wt-core]'),
        reveals: Array.from(el.querySelectorAll('[data-wt-reveal]')),
        photo: el.querySelector('[data-wt-photo]'),
        img: el.querySelector('[data-wt-img]'),
        at: 0,
        textTl: null,
        photoTl: null,
        reached: false,
        shown: false,
        dotState: '',
    }));

    if (!line || !fill || !entries.length) {
        return;
    }

    let lineTl = null;
    let active = -2;
    let reduced = false;
    let settling = false;

    // Each dot's place on the line as a share of its length: the scrub progress at which the head reaches it
    function measure() {
        const lineBox = line.getBoundingClientRect();
        const height = Math.max(1, lineBox.height);
        entries.forEach((entry) => {
            const dotBox = entry.dot.getBoundingClientRect();
            entry.at = gsap.utils.clamp(0, 1, (dotBox.top + dotBox.height / 2 - lineBox.top) / height);
        });
    }

    function photoInView(entry) {
        return entry.photo.getBoundingClientRect().bottom <= window.innerHeight - PHOTO_PAD;
    }

    function buildEntryTimelines(entry) {
        const defaults = { ease: 'annnimate', force3D: true };

        entry.textTl = gsap.timeline({ paused: true, defaults })
            .fromTo(entry.reveals, { yPercent: TEXT_FROM }, { yPercent: 0, duration: DURATION, stagger: STAGGER }, 0);

        entry.photoTl = gsap.timeline({ paused: true, defaults })
            .fromTo(entry.photo, { '--wt-clip': `${CLIP_FROM}%` }, { '--wt-clip': '0%', duration: DURATION }, 0)
            .fromTo(entry.img, { yPercent: IMG_RISE, scale: IMG_ZOOM }, { yPercent: 0, scale: 1, duration: DURATION * IMG_STRETCH }, 0);
    }

    function playTimeline(timeline, on) {
        if (reduced) {
            timeline.pause().progress(1);
        } else if (settling) {
            timeline.pause().progress(on ? 1 : 0);
        } else if (on) {
            timeline.timeScale(1).play();
        } else {
            timeline.timeScale(REVERSE_SPEED).reverse();
        }
    }

    function setDot(entry, state) {
        if (entry.dotState === state) {
            return;
        }

        entry.dotState = state;
        const isActive = state === 'active';
        const core = { scale: isActive ? CORE_ACTIVE : 1, opacity: state === 'upcoming' ? DOT_UPCOMING : 1 };
        const ring = { scale: isActive ? 1 : RING_REST };

        if (settling || reduced) {
            gsap.set(entry.core, core);
            gsap.set(entry.ring, ring);
            return;
        }

        const timing = {
            duration: isActive ? DOT_IN : DOT_OUT,
            ease: isActive ? 'annnimate' : 'annnimateInOut',
            overwrite: true,
            force3D: true,
        };
        gsap.to(entry.ring, { ...ring, ...timing });
        gsap.to(entry.core, { ...core, ...timing });
    }

    function sync(progress) {
        let index = -1;
        entries.forEach((entry, i) => {
            if (progress > 0 && progress >= entry.at) {
                index = i;
            }
        });

        entries.forEach((entry, i) => {
            const reached = i <= index;
            if (reached !== entry.reached) {
                entry.reached = reached;
                playTimeline(entry.textTl, reached);
            }

            const shown = reached && (progress >= 1 || photoInView(entry));
            if (shown !== entry.shown) {
                entry.shown = shown;
                playTimeline(entry.photoTl, shown);
            }

            setDot(entry, i === index ? 'active' : (reached ? 'reached' : 'upcoming'));
        });

        if (index !== active) {
            active = index;
            entries.forEach((entry, i) => {
                if (i === index) {
                    entry.el.setAttribute('aria-current', 'step');
                } else {
                    entry.el.removeAttribute('aria-current');
                }
            });
        }
    }

    function build() {
        settling = true;
        entries.forEach((entry) => {
            buildEntryTimelines(entry);
            if (reduced) {
                playTimeline(entry.textTl, true);
                playTimeline(entry.photoTl, true);
            }
            entry.reached = false;
            entry.shown = false;
            entry.dotState = '';
            setDot(entry, 'upcoming');
        });

        measure();
        lineTl = gsap.timeline({
            scrollTrigger: {
                trigger: line,
                start: `top ${DRAW_AT}%`,
                end: `clamp(bottom ${DRAW_AT}%)`,
                scrub: SCRUB,
                onRefresh: (self) => {
                    measure();
                    sync(self.progress);
                },
                onUpdate: (self) => sync(self.progress),
            },
        }).fromTo(fill, { scaleY: 0 }, { scaleY: 1, duration: 1, ease: 'none', force3D: true });

        if (reduced) {
            gsap.set(fill, { scaleY: 1 });
        }

        sync(lineTl.scrollTrigger.progress);
        requestAnimationFrame(() => requestAnimationFrame(() => {
            settling = false;
        }));
    }

    function teardown() {
        lineTl?.scrollTrigger?.kill();
        lineTl?.kill();
        lineTl = null;
        active = -2;
        entries.forEach((entry) => {
            entry.textTl?.kill();
            entry.photoTl?.kill();
            gsap.killTweensOf([entry.ring, entry.core]);
            gsap.set(entry.reveals, { clearProps: 'transform' });
            gsap.set([entry.img, entry.ring, entry.core], { clearProps: 'transform,opacity' });
            entry.photo.style.removeProperty('--wt-clip');
            entry.el.removeAttribute('aria-current');
        });
        gsap.set(fill, { clearProps: 'transform' });
    }

    // Reduced motion draws the whole line and shows every project; only the ring moves, without travel
    gsap.matchMedia().add({
        isMotion: '(prefers-reduced-motion: no-preference)',
        isReduced: '(prefers-reduced-motion: reduce)',
    }, (context) => {
        reduced = context.conditions.isReduced;
        build();
        return teardown;
    });

    // Switching language reflows the copy, so the dots move along the line
    window.addEventListener('language:change', () => ScrollTrigger.refresh());
}

document.querySelectorAll('[data-work-timeline]').forEach(initWorkTimeline);
