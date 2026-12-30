(function () {
    function createText(tag, className, text) {
        const element = document.createElement(tag);
        element.className = className;
        element.textContent = text;
        return element;
    }

    function renderCard(link) {
        const paragraph = link.parentElement;
        if (link.classList.contains('marklane-link-card') || !paragraph || paragraph.tagName !== 'P'
            || paragraph.children.length !== 1 || paragraph.textContent.trim() !== link.textContent.trim()
            || link.children.length !== 0 || paragraph.closest('blockquote, li, pre, code, td, th, template, noscript')) {
            return;
        }

        const metadataTitle = link.getAttribute('data-marklane-card-title');
        const label = link.textContent.trim();
        if (!metadataTitle || !label) {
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
        const description = link.getAttribute('data-marklane-card-description');
        if (description) {
            body.append(createText('span', 'marklane-link-card__description', description));
        }
        body.append(createText('span', 'marklane-link-card__host', url.hostname));

        const children = [body];
        const imageUrl = link.getAttribute('data-marklane-card-image');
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

    function renderAll() {
        document.querySelectorAll('a[data-marklane-card-title]').forEach(renderCard);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderAll);
    } else {
        renderAll();
    }
})();
