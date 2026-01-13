/**
 * Frontend JavaScript for WP Database Maker
 * Handles column resizing functionality
 */

document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    // Column Resizing
    const tables = document.querySelectorAll('[class*="wpdm-table-"]');

    tables.forEach(function (table) {
        const headers = table.querySelectorAll('th.wpdm-resizable');
        const tableSlug = table.className.match(/wpdm-table-([^\s]+)/)[1];

        headers.forEach(function (th) {
            const handle = th.querySelector('.wpdm-resize-handle');
            if (!handle) return;

            let isResizing = false;
            let startX = 0;
            let startWidth = 0;

            handle.addEventListener('mousedown', function (e) {
                isResizing = true;
                startX = e.pageX;
                startWidth = th.offsetWidth;
                handle.classList.add('resizing');

                // Prevent text selection while resizing
                document.body.style.userSelect = 'none';
                document.body.style.cursor = 'col-resize';

                e.preventDefault();
            });

            document.addEventListener('mousemove', function (e) {
                if (!isResizing) return;

                const diff = e.pageX - startX;
                const newWidth = startWidth + diff;

                // Minimum width of 50px
                if (newWidth >= 50) {
                    th.style.width = newWidth + 'px';
                }
            });

            document.addEventListener('mouseup', function () {
                if (isResizing) {
                    isResizing = false;
                    handle.classList.remove('resizing');
                    document.body.style.userSelect = '';
                    document.body.style.cursor = '';

                    // Save column widths to localStorage
                    saveColumnWidths(table, tableSlug);
                }
            });
        });

        // Load saved column widths
        loadColumnWidths(table, tableSlug);
    });

    /**
     * Save column widths to localStorage
     */
    function saveColumnWidths(table, slug) {
        const headers = table.querySelectorAll('th.wpdm-resizable');
        const widths = {};

        headers.forEach(function (th, index) {
            const label = th.querySelector('a')?.textContent.trim() || `col_${index}`;
            widths[label] = th.offsetWidth;
        });

        localStorage.setItem(`wpdm_col_widths_${slug}`, JSON.stringify(widths));
    }

    /**
     * Load column widths from localStorage
     */
    function loadColumnWidths(table, slug) {
        const saved = localStorage.getItem(`wpdm_col_widths_${slug}`);
        if (!saved) return;

        try {
            const widths = JSON.parse(saved);
            const headers = table.querySelectorAll('th.wpdm-resizable');

            headers.forEach(function (th) {
                const label = th.querySelector('a')?.textContent.trim();
                if (label && widths[label]) {
                    th.style.width = widths[label] + 'px';
                }
            });
        } catch (e) {
            console.error('Error loading column widths:', e);
        }
    }

    // Simple Lightbox for Images
    const lightboxOverlay = document.createElement('div');
    lightboxOverlay.className = 'wpdm-lightbox-overlay';
    lightboxOverlay.innerHTML = `
        <div class="wpdm-lightbox-content">
            <span class="wpdm-lightbox-close">&times;</span>
            <img src="" alt="" class="wpdm-lightbox-image" />
        </div>
    `;
    document.body.appendChild(lightboxOverlay);

    // Lightbox open
    document.addEventListener('click', function (e) {
        if (e.target.closest('.wpdm-image-lightbox')) {
            e.preventDefault();
            const link = e.target.closest('.wpdm-image-lightbox');
            const imgSrc = link.getAttribute('href');
            const imgAlt = link.querySelector('img')?.getAttribute('alt') || '';

            const lightboxImg = lightboxOverlay.querySelector('.wpdm-lightbox-image');
            lightboxImg.src = imgSrc;
            lightboxImg.alt = imgAlt;

            lightboxOverlay.style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }
    });

    // Lightbox close
    function closeLightbox() {
        lightboxOverlay.style.display = 'none';
        document.body.style.overflow = '';
    }

    lightboxOverlay.addEventListener('click', function (e) {
        if (e.target === lightboxOverlay || e.target.classList.contains('wpdm-lightbox-close')) {
            closeLightbox();
        }
    });

    // ESC key to close
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && lightboxOverlay.style.display === 'flex') {
            closeLightbox();
        }
    });
});
