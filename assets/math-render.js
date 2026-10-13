(function () {
    var maxRenderAttempts = 20;
    var renderRetryDelay = 100;
    var renderAttempts = 0;

    function renderMathBlock(element) {
        if (!window.temml || element.getAttribute('data-marklane-math-rendered') === '1') {
            return;
        }

        var source = element.textContent || '';
        if (source.trim() === '') {
            return;
        }

        try {
            window.temml.render(source, element, {
                displayMode: true,
                throwOnError: false
            });
            element.setAttribute('data-marklane-math-rendered', '1');
        } catch (error) {
            element.setAttribute('data-marklane-math-error', '1');
        }
    }

    function renderAll() {
        var mathBlocks = document.querySelectorAll('.marklane-math, .marklane-math-display');
        if (mathBlocks.length === 0) {
            return;
        }

        if (!window.temml) {
            renderAttempts += 1;
            if (renderAttempts < maxRenderAttempts) {
                window.setTimeout(renderAll, renderRetryDelay);
            }
            return;
        }

        renderAttempts = 0;
        for (var index = 0; index < mathBlocks.length; index += 1) {
            renderMathBlock(mathBlocks[index]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderAll);
    } else {
        renderAll();
    }
})();
