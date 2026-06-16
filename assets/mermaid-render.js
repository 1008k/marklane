(function () {
  function resolveMermaidApi() {
    if (window.mermaid) {
      return window.mermaid;
    }

    if (
      window.__esbuild_esm_mermaid_nm &&
      window.__esbuild_esm_mermaid_nm.mermaid
    ) {
      return window.__esbuild_esm_mermaid_nm.mermaid;
    }

    return null;
  }

  function boot() {
    var config = window.marklaneMermaidConfig || {};
    var selector = config.selector || 'pre code.language-mermaid';
    var blocks = document.querySelectorAll(selector);
    var replacements = [];
    var mermaidApi = resolveMermaidApi();

    if (!blocks.length || !mermaidApi) {
      return;
    }

    blocks.forEach(function (codeBlock, index) {
      var pre = codeBlock.parentElement;
      if (!pre || pre.tagName !== 'PRE') {
        return;
      }

      var container = document.createElement('div');
      container.className = 'marklane-rendered-block marklane-mermaid mermaid';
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
      mermaidApi.initialize(config.mermaidConfig || { startOnLoad: false });
      var runResult = mermaidApi.run({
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
