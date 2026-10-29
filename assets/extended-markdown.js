(function () {
    function normalizeType(type) {
        var aliases = {
            abstract: 'note',
            attention: 'warning',
            bug: 'danger',
            caution: 'caution',
            danger: 'danger',
            error: 'danger',
            failure: 'danger',
            fail: 'danger',
            faq: 'tip',
            help: 'tip',
            hint: 'tip',
            info: 'info',
            important: 'important',
            missing: 'danger',
            note: 'note',
            question: 'tip',
            quote: 'note',
            seealso: 'info',
            success: 'tip',
            summary: 'note',
            tip: 'tip',
            todo: 'info',
            warning: 'warning'
        };
        var normalized = String(type || '').toLowerCase().replace(/[^a-z0-9_-]/g, '');
        return aliases[normalized] || normalized;
    }

    function isSupportedType(type) {
        return ['note', 'tip', 'info', 'important', 'warning', 'caution', 'danger'].indexOf(type) !== -1;
    }

    function findMarker(paragraph) {
        var walker = document.createTreeWalker(paragraph, NodeFilter.SHOW_TEXT);
        var node = walker.nextNode();
        while (node) {
            var match = node.nodeValue.match(/^\s*\[!([A-Za-z_-]+)\]([+-])?\s*(.*)$/);
            if (match) {
                return {
                    node: node,
                    type: normalizeType(match[1]),
                    title: match[3] ? match[3].trim() : '',
                    original: match[0]
                };
            }
            if (node.nodeValue.trim() !== '') {
                return null;
            }
            node = walker.nextNode();
        }
        return null;
    }

    function removeLeadingBreak(paragraph) {
        var node = paragraph.firstChild;
        while (node && node.nodeType === Node.TEXT_NODE && node.nodeValue.trim() === '') {
            node = node.nextSibling;
        }
        if (node && node.nodeName === 'BR') {
            paragraph.removeChild(node);
        }
    }

    function enhanceBlockquote(blockquote) {
        if (blockquote.classList.contains('marklane-callout')) {
            return;
        }

        var firstParagraph = null;
        for (var index = 0; index < blockquote.children.length; index += 1) {
            if (blockquote.children[index].tagName === 'P') {
                firstParagraph = blockquote.children[index];
                break;
            }
        }

        if (!firstParagraph) {
            return;
        }

        var marker = findMarker(firstParagraph);
        if (!marker || !isSupportedType(marker.type)) {
            return;
        }

        marker.node.nodeValue = marker.node.nodeValue.replace(marker.original, '');
        removeLeadingBreak(firstParagraph);

        blockquote.classList.add('marklane-callout', 'marklane-callout-' + marker.type);

        if (marker.title) {
            var title = document.createElement('div');
            title.className = 'marklane-callout__title';
            title.textContent = marker.title;
            blockquote.insertBefore(title, blockquote.firstChild);
        }

        if (!firstParagraph.textContent.trim() && !firstParagraph.children.length) {
            firstParagraph.remove();
        }
    }

    function addCalloutLabel(blockquote) {
        var existingTitle = Array.from(blockquote.children).find(function (child) {
            return child.classList.contains('marklane-callout__title');
        });

        var labels = {
            note: 'Note',
            tip: 'Tip',
            info: 'Info',
            important: 'Important',
            warning: 'Warning',
            caution: 'Caution',
            danger: 'Danger'
        };
        var types = Object.keys(labels);
        for (var index = 0; index < types.length; index += 1) {
            if (blockquote.classList.contains('marklane-callout-' + types[index])) {
                if (existingTitle) {
                    if (!existingTitle.querySelector('.marklane-callout__accessible-type') &&
                        existingTitle.textContent.trim().toLowerCase() !== labels[types[index]].toLowerCase()) {
                        var accessibleType = document.createElement('span');
                        accessibleType.className = 'marklane-callout__accessible-type';
                        accessibleType.textContent = labels[types[index]] + ': ';
                        existingTitle.insertBefore(accessibleType, existingTitle.firstChild);
                    }
                    return;
                }
                var title = document.createElement('div');
                title.className = 'marklane-callout__title';
                title.textContent = labels[types[index]];
                blockquote.insertBefore(title, blockquote.firstChild);
                return;
            }
        }
    }

    function enhanceAll() {
        var blockquotes = document.querySelectorAll('blockquote');
        for (var index = 0; index < blockquotes.length; index += 1) {
            enhanceBlockquote(blockquotes[index]);
            if (blockquotes[index].classList.contains('marklane-callout')) {
                addCalloutLabel(blockquotes[index]);
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', enhanceAll);
    } else {
        enhanceAll();
    }
})();
