(() => {
    'use strict';

    const form = document.getElementById('jwpmigrator-api-form');
    if (!form) return;

    const loadAuthorsButton = document.getElementById('jwpmigrator-load-authors');
    const previewButton = document.getElementById('jwpmigrator-preview-button');
    const startButton = document.getElementById('jwpmigrator-start');
    const startLabel = startButton.querySelector('.button-label');
    const stopButton = document.getElementById('jwpmigrator-stop');
    const skipButton = document.getElementById('jwpmigrator-skip');
    const authorSelect = document.getElementById('jwpmigrator-wp-author');
    const progress = document.getElementById('jwpmigrator-progress');
    const progressElement = progress.querySelector('.progress');
    const progressBar = progress.querySelector('.progress-bar');
    const status = document.getElementById('jwpmigrator-status');
    const log = document.getElementById('jwpmigrator-log');
    const skippedReport = document.getElementById('jwpmigrator-skipped-report');
    const skippedItems = document.getElementById('jwpmigrator-skipped-items');
    const preview = document.getElementById('jwpmigrator-preview');
    const previewRows = document.getElementById('jwpmigrator-preview-rows');
    const previewSearch = document.getElementById('jwpmigrator-preview-search');
    const previewStatus = document.getElementById('jwpmigrator-preview-status');
    const previewWarnings = document.getElementById('jwpmigrator-preview-warnings');
    const texts = form.dataset;
    let job = '';
    let running = false;
    let previewLoaded = false;

    const requestData = () => {
        const data = new FormData();
        ['wp_url', 'wp_username', 'wp_password'].forEach((name) => data.append(name, form.elements[name].value));
        data.append(
            'wp_allow_certificate_name_mismatch',
            form.elements.wp_allow_certificate_name_mismatch.checked ? '1' : '0'
        );
        data.append('wp_author', authorSelect.value);
        const token = form.querySelector('input[type="hidden"]');
        data.append(token.name, token.value);
        if (job) data.append('job', job);
        return data;
    };

    const call = async (url) => {
        const response = await fetch(url, {
            method: 'POST',
            body: requestData(),
            credentials: 'same-origin',
            headers: {'Accept': 'application/json'},
        });
        const json = await response.json().catch(() => null);
        if (!json || json.success !== true) throw new Error(json?.message || `HTTP ${response.status}`);
        return json.data;
    };

    const setStatus = (message, type = 'secondary') => {
        status.className = `alert alert-${type} mb-2`;
        status.textContent = message;
    };

    const setProgress = (completed, total) => {
        const percent = total > 0 ? Math.round((completed / total) * 100) : 100;
        progressElement.setAttribute('aria-valuenow', String(percent));
        progressBar.style.width = `${percent}%`;
        progressBar.textContent = `${percent}%`;
    };

    const renderSkippedReport = (data) => {
        const items = Array.isArray(data?.skipped_items) ? data.skipped_items : [];
        skippedItems.replaceChildren();
        items.forEach((entry) => {
            const item = document.createElement('li');
            item.textContent = `#${entry.article_id} ${entry.title || ''} — ${entry.reason || ''}`;
            skippedItems.append(item);
        });
        skippedReport.classList.toggle('d-none', items.length === 0);
    };

    const setCompleteStatus = (data) => {
        const skipped = Number(data.skipped_count ?? data.errors ?? 0);
        renderSkippedReport(data);
        if (skipped > 0) {
            setStatus(
                texts.textCompleteErrors.replace('%1$d', data.total).replace('%2$d', skipped),
                'warning'
            );
        } else {
            setStatus(texts.textComplete.replace('%d', data.total), 'success');
        }
    };

    const appendLog = (result) => {
        if (!result) return;
        const item = document.createElement('li');

        if (result.skipped) {
            item.textContent = texts.textSkipped.replace('%d', result.joomla_id);
            log.prepend(item);
            while (log.children.length > 10) log.lastElementChild.remove();
            return;
        }

        const warningCount = Array.isArray(result.warnings) ? result.warnings.length : 0;
        item.textContent = texts.textTransferred
            .replace('%1$s', result.title)
            .replace('%2$d', result.wordpress_id)
            .replace('%3$d', result.media_uploaded)
            + (warningCount ? ` (${texts.textWarnings.replace('%d', warningCount)})` : '');
        if (warningCount) {
            const warnings = document.createElement('ul');
            result.warnings.forEach((warning) => {
                const warningItem = document.createElement('li');
                warningItem.textContent = warning;
                warnings.append(warningItem);
            });
            item.append(warnings);
        }
        log.prepend(item);
        while (log.children.length > 10) log.lastElementChild.remove();
    };

    const addCell = (row, main, detail = '') => {
        const cell = document.createElement('td');
        const mainElement = document.createElement('div');
        mainElement.textContent = main;
        cell.append(mainElement);
        if (detail) {
            const small = document.createElement('small');
            small.className = 'text-muted';
            small.textContent = detail;
            cell.append(small);
        }
        row.append(cell);
    };

    const filterPreview = () => {
        const search = previewSearch.value.trim().toLocaleLowerCase();
        const wantedStatus = previewStatus.value;
        const warningsOnly = previewWarnings.checked;
        previewRows.querySelectorAll('tr').forEach((row) => {
            row.classList.toggle('d-none', Boolean(
                (search && !row.dataset.search.includes(search))
                || (wantedStatus && row.dataset.status !== wantedStatus)
                || (warningsOnly && row.dataset.warnings !== '1')
            ));
        });
    };

    const renderPreview = (data) => {
        preview.querySelectorAll('[data-summary-key]').forEach((element) => {
            element.textContent = String(data.summary?.[element.dataset.summaryKey] ?? 0);
        });
        previewRows.replaceChildren();

        (data.articles || []).forEach((article) => {
            const row = document.createElement('tr');
            row.dataset.search = `${article.id} ${article.title} ${article.alias} ${article.category}`.toLocaleLowerCase();
            row.dataset.status = article.target_status;
            row.dataset.warnings = article.warnings?.length ? '1' : '0';

            addCell(row, String(article.id));
            addCell(row, article.title, [article.alias, article.date].filter(Boolean).join(' · '));
            addCell(row, article.target_status, article.source_status);
            addCell(row, article.category || '–');

            const coverText = !article.cover?.reference
                ? 'kein Cover'
                : article.cover.exists ? 'vorhanden' : 'fehlt';
            const coverDetail = [article.cover?.source, article.cover?.resolved_by, article.cover?.path]
                .filter(Boolean).join(' · ');
            addCell(row, coverText, coverDetail);

            const media = article.media || {};
            addCell(
                row,
                `${media.local || 0} / ${media.references || 0} lokal`,
                `${media.missing || 0} fehlt · ${media.external || 0} extern`
            );
            addCell(row, (article.warnings || []).join(' | ') || '–');
            previewRows.append(row);
        });

        preview.classList.remove('d-none');
        filterPreview();
    };

    const loadPreview = async () => {
        previewButton.disabled = true;
        startButton.disabled = true;
        previewLoaded = false;
        progress.classList.remove('d-none');
        setStatus(texts.textAnalyzing, 'info');

        try {
            const data = await call(texts.previewUrl);
            renderPreview(data);
            previewLoaded = true;
            startButton.disabled = false;
            setStatus(texts.textPreviewReady.replace('%d', data.summary?.importable || 0), 'success');
        } catch (error) {
            setStatus(error.message, 'danger');
        } finally {
            previewButton.disabled = false;
        }
    };

    const setConfigurationLocked = (locked) => {
        ['wp_url', 'wp_username', 'wp_password'].forEach((name) => {
            form.elements[name].readOnly = locked;
        });
        authorSelect.disabled = locked;
        form.elements.wp_allow_certificate_name_mismatch.disabled = locked;
        loadAuthorsButton.disabled = locked;
        previewButton.disabled = locked;
    };

    const transferLoop = async () => {
        running = true;
        startButton.disabled = true;
        stopButton.classList.remove('d-none');
        skipButton.classList.add('d-none');

        while (running) {
            try {
                const data = await call(texts.nextUrl);
                appendLog(data.result);
                setProgress(data.completed, data.total);
                setStatus(`${data.completed} / ${data.total}`, 'info');

                if (data.done) {
                    running = false;
                    stopButton.classList.add('d-none');
                    skipButton.classList.add('d-none');
                    setCompleteStatus(data);
                    form.elements.wp_password.value = '';
                    return;
                }
            } catch (error) {
                running = false;
                stopButton.classList.add('d-none');
                skipButton.classList.remove('d-none');
                startButton.disabled = false;
                startLabel.textContent = texts.textResume;
                setStatus(error.message, 'danger');
                return;
            }
        }

        stopButton.classList.add('d-none');
        skipButton.classList.add('d-none');
        startButton.disabled = false;
        startLabel.textContent = texts.textResume;
        setStatus(texts.textStopped, 'warning');
    };

    loadAuthorsButton.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        loadAuthorsButton.disabled = true;
        setStatus(texts.textLoading, 'info');
        progress.classList.remove('d-none');

        try {
            const data = await call(texts.authorsUrl);
            authorSelect.replaceChildren();
            data.authors.forEach((author) => {
                const option = document.createElement('option');
                option.value = String(author.id);
                option.textContent = `${author.name} (#${author.id})`;
                authorSelect.append(option);
            });
            authorSelect.disabled = false;
            previewButton.disabled = false;

            if (data.active_job) {
                job = data.active_job.job;
                authorSelect.value = String(data.active_job.author_id);
                setProgress(data.active_job.completed, data.active_job.total);
                setConfigurationLocked(true);
                startLabel.textContent = texts.textResume;
                startButton.disabled = false;
                skipButton.classList.toggle('d-none', !data.active_job.last_error);
                setStatus(
                    texts.textActiveJob
                        .replace('%1$d', data.active_job.completed)
                        .replace('%2$d', data.active_job.total),
                    data.active_job.last_error ? 'warning' : 'info'
                );
                return;
            }

            if (data.recent_job) renderSkippedReport(data.recent_job);

            setStatus(texts.textReady.replace('%d', data.authors.length), 'success');
            await loadPreview();
        } catch (error) {
            setStatus(error.message, 'danger');
        } finally {
            if (!job) loadAuthorsButton.disabled = false;
        }
    });

    previewButton.addEventListener('click', loadPreview);
    [previewSearch, previewStatus, previewWarnings].forEach((element) => {
        element.addEventListener(element === previewSearch ? 'input' : 'change', filterPreview);
    });

    ['wp_url', 'wp_username', 'wp_password'].forEach((name) => {
        form.elements[name].addEventListener('input', () => {
            if (job) return;
            previewLoaded = false;
            preview.classList.add('d-none');
            authorSelect.disabled = true;
            previewButton.disabled = true;
            startButton.disabled = true;
        });
    });

    form.elements.wp_allow_certificate_name_mismatch.addEventListener('change', () => {
        if (job) return;
        previewLoaded = false;
        preview.classList.add('d-none');
        authorSelect.disabled = true;
        previewButton.disabled = true;
        startButton.disabled = true;
        skippedReport.classList.add('d-none');
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (job) {
            if (!form.reportValidity()) return;
            await transferLoop();
            return;
        }
        if (!form.reportValidity() || !previewLoaded) return;

        skippedReport.classList.add('d-none');
        startButton.disabled = true;
        progress.classList.remove('d-none');
        setStatus(texts.textStarting, 'info');

        try {
            const data = await call(texts.startUrl);
            job = data.job;
            setProgress(data.completed, data.total);
            setConfigurationLocked(true);

            if (data.total === 0) {
                setStatus(texts.textComplete.replace('%d', 0), 'success');
                form.elements.wp_password.value = '';
                return;
            }
            await transferLoop();
        } catch (error) {
            startButton.disabled = false;
            setStatus(error.message, 'danger');
        }
    });

    stopButton.addEventListener('click', () => {
        running = false;
        stopButton.disabled = true;
        window.setTimeout(() => { stopButton.disabled = false; }, 1000);
    });

    skipButton.addEventListener('click', async () => {
        skipButton.disabled = true;
        try {
            const data = await call(texts.skipUrl);
            setProgress(data.completed, data.total);
            renderSkippedReport(data);
            setStatus(texts.textSkipped.replace('%d', data.skipped?.article_id || 0), 'warning');
            skipButton.classList.add('d-none');
            if (data.done) {
                startButton.disabled = true;
                setCompleteStatus(data);
                return;
            }
            await transferLoop();
        } catch (error) {
            setStatus(error.message, 'danger');
        } finally {
            skipButton.disabled = false;
        }
    });
})();
