/**
 * Admin JavaScript for WP Database Maker
 *
 * Handles dynamic table creation fields, schema conditional rows,
 * bulk selection, confirmation dialogs, color pickers, clipboard copy,
 * and per-field WordPress Media Uploader (storing attachment IDs).
 */

document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    let fieldCounter = 0;
    const container = document.getElementById('wpdm-fields-container');
    const addBtn = document.getElementById('wpdm-add-field');

    function toggleDisplay(element, show, displayType) {
        if (!element) {
            return;
        }
        element.style.display = show ? (displayType || 'block') : 'none';
    }

    // Add field button in Create Table screen
    if (addBtn) {
        addBtn.addEventListener('click', function (e) {
            e.preventDefault();
            addFieldRow();
        });
    }

    // Delegated click handlers
    document.addEventListener('click', function (e) {
        // Remove field row
        if (e.target.matches('.wpdm-remove-field')) {
            e.preventDefault();
            const row = e.target.closest('.wpdm-field-row');
            if (row) {
                row.remove();
            }
            return;
        }

        // Click-to-select shortcode inputs
        if (e.target.matches('.wpdm-shortcode-input')) {
            e.target.select();
            return;
        }

        // Copy to clipboard button
        const copyBtn = e.target.closest('.wpdm-copy-btn');
        if (copyBtn) {
            const text = copyBtn.getAttribute('data-clipboard-text') || '';
            copyTextWithFeedback(copyBtn, text);
            return;
        }

        // WordPress Media Uploader (per-field instance to avoid cross-field overwrite bug)
        const uploadBtn = e.target.closest('.wpdm-upload-image-btn');
        if (uploadBtn) {
            e.preventDefault();
            openMediaUploaderForField(uploadBtn);
            return;
        }

        // Remove selected image
        if (e.target.matches('.wpdm-remove-image-btn')) {
            e.preventDefault();
            const wrapper = e.target.closest('.wpdm-media-field');
            if (wrapper) {
                const inputField = wrapper.querySelector('.wpdm-image-input');
                const preview = wrapper.querySelector('.wpdm-image-preview');
                if (inputField) {
                    inputField.value = '';
                }
                if (preview) {
                    preview.textContent = '';
                }
            }
        }
    });

    // Confirmation prompts on destructive POST forms
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (form.matches('.wpdm-confirm-form')) {
            const msg = form.getAttribute('data-confirm');
            if (msg && !window.confirm(msg)) {
                e.preventDefault();
            }
            return;
        }

        // Confirm bulk delete
        if (form.id === 'wpdm-bulk-form') {
            const actionSelect = document.getElementById('wpdm-bulk-action-selector');
            const checked = document.querySelectorAll('.wpdm-record-checkbox:checked');
            if (!actionSelect || !actionSelect.value) {
                e.preventDefault();
                return;
            }
            if (checked.length === 0) {
                e.preventDefault();
                return;
            }
            if (actionSelect.value === 'delete') {
                if (!window.confirm('Are you sure you want to permanently delete the selected records?')) {
                    e.preventDefault();
                }
            }
        }
    });

    // Select-all checkbox for bulk actions
    const selectAll = document.getElementById('wpdm-select-all');
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            document.querySelectorAll('.wpdm-record-checkbox').forEach(function (cb) {
                cb.checked = selectAll.checked;
            });
        });
    }

    // Auto-generate column slug from field label
    document.addEventListener('focusout', function (e) {
        if (e.target.matches('.wpdm-field-name')) {
            const row = e.target.closest('.wpdm-field-row');
            const slugInput = row ? row.querySelector('.wpdm-field-slug') : null;
            if (slugInput && slugInput.value === '') {
                slugInput.value = e.target.value
                    .toLowerCase()
                    .replace(/[^a-z0-9]+/g, '_')
                    .replace(/^_+|_+$/g, '')
                    .slice(0, 48);
            }
        }
    });

    // Conditional fields in Create Table form
    document.addEventListener('change', function (e) {
        if (e.target.matches('.wpdm-field-type')) {
            const row = e.target.closest('.wpdm-field-row');
            if (!row) {
                return;
            }
            const fieldType = e.target.value;
            toggleDisplay(row.querySelector('.wpdm-dropdown-options'), fieldType === 'dropdown');
            toggleDisplay(row.querySelector('.wpdm-integer-size'), fieldType === 'integer');
            toggleDisplay(row.querySelector('.wpdm-decimal-options'), fieldType === 'number');
            toggleDisplay(row.querySelector('.wpdm-text-size'), fieldType === 'text');
        }
    });

    // Conditional rows in Schema Add/Edit Form
    function syncSchemaConditionalRows() {
        const typeSelect = document.querySelector('.wpdm-schema-type-select');
        if (!typeSelect) {
            return;
        }
        const selected = typeSelect.value;
        document.querySelectorAll('.wpdm-cond-row').forEach(function (row) {
            const matches = row.classList.contains('wpdm-cond-' + selected);
            row.style.display = matches ? 'table-row' : 'none';
        });
    }

    const schemaTypeSelect = document.querySelector('.wpdm-schema-type-select');
    if (schemaTypeSelect) {
        schemaTypeSelect.addEventListener('change', syncSchemaConditionalRows);
        syncSchemaConditionalRows();
    }

    // Color picker <-> hex input sync
    document.addEventListener('input', function (e) {
        if (e.target.matches('.wpdm-color-picker-native')) {
            const group = e.target.closest('.wpdm-color-input-group');
            const textInput = group ? group.querySelector('.wpdm-color-text') : null;
            if (textInput) {
                textInput.value = e.target.value;
            }
        }

        if (e.target.matches('.wpdm-color-text')) {
            const group = e.target.closest('.wpdm-color-input-group');
            const colorInput = group ? group.querySelector('.wpdm-color-picker-native') : null;
            if (colorInput && /^#[0-9A-F]{6}$/i.test(e.target.value)) {
                colorInput.value = e.target.value;
            }
        }
    });

    function copyTextWithFeedback(btn, text) {
        function showSuccess() {
            const originalText = btn.textContent;
            btn.textContent = '✓';
            btn.classList.add('wpdm-copy-success');
            setTimeout(function () {
                btn.textContent = originalText;
                btn.classList.remove('wpdm-copy-success');
            }, 1500);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(showSuccess).catch(function () {
                window.alert('Failed to copy. Please select and copy manually.');
            });
            return;
        }

        const input = btn.previousElementSibling;
        if (input && input.tagName === 'INPUT') {
            input.select();
            try {
                document.execCommand('copy');
                showSuccess();
            } catch (err) {
                window.alert('Failed to copy. Please select and copy manually.');
            }
        }
    }

    function openMediaUploaderForField(btn) {
        if (typeof wp === 'undefined' || !wp.media) {
            window.alert('WordPress Media Library not loaded.');
            return;
        }

        const wrapper = btn.closest('.wpdm-media-field');
        const inputField = wrapper ? wrapper.querySelector('.wpdm-image-input') : btn.previousElementSibling;
        const previewContainer = wrapper ? wrapper.querySelector('.wpdm-image-preview') : btn.nextElementSibling;

        // Create a fresh frame bound to this specific field so multiple image fields never collide.
        const frame = wp.media({
            title: 'Select Image',
            button: { text: 'Use this image' },
            multiple: false,
            library: { type: 'image' }
        });

        frame.on('select', function () {
            const attachment = frame.state().get('selection').first().toJSON();
            // Store attachment ID (WP 7.1+ AVIF/HEIC/srcset compatible); fallback to URL if unavailable.
            if (inputField) {
                inputField.value = attachment.id ? String(attachment.id) : (attachment.url || '');
            }

            if (previewContainer && attachment.url) {
                previewContainer.textContent = '';
                const img = document.createElement('img');
                img.src = (attachment.sizes && attachment.sizes.thumbnail) ? attachment.sizes.thumbnail.url : attachment.url;
                img.alt = attachment.alt || '';
                img.className = 'wpdm-preview-thumb';

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'button wpdm-remove-image-btn';
                removeBtn.textContent = 'Remove Image';

                previewContainer.appendChild(img);
                previewContainer.appendChild(removeBtn);
            }
        });

        frame.open();
    }

    function addFieldRow() {
        if (fieldCounter === 0) {
            const existingRows = document.querySelectorAll('.wpdm-field-row');
            if (existingRows.length > 0) {
                fieldCounter = existingRows.length;
            }
        }

        fieldCounter++;

        const fieldHTML = `
            <div class="wpdm-field-row" data-field-id="${fieldCounter}">
                <h4>Field #${fieldCounter}</h4>
                <a href="#" class="wpdm-remove-field" title="Remove Field">✕</a>

                <div class="field-group">
                    <div class="field-item">
                        <label>Label *</label>
                        <input type="text" name="fields[${fieldCounter}][label]" class="wpdm-field-name" required />
                    </div>

                    <div class="field-item">
                        <label>Column Name (Slug) *</label>
                        <input type="text" name="fields[${fieldCounter}][name]" class="wpdm-field-slug" required pattern="[a-z0-9_]+" maxlength="48" />
                        <small>Lowercase, numbers, underscores only</small>
                    </div>

                    <div class="field-item">
                        <label>Type *</label>
                        <select name="fields[${fieldCounter}][type]" class="wpdm-field-type" required>
                            <option value="text" selected>Text</option>
                            <option value="textarea">Textarea</option>
                            <option value="number">Number (Decimal)</option>
                            <option value="integer">Integer</option>
                            <option value="email">Email</option>
                            <option value="url">URL</option>
                            <option value="date">Date</option>
                            <option value="image">Image</option>
                            <option value="checkbox">Checkbox</option>
                            <option value="dropdown">Dropdown</option>
                        </select>
                    </div>
                </div>

                <div class="wpdm-integer-size" style="display: none; margin-top: 15px;">
                    <label><strong>Integer Size</strong></label>
                    <select name="fields[${fieldCounter}][integer_size]" style="width: 100%;">
                        <option value="TINYINT">TINYINT (-128 to 127)</option>
                        <option value="SMALLINT">SMALLINT (-32K to 32K)</option>
                        <option value="MEDIUMINT">MEDIUMINT (-8M to 8M)</option>
                        <option value="INT">INT (-2B to 2B)</option>
                        <option value="BIGINT" selected>BIGINT (default, very large)</option>
                    </select>
                </div>

                <div class="wpdm-decimal-options" style="display: none; margin-top: 15px;">
                    <label><strong>Decimal Options</strong></label>
                    <div style="margin-top: 8px;">
                        <label style="display: block; margin-bottom: 5px;">
                            Precision (total digits):
                            <input type="number" name="fields[${fieldCounter}][decimal_precision]" value="10" min="1" max="65" style="width: 80px;" />
                        </label>
                        <label style="display: block;">
                            Scale (decimal places):
                            <input type="number" name="fields[${fieldCounter}][decimal_scale]" value="2" min="0" max="30" style="width: 80px;" />
                        </label>
                    </div>
                </div>

                <div class="wpdm-text-size" style="margin-top: 15px;">
                    <label><strong>Text Size</strong></label>
                    <select name="fields[${fieldCounter}][text_size]" style="width: 100%;">
                        <option value="50">VARCHAR(50) - Short text</option>
                        <option value="100">VARCHAR(100) - Medium text</option>
                        <option value="255" selected>VARCHAR(255) - Long text</option>
                        <option value="500">VARCHAR(500) - Very long text</option>
                        <option value="TEXT">TEXT - Unlimited size</option>
                    </select>
                </div>

                <div class="wpdm-dropdown-options" style="display: none; margin-top: 15px;">
                    <label><strong>Dropdown Options</strong> (one per line)</label>
                    <textarea name="fields[${fieldCounter}][options_text]" rows="4" placeholder="Option 1&#10;Option 2&#10;Option 3" style="width: 100%;"></textarea>
                </div>

                <div class="checkbox-group">
                    <label>
                        <input type="checkbox" name="fields[${fieldCounter}][is_displayable]" value="1" checked />
                        Displayable (Show on Frontend)
                    </label>
                    <label>
                        <input type="checkbox" name="fields[${fieldCounter}][is_searchable]" value="1" checked />
                        Searchable (Include in search)
                    </label>
                    <label>
                        <input type="checkbox" name="fields[${fieldCounter}][is_required]" value="1" />
                        <strong>Required</strong> (NOT NULL)
                    </label>
                </div>
            </div>
        `;

        if (container) {
            container.insertAdjacentHTML('beforeend', fieldHTML);
        }
    }

    if (container && container.children.length === 0) {
        addFieldRow();
    }
});
