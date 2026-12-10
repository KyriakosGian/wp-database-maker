/**
 * Frontend JavaScript for WP Database Maker
 *
 * Handles accessible column resizing and safe image lightbox.
 */

document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    // Column Resizing
    function initResizableTables() {
        const tables = document.querySelectorAll('table[class*="wpdm-table-"]');

        tables.forEach(function (table) {
            if (table.dataset.wpdmResizeBound === '1') {
                return;
            }
            table.dataset.wpdmResizeBound = '1';

            const match = table.className.match(/wpdm-table-([^\s]+)/);
            if (!match) {
                return;
            }

            const tableSlug = match[1];
            const headers = table.querySelectorAll('th.wpdm-resizable');

            headers.forEach(function (th) {
                const handle = th.querySelector('.wpdm-resize-handle');
                if (!handle) {
                    return;
                }

                let isResizing = false;
                let startX = 0;
                let startWidth = 0;

                handle.addEventListener('mousedown', function (e) {
                    isResizing = true;
                    startX = e.pageX;
                    startWidth = th.offsetWidth;
                    handle.classList.add('resizing');
                    document.body.style.userSelect = 'none';
                    document.body.style.cursor = 'col-resize';
                    e.preventDefault();
                });

                document.addEventListener('mousemove', function (e) {
                    if (!isResizing) {
                        return;
                    }
                    const newWidth = startWidth + (e.pageX - startX);
                    if (newWidth >= 50) {
                        th.style.width = newWidth + 'px';
                    }
                });

                document.addEventListener('mouseup', function () {
                    if (!isResizing) {
                        return;
                    }
                    isResizing = false;
                    handle.classList.remove('resizing');
                    document.body.style.userSelect = '';
                    document.body.style.cursor = '';
                    saveColumnWidths(table, tableSlug);
                });
            });

            loadColumnWidths(table, tableSlug);
        });
    }

    function saveColumnWidths(table, slug) {
        const headers = table.querySelectorAll('th.wpdm-resizable');
        const widths = {};

        headers.forEach(function (th, index) {
            const label = th.querySelector('a')?.textContent.trim() || `col_${index}`;
            widths[label] = th.offsetWidth;
        });

        try {
            localStorage.setItem(`wpdm_col_widths_${slug}`, JSON.stringify(widths));
        } catch (e) {
            // Ignore storage quota or private mode errors.
        }
    }

    function loadColumnWidths(table, slug) {
        let saved = null;
        try {
            saved = localStorage.getItem(`wpdm_col_widths_${slug}`);
        } catch (e) {
            return;
        }
        if (!saved) {
            return;
        }

        try {
            const widths = JSON.parse(saved);
            const headers = table.querySelectorAll('th.wpdm-resizable');

            headers.forEach(function (th) {
                const label = th.querySelector('a')?.textContent.trim();
                const widthVal = label ? Number(widths[label]) : 0;
                if (widthVal >= 50 && widthVal <= 2000) {
                    th.style.width = widthVal + 'px';
                }
            });
        } catch (e) {
            // Ignore malformed JSON.
        }
    }

    initResizableTables();

    // Safe Lightbox for Images (DOM constructed without innerHTML)
    const lightboxOverlay = document.createElement('div');
    lightboxOverlay.className = 'wpdm-lightbox-overlay';
    lightboxOverlay.setAttribute('role', 'dialog');
    lightboxOverlay.setAttribute('aria-modal', 'true');

    const lightboxContent = document.createElement('div');
    lightboxContent.className = 'wpdm-lightbox-content';

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'wpdm-lightbox-close';
    closeBtn.setAttribute('aria-label', 'Close');
    closeBtn.textContent = '\u00D7';

    const lightboxImg = document.createElement('img');
    lightboxImg.className = 'wpdm-lightbox-image';
    lightboxImg.alt = '';

    lightboxContent.appendChild(closeBtn);
    lightboxContent.appendChild(lightboxImg);
    lightboxOverlay.appendChild(lightboxContent);
    document.body.appendChild(lightboxOverlay);

    function isSafeImageUrl(url) {
        if (!url) {
            return false;
        }
        try {
            const parsed = new URL(url, window.location.origin);
            return parsed.protocol === 'http:' || parsed.protocol === 'https:';
        } catch (e) {
            return false;
        }
    }

    function closeLightbox() {
        lightboxOverlay.style.display = 'none';
        lightboxImg.removeAttribute('src');
        document.body.style.overflow = '';
    }

    document.addEventListener('click', function (e) {
        const link = e.target.closest('.wpdm-image-lightbox');
        if (!link) {
            return;
        }
        const imgSrc = link.getAttribute('href');
        if (!isSafeImageUrl(imgSrc)) {
            return;
        }
        e.preventDefault();
        const imgAlt = link.querySelector('img')?.getAttribute('alt') || '';
        lightboxImg.src = imgSrc;
        lightboxImg.alt = imgAlt;
        lightboxOverlay.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    });

    lightboxOverlay.addEventListener('click', function (e) {
        if (e.target === lightboxOverlay || e.target === closeBtn) {
            closeLightbox();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && lightboxOverlay.style.display === 'flex') {
            closeLightbox();
        }
    });
});
