(function () {
  const script = document.currentScript;
  const defaultConfig = {
    selector: '.language-mermaid',
    mermaidConfig: {
      startOnLoad: false,
      securityLevel: 'strict'
    }
  };

  function reportError(message, error) {
    if (window.console && typeof window.console.error === 'function') {
      window.console.error(message, error);
    }
  }

  function resolveRuntimeUrl() {
    if (!script || !script.src) {
      return '';
    }

    const bridgeUrl = new URL(script.src, window.location.href);
    const runtimeUrl = new URL('./vendor/mermaid/mermaid.esm.min.mjs', bridgeUrl);
    runtimeUrl.search = bridgeUrl.search;

    return runtimeUrl.href;
  }

  async function boot() {
    const config = defaultConfig;
    const selector = config.selector || '.language-mermaid';
    const blocks = document.querySelectorAll(selector);

    if (!blocks.length) {
      return;
    }

    const runtimeUrl = resolveRuntimeUrl();
    if (!runtimeUrl) {
      return;
    }

    let mermaidApi;
    try {
      const module = await import(runtimeUrl);
      mermaidApi = module.default || module;
    } catch (error) {
      reportError('Marklane Mermaid loading failed.', error);
      return;
    }

    const replacements = [];
    const processedBlocks = new Set();

    blocks.forEach(function (block, index) {
      const pre = block.tagName === 'PRE' ? block : block.parentElement;
      if (!pre || pre.tagName !== 'PRE' || !pre.isConnected || processedBlocks.has(pre)) {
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
      await mermaidApi.run({
        nodes: document.querySelectorAll('[data-marklane-mermaid="1"]')
      });
    } catch (error) {
      restoreOriginalBlocks();
      reportError('Marklane Mermaid rendering failed.', error);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
    return;
  }

  boot();
})();
