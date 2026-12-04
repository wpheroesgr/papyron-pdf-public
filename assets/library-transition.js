(() => {
    'use strict';

    const cardSelector = '.papyron-library .papyron-category-card';
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let active = null;

    const cleanup = () => {
        if (active) {
            window.clearTimeout(active.fallback);
            window.clearTimeout(active.handoff);
            window.clearTimeout(active.navigationStart);
            active.animations.forEach((animation) => animation.cancel());
            active.overlay.remove();
            active = null;
        }
        document.querySelectorAll('.papyron-book-open-transition').forEach((overlay) => overlay.remove());
        document.documentElement.classList.remove('papyron-library-opening');
        document.documentElement.style.removeProperty('--papyron-scrollbar-width');
    };

    const makeHandoffImage = () => {
        const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 200"><defs><linearGradient id="l" x1="0" x2="1"><stop stop-color="#f4f0e2"/><stop offset=".92" stop-color="#fffdf5"/><stop offset="1" stop-color="#ddd7c8"/></linearGradient><linearGradient id="r" x1="0" x2="1"><stop stop-color="#d8d4c9"/><stop offset=".08" stop-color="#fff"/><stop offset="1" stop-color="#f5f5f2"/></linearGradient><pattern id="lines" width="10" height="8" patternUnits="userSpaceOnUse"><path d="M0 8h10" stroke="#aab1ba" stroke-opacity=".18" stroke-width=".45"/></pattern><filter id="s" x="-15%" y="-20%" width="130%" height="150%"><feDropShadow dx="0" dy="7" stdDeviation="6" flood-color="#071020" flood-opacity=".42"/></filter></defs><g filter="url(#s)"><path d="M4 5Q3 2 8 2h142v196H8q-5 0-4-5z" fill="url(#l)"/><path d="M150 2h142q5 0 4 5v186q0 5-4 5H150z" fill="url(#r)"/><path d="M14 13h126v174H14zM160 13h126v174H160z" fill="url(#lines)"/><path d="M150 3v194" stroke="#7d7a70" stroke-opacity=".28" stroke-width="4"/></g></svg>`;
        return `url("data:image/svg+xml,${encodeURIComponent(svg)}")`;
    };

    const freezeFinalFrame = () => {
        if (!active) return;
        active.animations.forEach((animation) => {
            try {
                animation.commitStyles();
            } catch (error) {
                // Older engines retain the forwards fill until pagehide.
            }
            animation.cancel();
        });
        active.animations = [];
        active.overlay.style.backgroundImage = makeHandoffImage();
        active.overlay.style.backgroundPosition = 'center';
        active.overlay.style.backgroundRepeat = 'no-repeat';
        // Match the visible bounds of the live 3D pages, including their small
        // perspective inset, so flattening does not create a last-frame snap.
        active.overlay.style.backgroundSize = `${active.pageWidth * 2.08}px ${active.pageHeight * 1.05}px`;
    };

    const navigate = (href) => {
        if (!active) {
            window.location.assign(href);
            return;
        }
        if (active.navigating) return;
        active.navigating = true;
        window.clearTimeout(active.fallback);
        freezeFinalFrame();
        // Give the flattened final frame two paints before navigation. Chrome
        // may release child compositor layers while a document request waits.
        active.navigationStart = window.setTimeout(() => {
            if (!active) return;
            try {
                window.location.assign(href);
                // Keep the completed book visible until the browser commits the
                // new document. pagehide normally performs cleanup; this only
                // prevents a stuck overlay if navigation is cancelled first.
                active.handoff = window.setTimeout(cleanup, 2000);
            } catch (error) {
                cleanup();
                window.location.assign(href);
            }
        }, 32);
    };

    const isPlainPrimaryActivation = (event, card) => {
        if (event.defaultPrevented || event.button !== 0) return false;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return false;
        if (card.hasAttribute('download')) return false;
        const target = (card.getAttribute('target') || '').toLowerCase();
        return !target || target === '_self';
    };

    const makeOverlay = (cover) => {
        const overlay = document.createElement('div');
        overlay.className = 'papyron-book-open-transition';
        overlay.setAttribute('aria-hidden', 'true');

        const stage = document.createElement('div');
        stage.className = 'papyron-book-open-stage';
        const leftPage = document.createElement('span');
        leftPage.className = 'papyron-book-open-page papyron-book-open-page-left';
        const rightPage = document.createElement('span');
        rightPage.className = 'papyron-book-open-page papyron-book-open-page-right';
        const coverLeaf = document.createElement('span');
        coverLeaf.className = 'papyron-book-open-cover';
        const coverFront = cover.cloneNode(true);
        coverFront.className = 'papyron-book-open-cover-face papyron-book-open-cover-front';
        coverFront.querySelectorAll('[id]').forEach((element) => element.removeAttribute('id'));
        const coverInner = document.createElement('span');
        coverInner.className = 'papyron-book-open-cover-face papyron-book-open-cover-inner';
        coverLeaf.append(coverFront, coverInner);
        stage.append(leftPage, rightPage, coverLeaf);
        overlay.append(stage);
        document.body.append(overlay);
        return { overlay, stage, leftPage, coverLeaf };
    };

    const openBook = (card) => {
        const cover = card.querySelector('.papyron-category-cover');
        const href = card.href;
        if (!cover || !href || !cover.isConnected) return false;
        const rect = cover.getBoundingClientRect();
        if (rect.width < 2 || rect.height < 2) return false;

        const parts = makeOverlay(cover);
        const pageHeight = Math.min(window.innerHeight * 0.82, window.innerWidth * 0.55);
        const pageWidth = Math.min(pageHeight * 0.75, window.innerWidth * 0.43);
        const targetX = window.innerWidth / 2;
        const targetY = (window.innerHeight - pageHeight) / 2;
        const duration = 620;
        const stageEasing = 'cubic-bezier(.25,.2,.25,1)';
        const scaleX = rect.width / pageWidth;
        const scaleY = rect.height / pageHeight;
        const translateX = rect.left - targetX;
        const translateY = rect.top - targetY;
        parts.stage.style.left = `${targetX}px`;
        parts.stage.style.top = `${targetY}px`;
        parts.stage.style.width = `${pageWidth}px`;
        parts.stage.style.height = `${pageHeight}px`;
        const stageFrames = [
            { transform: `translate3d(${translateX}px,${translateY}px,0) scale(${scaleX},${scaleY})`, offset: 0 },
            { transform: `translate3d(${translateX * 0.72}px,${translateY * 0.72}px,18px) scale(${scaleX + (1 - scaleX) * 0.22},${scaleY + (1 - scaleY) * 0.22})`, offset: 0.18 },
            { transform: 'translate3d(0,0,0) scale(1)', offset: 0.96 },
            { transform: 'translate3d(0,0,0) scale(1)', offset: 1 },
        ];
        const animations = [
            parts.overlay.animate([
                { backgroundColor: 'rgb(23 35 61 / 0)', offset: 0 },
                { backgroundColor: 'rgb(23 35 61 / .24)', offset: 0.16 },
                { backgroundColor: 'rgb(23 35 61 / .9)', offset: 0.72 },
                { backgroundColor: 'rgb(23 35 61 / .95)', offset: 0.96 },
                { backgroundColor: 'rgb(23 35 61 / .95)', offset: 1 },
            ], { duration, easing: 'linear', fill: 'forwards' }),
            parts.stage.animate(stageFrames, { duration, easing: stageEasing, fill: 'forwards' }),
            parts.leftPage.animate([
                { transform: 'translateX(0) rotateY(88deg)', opacity: 0, offset: 0 },
                { transform: 'translateX(0) rotateY(88deg)', opacity: 0, offset: 0.24 },
                { transform: 'translateX(-100%) rotateY(45deg)', opacity: 1, offset: 0.55 },
                { transform: 'translateX(-100%) rotateY(5deg)', opacity: 1, offset: 0.82 },
                { transform: 'translateX(-100%) rotateY(0)', opacity: 1, offset: 0.96 },
                { transform: 'translateX(-100%) rotateY(0)', opacity: 1, offset: 1 },
            ], { duration, easing: 'linear', fill: 'forwards' }),
            parts.coverLeaf.animate([
                { transform: 'translateZ(2px) rotateY(0)', offset: 0 },
                { transform: 'translateZ(10px) rotateY(-6deg)', offset: 0.18 },
                { transform: 'translateZ(16px) rotateY(-48deg)', offset: 0.42 },
                { transform: 'translateZ(12px) rotateY(-122deg)', offset: 0.68 },
                { transform: 'translateZ(4px) rotateY(-168deg)', offset: 0.9 },
                { transform: 'translateZ(2px) rotateY(-174deg)', offset: 0.96 },
                { transform: 'translateZ(2px) rotateY(-174deg)', offset: 1 },
            ], { duration, easing: 'linear', fill: 'forwards' }),
        ];

        const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
        document.documentElement.style.setProperty('--papyron-scrollbar-width', `${scrollbarWidth}px`);
        document.documentElement.classList.add('papyron-library-opening');
        active = {
            animations,
            overlay: parts.overlay,
            pageWidth,
            pageHeight,
            fallback: window.setTimeout(() => navigate(href), duration + 300),
            handoff: 0,
            navigationStart: 0,
            navigating: false,
        };
        Promise.all(animations.map((animation) => animation.finished)).then(() => {
            if (active) navigate(href);
        }).catch(() => {
            if (active) navigate(href);
        });
        return true;
    };

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const card = event.target.closest(cardSelector);
        if (!card || !isPlainPrimaryActivation(event, card) || reducedMotion.matches) return;
        if (active) {
            event.preventDefault();
            return;
        }
        try {
            if (openBook(card)) event.preventDefault();
        } catch (error) {
            cleanup();
        }
    });

    window.addEventListener('pagehide', cleanup);
    window.addEventListener('pageshow', cleanup);
})();
