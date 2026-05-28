(function () {
  function boot() {
    var config = window.marklaneMermaidConfig || {};
    var selector = config.selector || 'pre code.language-mermaid';
    var blocks = document.querySelectorAll(selector);
    var replacements = [];

    if (!blocks.length || !window.mermaid) {
      return;
    }

    blocks.forEach(function (codeBlock, index) {
      var pre = codeBlock.parentElement;
      if (!pre || pre.tagName !== 'PRE') {
        return;
      }

      var container = document.createElement('div');
      container.className = 'mermaid';
      container.textContent = codeBlock.textContent || '';
      container.setAttribute('data-marklane-mermaid', '1');
      container.id = 'marklane-mermaid-' + index;

      replacements.push({
        container: container,
        originalPre: pre.cloneNode(true)
      });
      pre.replaceWith(container);
    });

    function restoreOriginalBlocks() {
      replacements.forEach(function (entry) {
        if (entry.container && entry.container.isConnected) {
          entry.container.replaceWith(entry.originalPre);
        }
      });
    }

    try {
      window.mermaid.initialize(config.mermaidConfig || { startOnLoad: false });
      var runResult = window.mermaid.run({
        nodes: document.querySelectorAll('[data-marklane-mermaid="1"]')
      });

      if (runResult && typeof runResult.then === 'function') {
        runResult.catch(function (error) {
          restoreOriginalBlocks();

          if (window.console && typeof window.console.error === 'function') {
            window.console.error('Marklane Mermaid rendering failed.', error);
          }
        });
      }
    } catch (error) {
      restoreOriginalBlocks();

      if (window.console && typeof window.console.error === 'function') {
        window.console.error('Marklane Mermaid rendering failed.', error);
      }
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
    return;
  }

  boot();
})();
