(function () {
  const maxBootAttempts = 20;
  const bootRetryDelay = 100;
  const defaultConfig = {
    selector: '.language-mermaid',
    mermaidConfig: {
      startOnLoad: false,
      securityLevel: 'strict'
    }
  };
  let bootAttempts = 0;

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
    const config = defaultConfig;
    const selector = config.selector || '.language-mermaid';
    const blocks = document.querySelectorAll(selector);
    const replacements = [];
    const processedBlocks = new Set();
    const mermaidApi = resolveMermaidApi();

    if (!blocks.length) {
      return;
    }

    if (!mermaidApi) {
      bootAttempts += 1;
      if (bootAttempts < maxBootAttempts) {
        window.setTimeout(boot, bootRetryDelay);
      }
      return;
    }

    bootAttempts = 0;

    blocks.forEach(function (block, index) {
      const pre = block.tagName === 'PRE' ? block : block.parentElement;
      if (!pre || pre.tagName !== 'PRE') {
        return;
      }
      if (!pre.isConnected) {
        return;
      }
      if (processedBlocks.has(pre)) {
        return;
      }
      processedBlocks.add(pre);

      const codeBlock = block.tagName === 'CODE' ? block : pre.querySelector('code');
      const container = document.createElement('div');
      container.className = 'marklane-rendered-block marklane-mermaid mermaid';
      container.textContent = codeBlock ? codeBlock.textContent || '' : pre.textContent || '';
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
      const runResult = mermaidApi.run({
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
