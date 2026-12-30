(function () {
    function createText(tag, className, text) {
        const element = document.createElement(tag);
        element.className = className;
        element.textContent = text;
        return element;
    }

    function isStandalone(link) {
        const paragraph = link.parentElement;
        return !link.classList.contains('marklane-link-card') && paragraph && paragraph.tagName === 'P'
            && paragraph.children.length === 1 && paragraph.textContent.trim() === link.textContent.trim()
            && link.children.length === 0 && !paragraph.closest('blockquote, li, pre, code, td, th, template, noscript');
    }

    function renderCard(link, metadata) {
        if (!isStandalone(link) || typeof metadata?.title !== 'string' || !metadata.title) {
            return;
        }

        const metadataTitle = metadata.title;
        const label = link.textContent.trim();
        if (!label) {
            return;
        }

        let url;
        try {
            url = new URL(link.href);
        } catch {
            return;
        }
        if (url.protocol !== 'https:' && url.protocol !== 'http:') {
            return;
        }

        let title = label;
        if (/^https?:\/\//i.test(label)) {
            try {
                if (new URL(label).href === url.href) {
                    title = metadataTitle;
                }
            } catch {
                // Keep the original label.
            }
        }

        const body = document.createElement('span');
        body.className = 'marklane-link-card__body';
        body.append(createText('strong', 'marklane-link-card__title', title));
        const description = metadata.description;
        if (description) {
            body.append(createText('span', 'marklane-link-card__description', description));
        }
        body.append(createText('span', 'marklane-link-card__host', url.hostname));

        const children = [body];
        const imageUrl = metadata.image;
        if (imageUrl) {
            try {
                const image = new URL(imageUrl);
                if (image.protocol === 'https:' && !image.username && !image.password && !image.port) {
                    const img = document.createElement('img');
                    img.className = 'marklane-link-card__image';
                    img.alt = '';
                    img.width = 160;
                    img.height = 160;
                    img.loading = 'lazy';
                    img.decoding = 'async';
                    img.referrerPolicy = 'no-referrer';
                    img.addEventListener('error', () => img.remove(), { once: true });
                    img.src = image.href;
                    children.push(img);
                }
            } catch {
                // Invalid images do not prevent rendering the card.
            }
        }

        link.replaceChildren(...children);
        link.classList.add('marklane-link-card');
    }

    async function renderAll() {
        const missing = [];
        const postIds = new Set();
        document.querySelectorAll('a[data-marklane-card-title], a[data-marklane-card-post]').forEach(link => {
            if (!isStandalone(link)) {
                return;
            }

            const title = link.getAttribute('data-marklane-card-title');
            if (title) {
                renderCard(link, {
                    title,
                    description: link.getAttribute('data-marklane-card-description'),
                    image: link.getAttribute('data-marklane-card-image')
                });
                return;
            }

            const postId = Number(link.getAttribute('data-marklane-card-post'));
            if (Number.isSafeInteger(postId) && postId > 0) {
                postIds.add(postId);
                missing.push(link);
            }
        });

        if (!missing.length || !window.marklaneLinkCardsEndpoint) {
            return;
        }

        try {
            const endpoint = new URL(window.marklaneLinkCardsEndpoint, window.location.href);
            if (endpoint.origin !== window.location.origin) {
                return;
            }
            const response = await fetch(endpoint.href, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ post_ids: Array.from(postIds).slice(0, 20) })
            });
            if (!response.ok) {
                return;
            }

            const { cards } = await response.json();
            for (const link of missing) {
                if (link.isConnected && cards && Object.hasOwn(cards, link.getAttribute('href'))) {
                    renderCard(link, cards[link.getAttribute('href')]);
                }
            }
        } catch {
            // Leave ordinary links intact if metadata is unavailable.
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderAll);
    } else {
        renderAll();
    }
})();
