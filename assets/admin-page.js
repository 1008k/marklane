(() => {
    const boot = () => {
        const form = document.getElementById('marklane-import-form');
        const config = form ? form.dataset : {};
        const i18n = {
            selectPrompt: config.selectPrompt || '',
            selectedLabel: config.selectedLabel || '',
            selectedMediaLabel: config.selectedMediaLabel || '',
            mediaTitle: config.mediaTitle || '',
            mediaButton: config.mediaButton || '',
            invalidFileAlert: config.invalidFileAlert || '',
            processing: config.processing || '',
            processingHint: config.processingHint || '',
            requestFailed: config.requestFailed || '',
            resultsHeading: config.resultsHeading || ''
        };
        const ajaxUrl = config.ajaxUrl || '';
        const ajaxAction = config.ajaxAction || 'marklane_import_markdown';
        const clearCacheAction = config.clearCacheAction || '';
        const isCustomProcessorActive = config.customProcessorActive === '1';
        const batchImportEnabled = isCustomProcessorActive;
        const input = document.getElementById('marklane_markdown_file');
        const dropzone = document.getElementById('marklane-dropzone');
        const button = document.getElementById('marklane-select-file');
        const mediaButton = document.getElementById('marklane-select-media');
        const filename = document.getElementById('marklane-dropzone-filename');
        const attachmentIds = document.getElementById('marklane_attachment_ids');
        const selectedUploadCount = document.getElementById('marklane_selected_upload_count');
        const maxFileUploads = Number(config.maxFileUploads || 0);
        const uploadLimitError = document.getElementById('marklane-upload-limit-error');
        const submitButtons = form ? Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]')) : [];
        const dryRunButton = form ? form.querySelector('[name="marklane_submit_dry_run"]') : null;
        const importButton = form ? form.querySelector('[name="marklane_submit_import"]') : null;
        const submitSpinner = document.getElementById('marklane-submit-spinner');
        const submitStatus = document.getElementById('marklane-submit-status');
        const resultsContainer = document.getElementById('marklane-results-container');
        const executionMode = document.getElementById('marklane_execution_mode');
        const nonce = form ? form.querySelector('[name="marklane_nonce"]') : null;
        let mediaFrame = null;
        let requestRevision = 0;

        if (!input || !dropzone || !button || !mediaButton || !filename || !attachmentIds || !selectedUploadCount || !uploadLimitError || !form || submitButtons.length === 0 || !dryRunButton || !importButton || !submitSpinner || !submitStatus || !resultsContainer || !executionMode || !nonce || !ajaxUrl || !clearCacheAction) {
            return;
        }

        const formatLabel = (label, value) => `${label} ${value}`;
        const escapeHtml = (value) => String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
        const setSubmitting = (isSubmitting, message = '') => {
            submitButtons.forEach((submitButton) => {
                submitButton.disabled = isSubmitting;
            });
            submitSpinner.classList.toggle('is-active', isSubmitting);
            submitStatus.textContent = message;
        };
        const focusResults = () => {
            const heading = resultsContainer.querySelector('#marklane-results-heading');
            if (!heading) {
                return;
            }
            heading.setAttribute('tabindex', '-1');
            heading.focus({ preventScroll: true });
        };
        const invalidateResults = () => {
            requestRevision += 1;
            if (resultsContainer.innerHTML.trim() !== '') {
                resultsContainer.innerHTML = '';
            }
        };
        const renderRequestError = (message) => {
            resultsContainer.innerHTML = `
                <hr style="margin:24px 0;">
                <section aria-labelledby="marklane-results-heading">
                    <h2 id="marklane-results-heading">${escapeHtml(i18n.resultsHeading)}</h2>
                    <div class="notice notice-error inline"><p>${escapeHtml(message)}</p></div>
                </section>
            `;
            focusResults();
        };
        const clearCachedUploads = async () => {
            const body = new URLSearchParams();
            body.set('action', clearCacheAction);
            body.set('marklane_nonce', nonce.value);

            const response = await window.fetch(ajaxUrl, {
                method: 'POST',
                body,
                credentials: 'same-origin',
            });
            const payload = await response.json();

            if (!response.ok || !payload || !payload.success) {
                throw new Error((payload && payload.data && payload.data.message) || i18n.requestFailed);
            }
        };
        const enhanceCheckboxLabels = () => {
            [
                ['marklane_allow_update', 'marklane_allow_update'],
                ['marklane_recover_invalid_frontmatter', 'marklane_recover_invalid_frontmatter'],
                ['marklane_enable_mermaid', 'marklane_enable_mermaid'],
                ['marklane_enable_extended_markdown', 'marklane_enable_extended_markdown'],
                ['marklane_enable_math', 'marklane_enable_math']
            ].forEach(([name, id]) => {
                const checkbox = form.querySelector(`[name="${name}"]`);
                const row = checkbox ? checkbox.closest('tr') : null;
                const text = row ? row.querySelector('th .marklane-label-with-help > span:first-child') : null;
                if (!checkbox || !text) {
                    return;
                }
                checkbox.id = id;
                const label = document.createElement('label');
                label.htmlFor = id;
                label.textContent = text.textContent;
                text.replaceWith(label);
            });
        };
        const validateUploadCount = () => {
            const count = input.files ? input.files.length : 0;
            const exceedsLimit = maxFileUploads > 0 && count > maxFileUploads;
            uploadLimitError.hidden = !exceedsLimit;
            uploadLimitError.querySelector('p').textContent = exceedsLimit
                ? config.uploadLimitError.replace('%1$d', String(count)).replace('%2$d', String(maxFileUploads))
                : '';
            return !exceedsLimit;
        };
        const updateFilename = () => {
            validateUploadCount();
            const files = input.files ? Array.from(input.files) : [];
            if (files.length === 0) {
                filename.textContent = filename.dataset.defaultMessage || i18n.selectPrompt;
                return;
            }

            const displayFiles = batchImportEnabled ? files : [files[0]];
            const names = displayFiles.map((file) => file.name).join(', ');
            filename.textContent = formatLabel(i18n.selectedLabel, names);
        };

        const updateAttachmentSelection = (attachments) => {
            invalidateResults();
            const ids = attachments.map((attachment) => String(attachment.id || '')).filter(Boolean);
            const names = attachments.map((attachment) => attachment.name || '').filter(Boolean);
            attachmentIds.value = ids.join(',');
            selectedUploadCount.value = String(attachments.length);
            filename.dataset.defaultMessage = names.length > 0
                ? formatLabel(i18n.selectedMediaLabel, names.join(', '))
                : i18n.selectPrompt;
            updateFilename();
        };

        enhanceCheckboxLabels();

        button.addEventListener('click', (event) => {
            event.stopPropagation();
            input.click();
        });

        dropzone.addEventListener('click', (event) => {
            if (event.target instanceof Element && event.target.closest('button, input')) {
                return;
            }
            input.click();
        });

        mediaButton.addEventListener('click', (event) => {
            event.stopPropagation();
            if (!window.wp || !window.wp.media) {
                return;
            }

            if (!mediaFrame) {
                mediaFrame = window.wp.media({
                    title: i18n.mediaTitle,
                    button: {
                        text: i18n.mediaButton,
                    },
                    multiple: isCustomProcessorActive ? 'add' : false,
                    library: {
                        type: ['text/plain', 'text/markdown', 'text/x-markdown', 'image'],
                    },
                });

                mediaFrame.on('select', () => {
                    const selection = mediaFrame.state().get('selection').toJSON();
                    const attachments = selection
                        .map((attachment) => ({
                            id: attachment.id,
                            name: attachment.filename || attachment.title || '',
                        }))
                        .filter((attachment) => attachment.name && /\.(md|jpe?g|png|gif|webp|avif)$/i.test(attachment.name));

                    if (attachments.length === 0) {
                        window.alert(i18n.invalidFileAlert);
                        return;
                    }

                    if (!batchImportEnabled && attachments.length > 1) {
                        attachments.splice(1);
                    }

                    input.value = '';
                    updateAttachmentSelection(attachments);
                });
            }

            mediaFrame.open();
        });

        input.addEventListener('change', () => {
            if (input.files && input.files.length > 0) {
                updateAttachmentSelection([]);
                selectedUploadCount.value = String(input.files.length);
            } else {
                selectedUploadCount.value = '0';
            }

            updateFilename();
        });

        ['dragenter', 'dragover'].forEach((eventName) => {
            dropzone.addEventListener(eventName, (event) => {
                event.preventDefault();
                dropzone.style.borderColor = '#2271b1';
                dropzone.style.background = '#f0f6fc';
            });
        });

        ['dragleave', 'dragend', 'drop'].forEach((eventName) => {
            dropzone.addEventListener(eventName, (event) => {
                event.preventDefault();
                dropzone.style.borderColor = '#8c8f94';
                dropzone.style.background = '#fff';
            });
        });

        dropzone.addEventListener('drop', (event) => {
            const files = event.dataTransfer && event.dataTransfer.files;
            if (!files || files.length === 0) {
                return;
            }

            updateAttachmentSelection([]);
            input.files = files;
            selectedUploadCount.value = String(files.length);
            updateFilename();
        });

        updateFilename();

        resultsContainer.addEventListener('click', async (event) => {
            if (!(event.target instanceof Element)) {
                return;
            }

            const confirmImport = event.target.closest('[data-marklane-confirm-import]');
            if (confirmImport) {
                importButton.click();
                return;
            }

            const newImport = event.target.closest('[data-marklane-new-import]');
            if (!newImport) {
                return;
            }

            if (newImport instanceof HTMLButtonElement) {
                newImport.disabled = true;
            }

            try {
                await clearCachedUploads();
            } catch (error) {
                if (newImport instanceof HTMLButtonElement) {
                    newImport.disabled = false;
                }
                const message = error instanceof Error ? error.message : i18n.requestFailed;
                window.alert(message);
                return;
            }

            input.value = '';
            attachmentIds.value = '';
            selectedUploadCount.value = '0';
            executionMode.value = 'import';
            filename.dataset.defaultMessage = i18n.selectPrompt;
            if (mediaFrame) {
                mediaFrame.state().get('selection').reset();
            }
            updateFilename();
            resultsContainer.innerHTML = '';
            button.scrollIntoView({ behavior: 'smooth', block: 'center' });
            button.focus({ preventScroll: true });
        });

        form.addEventListener('change', (event) => {
            if (!(event.target instanceof HTMLInputElement || event.target instanceof HTMLSelectElement || event.target instanceof HTMLTextAreaElement)) {
                return;
            }

            invalidateResults();
        });

        form.addEventListener('submit', async (event) => {
            const submitter = event.submitter;
            if (submitter && submitter.getAttribute('name') === 'marklane_save_settings') {
                return;
            }

            event.preventDefault();
            if (!validateUploadCount()) {
                button.focus();
                return;
            }

            const requestedMode = submitter && submitter.getAttribute('name') === 'marklane_submit_dry_run'
                ? 'dry_run'
                : 'import';
            executionMode.value = requestedMode;

            const requestRevisionAtSubmit = ++requestRevision;
            const formData = new FormData(form);
            formData.append('action', ajaxAction);

            setSubmitting(true, i18n.processing);
            resultsContainer.innerHTML = `
                <hr style="margin:24px 0;">
                <section aria-labelledby="marklane-results-heading">
                    <h2 id="marklane-results-heading">${escapeHtml(i18n.resultsHeading)}</h2>
                    <div class="notice notice-info inline"><p>${escapeHtml(i18n.processing)}</p><p>${escapeHtml(i18n.processingHint)}</p></div>
                </section>
            `;

            try {
                const response = await window.fetch(ajaxUrl, {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                });
                const responseText = await response.text();
                let payload = null;

                try {
                    payload = JSON.parse(responseText);
                } catch (parseError) {
                    const strippedResponse = responseText
                        .replace(/<[^>]+>/g, ' ')
                        .replace(/\s+/g, ' ')
                        .trim();
                    const fallbackMessage = strippedResponse || i18n.requestFailed;
                    throw new Error(fallbackMessage);
                }

                if (!response.ok || !payload || !payload.success || !payload.data || !payload.data.html) {
                    throw new Error((payload && payload.data && payload.data.message) || i18n.requestFailed);
                }

                if (requestedMode === 'dry_run' && requestRevisionAtSubmit !== requestRevision) {
                    return;
                }

                resultsContainer.innerHTML = payload.data.html;
                focusResults();
            } catch (error) {
                if (requestedMode === 'dry_run' && requestRevisionAtSubmit !== requestRevision) {
                    return;
                }

                const message = error instanceof Error ? error.message : i18n.requestFailed;
                renderRequestError(message);
            } finally {
                setSubmitting(false, '');
            }
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
        return;
    }

    boot();
})();
