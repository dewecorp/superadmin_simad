(function () {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));

    document.addEventListener('DOMContentLoaded', function () {
        if (window.lucide) {
            window.lucide.createIcons({ attrs: { 'aria-hidden': 'true' } });
        }

        initSidebar();
        initDropdowns();
        initModals();
        initConfirmations();
        initProgressForms();
        initTableSearch();
        initResponsiveTables();
        initAutoFilters();
        initCopyButtons();
        initFlash();
        initAutoModal();
        initFileNames();
        initAvatarUploads();
        initFeatureSelectAll();
        initInternalFeatureGuard();
        initCheckAll();
        initJakartaClock();
        initTabs();
        initMoneyInputs();
        watchMoneyInputs();
        initSystemUpdate();
    });

    function initTabs() {
        $$('[data-tabs]').forEach((group) => {
            const buttons = $$('[data-tab]', group);
            const panels = $$('[data-panel]', group);
            buttons.forEach((button) => {
                button.addEventListener('click', () => {
                    buttons.forEach((item) => {
                        const active = item === button;
                        item.classList.toggle('border-b-2', active);
                        item.classList.toggle('border-navy-900', active);
                        item.classList.toggle('text-navy-900', active);
                        item.classList.toggle('text-slate-500', !active);
                    });
                    panels.forEach((panel) => panel.classList.toggle('hidden', panel.dataset.panel !== button.dataset.tab));
                    document.dispatchEvent(new CustomEvent('sbm:tables-refresh'));
                });
            });
        });
    }

    function initSidebar() {
        const sidebar = $('[data-sidebar]');
        const main = $('#app-main');
        const backdrop = $('#mobile-sidebar-backdrop');
        if (!sidebar) return;

        const open = () => {
            sidebar.classList.remove('-translate-x-full');
            backdrop?.classList.remove('hidden');
        };
        const close = () => {
            sidebar.classList.add('-translate-x-full');
            backdrop?.classList.add('hidden');
        };
        $$('[data-sidebar-open]').forEach((el) => el.addEventListener('click', open));
        $$('[data-sidebar-close]').forEach((el) => el.addEventListener('click', close));
        backdrop?.addEventListener('click', close);

        const collapsed = localStorage.getItem('sbm.sidebar.collapsed') === '1';
        const applyCollapsed = (value) => {
            if (!window.matchMedia('(min-width: 1024px)').matches) return;
            sidebar.classList.toggle('lg:w-20', value);
            sidebar.classList.toggle('lg:w-64', !value);
            main?.classList.toggle('lg:pl-20', value);
            main?.classList.toggle('lg:pl-64', !value);
            $$('.sidebar-label', sidebar).forEach((el) => el.classList.toggle('hidden', value));
            $$('.sidebar-profile', sidebar).forEach((el) => el.classList.toggle('lg:hidden', value));
            const icon = $('[data-collapse-icon]', sidebar);
            if (icon) {
                icon.setAttribute('data-lucide', value ? 'panel-left-open' : 'panel-left-close');
            }
            if (window.lucide) window.lucide.createIcons();
        };
        if (collapsed) applyCollapsed(true);
        $('[data-sidebar-collapse]')?.addEventListener('click', () => {
            const next = !sidebar.classList.contains('lg:w-20');
            localStorage.setItem('sbm.sidebar.collapsed', next ? '1' : '0');
            applyCollapsed(next);
        });

        // Keep the active menu visible. Without this the fixed sidebar resets
        // its scroll position to the top on every full page navigation.
        const nav = $('.sidebar-scroll', sidebar);
        if (!nav) return;
        const scrollKey = 'sbm.sidebar.scroll';
        const savedScroll = Number(sessionStorage.getItem(scrollKey) || 0);
        const activeItem = $('[data-sidebar-active]', nav);
        requestAnimationFrame(() => {
            if (activeItem) {
                const navRect = nav.getBoundingClientRect();
                const itemRect = activeItem.getBoundingClientRect();
                if (itemRect.top < navRect.top || itemRect.bottom > navRect.bottom) {
                    nav.scrollTop += itemRect.top - navRect.top - (nav.clientHeight / 2 - itemRect.height / 2);
                }
            } else if (savedScroll > 0) {
                nav.scrollTop = savedScroll;
            }
        });
        nav.addEventListener('scroll', () => {
            sessionStorage.setItem(scrollKey, String(nav.scrollTop));
        }, { passive: true });
    }

    function initDropdowns() {
        $$('[data-dropdown]').forEach((dropdown) => {
            const toggle = $('[data-dropdown-toggle]', dropdown);
            const menu = $('[data-dropdown-menu]', dropdown);
            toggle?.addEventListener('click', (event) => {
                event.stopPropagation();
                $$('[data-dropdown-menu]').forEach((other) => {
                    if (other !== menu) other.classList.add('hidden');
                });
                menu?.classList.toggle('hidden');
            });
        });
        document.addEventListener('click', () => {
            $$('[data-dropdown-menu]').forEach((menu) => menu.classList.add('hidden'));
        });
    }

    function openModal(modal) {
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
        const focusable = modal.querySelector('input:not([type=hidden]), select, textarea, button');
        setTimeout(() => focusable?.focus(), 50);
    }

    function closeModal(modal) {
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
    }

    function initModals() {
        $$('[data-modal-open]').forEach((button) => {
            button.addEventListener('click', () => openModal(document.getElementById(button.dataset.modalOpen)));
        });
        $$('[data-modal]').forEach((modal) => {
            $$('[data-modal-close]', modal).forEach((button) => button.addEventListener('click', () => closeModal(modal)));
            modal.addEventListener('click', (event) => {
                if (event.target === modal) closeModal(modal);
            });
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                $$('[data-modal]:not(.hidden)').forEach(closeModal);
            }
        });
        // Progress modal sengaja tidak ikut ditutup oleh Escape/klik latar
        // karena proses server mungkin masih berjalan.
    }

    function initAutoModal() {
        const auto = document.body.dataset.autoModal;
        if (auto) openModal(document.getElementById(auto));
    }

    function initConfirmations() {
        $$('form[data-confirm]').forEach((form) => {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                if (form.dataset.confirmed === '1') {
                    if (form.hasAttribute('data-progress-form')) {
                        form.dispatchEvent(new CustomEvent('sbm:progress-submit'));
                    } else {
                        form.submit();
                    }
                    return;
                }
                Swal.fire({
                    title: form.dataset.confirmTitle || 'Konfirmasi',
                    text: form.dataset.confirm || 'Lanjutkan tindakan ini?',
                    icon: form.dataset.confirmIcon || 'warning',
                    showCancelButton: true,
                    confirmButtonText: form.dataset.confirmButton || 'Ya, lanjutkan',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#0b2b4e',
                    cancelButtonColor: '#64748b',
                    reverseButtons: true,
                }).then((result) => {
                    if (result.isConfirmed) {
                        const submitter = event.submitter;
                        form.dataset.confirmed = '1';
                        if (submitter && submitter.name) {
                            const hidden = document.createElement('input');
                            hidden.type = 'hidden';
                            hidden.name = submitter.name;
                            hidden.value = submitter.value;
                            form.appendChild(hidden);
                        }
                        if (form.hasAttribute('data-progress-form')) {
                            form.dispatchEvent(new CustomEvent('sbm:progress-submit'));
                        } else {
                            form.submit();
                        }
                    }
                });
            });
        });
    }

    function initProgressForms() {
        const modal = $('[data-progress-modal]');
        const forms = $$('form[data-progress-form]');
        if (!modal || !forms.length) return;

        const titleEl = $('[data-progress-title]', modal);
        const descEl = $('[data-progress-description]', modal);
        const labelEl = $('[data-progress-label]', modal);
        const percentEl = $('[data-progress-percent]', modal);
        const trackEl = $('[data-progress-track]', modal);
        const barEl = $('[data-progress-bar]', modal);
        const noteEl = $('[data-progress-note]', modal);
        const loaderEl = $('[data-progress-loader]', modal);
        const successEl = $('[data-progress-success]', modal);
        const errorEl = $('[data-progress-error]', modal);
        const footerEl = $('[data-progress-footer]', modal);
        const closeEl = $('[data-progress-close]', modal);
        const progressUrl = modal.dataset.progressUrl || '';
        const defaultNote = noteEl ? noteEl.textContent : '';
        let pollTimer = null;
        let pollingOp = '';
        let active = false;
        let currentPercent = 0;

        const refreshIcons = () => {
            if (window.lucide) window.lucide.createIcons({ attrs: { 'aria-hidden': 'true' } });
        };

        const setState = (state) => {
            loaderEl?.classList.toggle('hidden', state !== 'loading');
            successEl?.classList.toggle('hidden', state !== 'success');
            errorEl?.classList.toggle('hidden', state !== 'error');
        };

        const setProgress = (percent, label) => {
            const value = Math.max(0, Math.min(100, Math.round(Number(percent) || 0)));
            currentPercent = Math.max(currentPercent, value);
            if (barEl) barEl.style.width = currentPercent + '%';
            if (percentEl) percentEl.textContent = currentPercent + '%';
            if (trackEl) trackEl.setAttribute('aria-valuenow', String(currentPercent));
            if (label && labelEl) labelEl.textContent = label;
        };

        const stopPolling = () => {
            if (pollTimer !== null) {
                window.clearTimeout(pollTimer);
                pollTimer = null;
            }
            pollingOp = '';
        };

        const applyProgress = (progress) => {
            if (!progress || !active) return;
            setProgress(progress.percent, progress.label || '');
        };

        const poll = async (op) => {
            if (!active || pollingOp !== op || !progressUrl) return;
            const url = progressUrl.replace('__OP__', encodeURIComponent(op));
            try {
                const response = await fetch(url, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    cache: 'no-store',
                });
                if (response.ok) {
                    const data = await response.json();
                    if (data && data.ok === true && data.progress) {
                        applyProgress(data.progress);
                    }
                }
            } catch (error) {
                // Server masih memproses; lanjutkan polling.
            }
            if (active && pollingOp === op) {
                pollTimer = window.setTimeout(() => poll(op), 350);
            }
        };

        const startPolling = (op) => {
            stopPolling();
            if (!progressUrl) return;
            pollingOp = op;
            pollTimer = window.setTimeout(() => poll(op), 150);
        };

        const openProgress = (form) => {
            active = true;
            currentPercent = 0;
            stopPolling();
            if (titleEl) titleEl.textContent = form.dataset.progressTitle || 'Memproses';
            if (descEl) descEl.textContent = form.dataset.progressDescription || '';
            if (labelEl) labelEl.textContent = 'Menyiapkan proses...';
            if (percentEl) percentEl.textContent = '0%';
            if (barEl) barEl.style.width = '0%';
            if (trackEl) trackEl.setAttribute('aria-valuenow', '0');
            if (noteEl) noteEl.textContent = defaultNote;
            footerEl?.classList.add('hidden');
            footerEl?.classList.remove('flex');
            setState('loading');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.body.classList.add('overflow-hidden');
        };

        const finishSuccess = (label) => {
            active = false;
            stopPolling();
            setProgress(100, label || 'Selesai.');
            setState('success');
            if (noteEl) noteEl.textContent = 'Halaman akan dialihkan...';
            refreshIcons();
        };

        const failProgress = (message) => {
            active = false;
            stopPolling();
            setState('error');
            if (labelEl) labelEl.textContent = message || 'Proses gagal. Silakan coba lagi.';
            if (percentEl) percentEl.textContent = currentPercent + '%';
            if (noteEl) noteEl.textContent = 'Periksa pesan di atas, lalu tutup dan coba lagi.';
            footerEl?.classList.remove('hidden');
            footerEl?.classList.add('flex');
            refreshIcons();
        };

        const closeProgress = () => {
            active = false;
            stopPolling();
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        };

        const randomOpId = () => {
            const bytes = new Uint8Array(16);
            if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
                window.crypto.getRandomValues(bytes);
            } else {
                for (let i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
            }
            return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
        };

        const runAjax = async (form) => {
            const op = randomOpId();
            openProgress(form);
            setProgress(3, 'Mengirim permintaan ke server...');
            startPolling(op);
            try {
                const body = new URLSearchParams();
                new FormData(form).forEach((value, key) => {
                    if (typeof value === 'string') body.append(key, value);
                });
                if (!body.has('_token')) {
                    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    if (token) body.set('_token', token);
                }
                body.set('progress_op', op);
                const response = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: body.toString(),
                });
                let data = null;
                try {
                    data = await response.json();
                } catch (error) {
                    data = null;
                }
                if (!response.ok || !data || data.ok !== true) {
                    throw new Error((data && data.message) ? data.message : 'Proses gagal. Silakan coba lagi.');
                }
                finishSuccess(data.message || 'Selesai.');
                const target = data.redirect || window.location.href;
                await new Promise((resolve) => window.setTimeout(resolve, 650));
                window.location.assign(target);
            } catch (error) {
                failProgress(error && error.message ? error.message : 'Proses gagal. Silakan coba lagi.');
            }
        };

        const runNative = (form) => {
            openProgress(form);
            setProgress(18, 'Mengirim permintaan...');
            let width = 18;
            const trickle = window.setInterval(() => {
                if (!active) return;
                width = Math.min(88, width + Math.max(1, (90 - width) * 0.08));
                setProgress(width, width < 55 ? 'Memproses di server...' : 'Menyelesaikan proses...');
            }, 450);
            const stopTrickle = () => window.clearInterval(trickle);
            window.addEventListener('pagehide', stopTrickle, { once: true });
            window.setTimeout(() => {
                stopTrickle();
                form.submit();
            }, 120);
        };

        const submitProgressForm = (form) => {
            if (active) return;
            const nativeMode = form.dataset.progressMode === 'native';
            if (nativeMode) {
                runNative(form);
            } else {
                runAjax(form);
            }
        };

        forms.forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (form.hasAttribute('data-confirm') && form.dataset.confirmed !== '1') return;
                event.preventDefault();
                submitProgressForm(form);
            });
            form.addEventListener('sbm:progress-submit', () => submitProgressForm(form));
        });

        closeEl?.addEventListener('click', closeProgress);
    }

    function initTableSearch() {
        $$('[data-table-search]').forEach((input) => {
            const target = document.querySelector(input.dataset.tableSearch);
            if (!target) return;
            input.addEventListener('input', function () {
                const query = this.value.toLowerCase().trim();
                $$('.rt-detail-row.is-open', target).forEach((detail) => detail._rtClose?.());
                $$('tbody tr', target).forEach((row) => {
                    if (row.classList.contains('rt-detail-row')) return;
                    const match = query === '' || row.textContent.toLowerCase().includes(query);
                    row.classList.toggle('hidden', !match);
                    const detail = row.nextElementSibling;
                    if (detail && detail.classList.contains('rt-detail-row')) {
                        detail._rtClose?.();
                    }
                });
            });
        });
    }

    // Tabel dengan banyak kolom tidak lagi memakai scroll horizontal. Kolom yang
    // tidak muat disembunyikan; tiap baris punya tombol + untuk membuka nilai
    // kolom tersebut di bawah baris. Isi sel dipindahkan, bukan disalin, supaya
    // form, tautan, dan event handler tetap bekerja.
    function initResponsiveTables() {
        const tables = $$('.overflow-x-auto table, table[class*="min-w-"]').filter((table) =>
            !table.closest('[data-responsive-table="off"], .print-card')
        );
        if (!tables.length) return;

        let detailId = 0;

        const resetTable = (table) => {
            $$('.rt-detail-row.is-open', table).forEach((detail) => detail._rtClose?.());
            $$('.rt-toggle-head, .rt-toggle-cell, .rt-detail-row', table).forEach((el) => el.remove());
            $$('.rt-hidden', table).forEach((el) => el.classList.remove('rt-hidden'));
            table.classList.remove('rt-table', 'rt-number-column');
        };

        const buildTable = (table) => {
            resetTable(table);

            const headRow = table.querySelector('thead tr');
            const body = table.tBodies[0];
            if (!headRow || !body) return;

            const headers = Array.from(headRow.children);
            if (headers.length < 3) return;
            if (headers.some((cell) => cell.colSpan > 1 || cell.rowSpan > 1)) return;

            const rows = Array.from(body.rows).filter((row) => !row.classList.contains('rt-detail-row'));
            if (!rows.length) return;
            if (rows.some((row) => Array.from(row.children).some((cell) => cell.colSpan > 1 || cell.rowSpan > 1))) return;

            const wrap = table.closest('.overflow-x-auto') || table.parentElement;
            if (wrap && wrap !== table) wrap.classList.add('rt-wrap');
            table.classList.add('rt-table');

            const firstHeader = (headers[0].textContent || '').trim().toLowerCase();
            if (firstHeader === 'no' || firstHeader === 'no.' || firstHeader === 'nomor' || firstHeader === '#') {
                table.classList.add('rt-number-column');
            }

            const width = Math.max(280, (wrap && wrap.clientWidth) || table.clientWidth || window.innerWidth);
            const maxVisible = Math.max(2, Math.min(8, Math.floor((width - 46) / 150)));
            const visible = Math.min(headers.length, maxVisible);
            if (visible >= headers.length) return;

            headers.forEach((cell, index) => {
                if (index >= visible) cell.classList.add('rt-hidden');
            });

            const toggleHead = document.createElement('th');
            toggleHead.className = 'rt-toggle-head';
            toggleHead.scope = 'col';
            toggleHead.innerHTML = '<span class="sr-only">Kolom lainnya</span>';
            headRow.appendChild(toggleHead);

            rows.forEach((row) => {
                const cells = Array.from(row.children);
                cells.forEach((cell, index) => {
                    if (index >= visible) cell.classList.add('rt-hidden');
                });

                const toggleCell = document.createElement('td');
                toggleCell.className = 'rt-toggle-cell';

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'rt-toggle';
                button.textContent = '+';
                button.setAttribute('aria-expanded', 'false');
                button.setAttribute('aria-label', 'Tampilkan kolom lainnya');
                button.title = 'Tampilkan kolom lainnya';
                toggleCell.appendChild(button);
                row.appendChild(toggleCell);

                const detail = document.createElement('tr');
                detail.className = 'rt-detail-row';
                detailId += 1;
                detail.id = 'rt-detail-' + detailId;
                button.setAttribute('aria-controls', detail.id);

                const detailCell = document.createElement('td');
                detailCell.colSpan = visible + 1;

                const grid = document.createElement('div');
                grid.className = 'rt-detail-grid';

                const pairs = [];
                for (let index = visible; index < headers.length; index += 1) {
                    const item = document.createElement('div');
                    item.className = 'rt-detail-item';

                    const label = document.createElement('p');
                    label.className = 'rt-detail-label';
                    label.textContent = (headers[index].textContent || '').trim() || ('Kolom ' + (index + 1));

                    const value = document.createElement('div');
                    value.className = 'rt-detail-value';

                    item.appendChild(label);
                    item.appendChild(value);
                    grid.appendChild(item);
                    pairs.push({ cell: cells[index], value });
                }

                detailCell.appendChild(grid);
                detail.appendChild(detailCell);
                row.after(detail);

                const open = () => {
                    if (detail.classList.contains('is-open')) return;
                    pairs.forEach(({ cell, value }) => {
                        if (!cell) return;
                        while (cell.firstChild) value.appendChild(cell.firstChild);
                    });
                    detail.classList.add('is-open');
                    button.textContent = '\u2212';
                    button.setAttribute('aria-expanded', 'true');
                    button.setAttribute('aria-label', 'Tutup kolom lainnya');
                    button.title = 'Tutup kolom lainnya';
                };

                const close = () => {
                    if (!detail.classList.contains('is-open')) return;
                    pairs.forEach(({ cell, value }) => {
                        if (cell) {
                            while (value.firstChild) cell.appendChild(value.firstChild);
                        } else {
                            value.textContent = '';
                        }
                    });
                    detail.classList.remove('is-open');
                    button.textContent = '+';
                    button.setAttribute('aria-expanded', 'false');
                    button.setAttribute('aria-label', 'Tampilkan kolom lainnya');
                    button.title = 'Tampilkan kolom lainnya';
                };

                detail._rtClose = close;
                button.addEventListener('click', () => {
                    if (detail.classList.contains('is-open')) {
                        close();
                    } else {
                        open();
                    }
                });
            });
        };

        const run = (force = false) => tables.forEach((table) => {
            if (!document.body.contains(table)) return;
            if (!force && table.querySelector('.rt-detail-row.is-open')) return;
            buildTable(table);
        });

        run();

        let timer = null;
        const schedule = (force = false) => {
            if (timer !== null) window.clearTimeout(timer);
            timer = window.setTimeout(() => run(force), 120);
        };
        window.addEventListener('resize', () => schedule(true));
        window.addEventListener('load', () => schedule(false), { once: true });
        document.addEventListener('sbm:tables-refresh', () => schedule(true));
        const main = document.getElementById('app-main');
        if (main && window.ResizeObserver) {
            let lastWidth = Math.round(main.getBoundingClientRect().width);
            const observer = new ResizeObserver(() => {
                const width = Math.round(main.getBoundingClientRect().width);
                // Perubahan kecil berasal dari scrollbar saat baris detail dibuka.
                // Jangan rebuild, nanti tombol + langsung menutup lagi.
                if (Math.abs(width - lastWidth) < 24) return;
                lastWidth = width;
                schedule(false);
            });
            observer.observe(main);
        }
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(() => schedule(false)).catch(() => {});
        }
    }

    function initAutoFilters() {
        const filterForms = $$('form[method="get"]').filter((form) =>
            form.querySelector('select, input[type="date"], input[type="checkbox"], input[type="radio"]')
        );
        filterForms.forEach((form) => {
            let timer = null;
            const submit = () => {
                if (typeof timer === 'number') {
                    window.clearTimeout(timer);
                    timer = null;
                }
                if (form.dataset.filterSubmitting === '1') return;
                form.dataset.filterSubmitting = '1';
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            };
            form.addEventListener('change', (event) => {
                if (event.target.matches('select, input[type="date"], input[type="checkbox"], input[type="radio"]')) {
                    submit();
                }
            });
            form.addEventListener('input', (event) => {
                if (!event.target.matches('input[type="search"], input[type="text"], input[type="number"]')) return;
                if (typeof timer === 'number') {
                    window.clearTimeout(timer);
                }
                timer = window.setTimeout(submit, 500);
            });
            form.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter') return;
                if (!event.target.matches('input[type="search"], input[type="text"], input[type="number"]')) return;
                event.preventDefault();
                submit();
            });
        });
        document.addEventListener('click', (event) => {
            const reset = event.target.closest('[data-filter-reset]');
            if (!reset) return;
            event.preventDefault();
            const url = new URL(window.location.href);
            url.search = '';
            window.location.assign(url.toString());
        });
    }

    function copyText(value) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(value);
        }
        return new Promise((resolve, reject) => {
            const textarea = document.createElement('textarea');
            textarea.value = value;
            textarea.setAttribute('readonly', '');
            textarea.style.position = 'fixed';
            textarea.style.left = '-9999px';
            textarea.style.opacity = '0';
            document.body.appendChild(textarea);
            textarea.select();
            textarea.setSelectionRange(0, value.length);
            try {
                const ok = document.execCommand('copy');
                document.body.removeChild(textarea);
                ok ? resolve() : reject(new Error('copy failed'));
            } catch (error) {
                document.body.removeChild(textarea);
                reject(error);
            }
        });
    }

    function initCopyButtons() {
        $$('[data-copy]').forEach((button) => {
            button.addEventListener('click', async () => {
                const value = button.dataset.copy || '';
                try {
                    await copyText(value);
                    const Toast = Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 1600, timerProgressBar: true });
                    Toast.fire({ icon: 'success', title: 'Disalin ke clipboard' });
                } catch (error) {
                    Swal.fire({ icon: 'error', title: 'Gagal menyalin', text: 'Browser menolak akses clipboard. Salin manual: ' + value });
                }
            });
        });
    }

    function initFlash() {
        let flashes = [];
        try {
            flashes = JSON.parse(document.body.dataset.flashes || '[]');
        } catch (error) {
            flashes = [];
        }
        flashes.forEach((flash, index) => {
            const iconMap = { success: 'success', error: 'error', warning: 'warning', info: 'info' };
            // Hanya notifikasi sukses yang menutup otomatis. Notifikasi info,
            // peringatan, dan error ditutup manual. Sukses pembaruan sistem
            // (sticky) juga tetap terbuka sampai pengguna menutupnya.
            const autoClose = flash.type === 'success' && flash.sticky !== true;
            setTimeout(() => {
                Swal.fire({
                    icon: iconMap[flash.type] || 'info',
                    title: flash.title || '',
                    text: flash.message || '',
                    confirmButtonColor: '#0b2b4e',
                    confirmButtonText: 'Mengerti',
                    showConfirmButton: !autoClose,
                    showCloseButton: !autoClose,
                    timer: autoClose ? 2600 : undefined,
                    timerProgressBar: autoClose,
                    toast: false,
                });
            }, index * 250);
        });
    }

    function initSystemUpdate() {
        const button = $('[data-system-update]');
        if (!button) return;
        const endpoint = button.dataset.systemUpdateUrl;
        const versionLabel = $('[data-system-version]');
        if (!endpoint) return;

        button.addEventListener('click', async (event) => {
            event.stopPropagation();
            $$('[data-dropdown-menu]').forEach((menu) => menu.classList.add('hidden'));

            const confirmation = await Swal.fire({
                title: 'Perbarui Sistem?',
                text: 'Sistem akan memeriksa dan memasang pembaruan resmi terbaru. Proses dapat berlangsung beberapa saat dan halaman akan dimuat ulang. Lanjutkan?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Ya, perbarui',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#0b2b4e',
                cancelButtonColor: '#64748b',
                reverseButtons: true,
            });
            if (!confirmation.isConfirmed) return;

            button.disabled = true;
            const startedAt = Date.now();
            Swal.fire({
                title: 'Memproses Pembaruan',
                html: '<p style="margin:0;color:#64748b;font-size:13px">Sistem sedang memeriksa dan memasang pembaruan. Jangan tutup halaman ini.</p>',
                allowOutsideClick: false,
                allowEscapeKey: false,
                allowEnterKey: false,
                showConfirmButton: false,
                didOpen: () => Swal.showLoading(),
            });

            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const body = new URLSearchParams();
                body.set('_token', token);
                const response = await fetch(endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: body.toString(),
                });
                let data = null;
                try {
                    data = await response.json();
                } catch (error) {
                    data = null;
                }
                const elapsed = Date.now() - startedAt;
                if (elapsed < 1200) {
                    await new Promise((resolve) => setTimeout(resolve, 1200 - elapsed));
                }
                if (!response.ok || !data || data.ok !== true) {
                    throw new Error((data && data.message) ? data.message : 'Pembaruan gagal dipasang. Silakan coba lagi.');
                }
                if (versionLabel && data.version) {
                    versionLabel.textContent = data.version;
                }
                if (data.updated === true) {
                    await Swal.fire({
                        icon: 'success',
                        title: data.title || 'Pembaruan Berhasil',
                        text: data.message || 'Sistem berhasil diperbarui.',
                        confirmButtonColor: '#0b2b4e',
                        confirmButtonText: 'Muat ulang',
                        allowOutsideClick: false,
                    });
                    window.location.reload();
                    return;
                }
                await Swal.fire({
                    icon: 'info',
                    title: data.title || 'Sudah Versi Terbaru',
                    text: data.message || 'Tidak ada pembaruan baru.',
                    confirmButtonColor: '#0b2b4e',
                    confirmButtonText: 'Mengerti',
                });
            } catch (error) {
                await Swal.fire({
                    icon: 'error',
                    title: 'Pembaruan Gagal',
                    text: error && error.message ? error.message : 'Pembaruan gagal dipasang. Silakan coba lagi.',
                    confirmButtonColor: '#0b2b4e',
                    confirmButtonText: 'Mengerti',
                });
            } finally {
                button.disabled = false;
            }
        });
    }

    function initJakartaClock() {
        const targets = $$('[data-jakarta-clock]');
        if (!targets.length || typeof Intl === 'undefined') return;
        let dateFormat;
        let timeFormat;
        try {
            dateFormat = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta', weekday: 'long', day: '2-digit', month: 'long', year: 'numeric',
            });
            timeFormat = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
            });
        } catch (error) {
            return;
        }
        const tick = () => {
            const now = new Date();
            const date = dateFormat.format(now);
            const time = timeFormat.format(now).replace(/\./g, ':');
            targets.forEach((target) => {
                target.textContent = date + ' · ' + time + ' WIB';
                target.setAttribute('datetime', now.toISOString());
            });
        };
        tick();
        setInterval(tick, 1000);
    }

    function initFeatureSelectAll() {
        $$('[data-feature-select-all]').forEach((master) => {
            const form = master.closest('form');
            if (!form) return;
            const boxes = () => $$('input[name="feature_codes[]"]', form).filter((item) => !item.disabled);
            const counter = $('[data-feature-selected-count]', form);
            const sync = () => {
                const items = boxes();
                const checked = items.filter((item) => item.checked).length;
                master.checked = items.length > 0 && checked === items.length;
                master.indeterminate = checked > 0 && checked < items.length;
                if (counter) counter.textContent = String(checked);
            };
            master.addEventListener('change', () => {
                boxes().forEach((item) => { item.checked = master.checked; });
                sync();
            });
            // Sinkronkan status master tanpa mengubah centang fitur (dipakai guard internal).
            master.addEventListener('feature-sync', sync);
            boxes().forEach((item) => item.addEventListener('change', sync));
            sync();
        });
    }

    function initInternalFeatureGuard() {
        $$('input[name="is_internal"]').forEach((toggle) => {
            const form = toggle.closest('form');
            if (!form) return;
            const sync = () => {
                $$('input[data-internal-only]', form).forEach((box) => {
                    box.disabled = !toggle.checked;
                    if (!toggle.checked) box.checked = false;
                });
                form.querySelectorAll('[data-feature-select-all]').forEach((master) => {
                    master.dispatchEvent(new Event('feature-sync'));
                });
            };
            toggle.addEventListener('change', sync);
            sync();
        });
    }

    // Master checkbox for any group inside the same form:
    // <input type="checkbox" data-check-all="input[name='ids[]']">
    // Toggles every matching box and mirrors partial selections as indeterminate.
    function initCheckAll() {
        $$('[data-check-all]').forEach((master) => {
            const selector = master.dataset.checkAll;
            if (!selector) return;
            // Checkbox boleh berada di luar form (mis. kolom tabel) dan terhubung
            // ke form lewat atribut form="...". Fallback ke dokumen bila tidak
            // ada form induk.
            const root = master.closest('form') || document;
            const boxes = () => $$(selector, root);
            const sync = () => {
                const items = boxes();
                const checked = items.filter((item) => item.checked).length;
                master.checked = items.length > 0 && checked === items.length;
                master.indeterminate = checked > 0 && checked < items.length;
            };
            master.addEventListener('change', () => {
                boxes().forEach((item) => { item.checked = master.checked; });
                sync();
            });
            boxes().forEach((item) => item.addEventListener('change', sync));
            const form = $('#bulk-delete-form');
            if (form) {
                form.addEventListener('submit', (event) => {
                    if (boxes().filter((item) => item.checked).length > 0) return;
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    if (window.Swal) {
                        Swal.fire({ icon: 'info', title: 'Belum Ada Rilis Dipilih', text: 'Centang minimal satu rilis untuk dihapus.', confirmButtonColor: '#0b2b4e', confirmButtonText: 'Mengerti' });
                    }
                }, true);
            }
            sync();
        });
    }

    function initAvatarUploads() {
        $$('[data-avatar-input]').forEach((input) => {
            input.addEventListener('change', () => {
                const file = input.files?.[0];
                if (!file) return;
                const allowed = ['image/jpeg', 'image/png', 'image/webp'];
                if (!allowed.includes(file.type) || file.size > 2 * 1024 * 1024) {
                    input.value = '';
                    return;
                }
                const root = input.closest('.rounded-xl') || input.parentElement?.parentElement;
                const preview = root?.querySelector('[data-avatar-preview]');
                const initial = root?.querySelector('[data-avatar-initial]');
                if (preview) {
                    preview.src = URL.createObjectURL(file);
                    preview.classList.remove('hidden');
                }
                if (initial) initial.classList.add('hidden');
            });
        });
    }

    function initFileNames() {
        $$('input[type=file]').forEach((input) => {
            input.addEventListener('change', () => {
                const label = input.closest('label')?.querySelector('[data-file-name]');
                if (label) label.textContent = input.files?.[0]?.name || 'Belum ada file';
            });
        });
    }

    // Live input: dots are always Indonesian thousand separators, so keep digits only.
    function moneyDigits(value) {
        return String(value ?? '').replace(/[^\d]/g, '');
    }

    // Initial value from the server may be a MySQL DECIMAL(15,2) string such as
    // "1500000.00". Only at that point is a single dot followed by two decimals
    // treated as a decimal separator; after that every dot is a thousand separator.
    function storedMoneyDigits(value) {
        const raw = String(value ?? '').trim();
        if (raw === '') return '';
        if (/^\d+\.\d{2}$/.test(raw)) {
            return raw.slice(0, -3);
        }
        return moneyDigits(raw);
    }

    function formatMoneyInput(input, fromStorage = false) {
        const raw = fromStorage ? storedMoneyDigits(input.value) : moneyDigits(input.value);
        input.value = raw === '' ? '' : new Intl.NumberFormat('id-ID').format(Number(raw));
        input.dataset.rawValue = raw;
    }

    function initMoneyInputs(root) {
        const container = root && root.nodeType === 1 ? root : document;
        const inputs = container.matches?.('[data-money]')
            ? [container, ...$$('[data-money]', container)]
            : $$('[data-money]', container);
        inputs.forEach((input) => {
            if (input.dataset.moneyBound === '1') return;
            input.dataset.moneyBound = '1';
            input.addEventListener('input', () => formatMoneyInput(input));
            input.addEventListener('blur', () => formatMoneyInput(input));
            formatMoneyInput(input, true);
            const form = input.closest('form');
            if (form && form.dataset.moneySubmitBound !== '1') {
                form.dataset.moneySubmitBound = '1';
                form.addEventListener('submit', () => {
                    $$('[data-money]', form).forEach((field) => {
                        field.value = moneyDigits(field.value);
                    });
                });
            }
        });
    }

    // Inline page scripts can inject rows/forms with data-money fields after
    // load (for example "Tambah item" on an invoice). Bind those automatically.
    function watchMoneyInputs() {
        if (typeof MutationObserver === 'undefined') return;
        const observer = new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                mutation.addedNodes.forEach((node) => {
                    if (node.nodeType === 1) initMoneyInputs(node);
                });
            });
        });
        observer.observe(document.body, { childList: true, subtree: true });
    }

    function initPackagePriceCalc() {
        if (document.body.dataset.packagePriceBound === '1') return;
        document.body.dataset.packagePriceBound = '1';
        const parseMoney = (input) => Number(moneyDigits(input?.value || '')) || 0;
        const format = (n) => new Intl.NumberFormat('id-ID').format(Math.max(0, Math.round(n)));
        const recalc = (form) => {
            if (!form) return;
            const base = form.querySelector('[data-package-base]');
            const regular = form.querySelector('[data-package-regular]');
            const activation = form.querySelector('[data-package-activation]');
            const yearlyPercent = form.querySelector('[data-package-yearly-percent]');
            const yearly = form.querySelector('[data-package-yearly]');
            const promoPercent = form.querySelector('[data-package-promo-percent]');
            const promo = form.querySelector('[data-package-promo]');
            const total = form.querySelector('[data-package-total]');
            if (!regular || !promoPercent || !promo) return;
            const baseValue = parseMoney(base);
            const activationValue = parseMoney(activation);
            const regularValue = baseValue + activationValue;
            regular.value = format(regularValue);
            regular.dataset.rawValue = String(regularValue);
            if (yearly && yearlyPercent) {
                const yp = Math.min(100, Math.max(0, Number(yearlyPercent.value || 0)));
                const yearlyValue = Math.round(regularValue * (yp / 100));
                yearly.value = format(yearlyValue);
                yearly.dataset.rawValue = String(yearlyValue);
            }
            const pct = Math.min(100, Math.max(0, Number(promoPercent.value || 0)));
            const promoValue = Math.round(regularValue * ((100 - pct) / 100));
            promo.value = format(promoValue);
            promo.dataset.rawValue = String(promoValue);
            if (total) total.textContent = format(regularValue);
        };
        const selector = '[data-package-base],[data-package-activation],[data-package-yearly-percent],[data-package-promo-percent]';
        document.addEventListener('input', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;
            if (!target.matches(selector)) return;
            recalc(target.closest('form'));
        });
        document.addEventListener('change', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;
            if (!target.matches(selector)) return;
            recalc(target.closest('form'));
        });
        $$('form').forEach((form) => {
            if (form.querySelector('[data-package-regular]')) recalc(form);
        });
    }

    window.SBM = {
        modal: (id) => openModal(document.getElementById(id)),
        closeModal: (id) => closeModal(document.getElementById(id)),
        money: (value) => 'Rp ' + new Intl.NumberFormat('id-ID').format(Number(value) || 0),
        formatMoneyInput,
        initMoneyInputs,
        initPackagePriceCalc,
    };

    initMoneyInputs();
    initPackagePriceCalc();
})();
