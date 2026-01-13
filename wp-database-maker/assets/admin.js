/**
 * Admin JavaScript for WP Database Maker
 */

document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    let fieldCounter = 0;
    const container = document.getElementById('wpdm-fields-container');
    const addBtn = document.getElementById('wpdm-add-field');

    // Helper to hide/show elements
    function toggleDisplay(element, show) {
        if (!element) return;
        element.style.display = show ? 'block' : 'none';
        // Note: slideDown/slideUp animations are removed in favor of instant toggle for performance
    }

    // Add field button click
    if (addBtn) {
        addBtn.addEventListener('click', function (e) {
            e.preventDefault();
            addFieldRow();
        });
    }

    // Delegated Events (Click, Blur, Change)
    document.addEventListener('click', function (e) {
        // Remove field button
        if (e.target.matches('.wpdm-remove-field')) {
            e.preventDefault();
            const row = e.target.closest('.wpdm-field-row');
            if (row) {
                row.remove();
            }
        }
    });

    document.addEventListener('focusout', function (e) {
        // Auto-generate slug from field name
        if (e.target.matches('.wpdm-field-name')) {
            const row = e.target.closest('.wpdm-field-row');
            const slugInput = row.querySelector('.wpdm-field-slug');

            if (slugInput && slugInput.value === '') {
                const name = e.target.value;
                const slug = name.toLowerCase()
                    .replace(/[^a-z0-9]+/g, '_')
                    .replace(/^_+|_+$/g, '');
                slugInput.value = slug;
            }
        }
    });

    document.addEventListener('change', function (e) {
        // Show/hide field-specific options based on type
        if (e.target.matches('.wpdm-field-type')) {
            const row = e.target.closest('.wpdm-field-row');
            const fieldType = e.target.value;

            // Hide all conditional fields
            toggleDisplay(row.querySelector('.wpdm-dropdown-options'), false);
            toggleDisplay(row.querySelector('.wpdm-integer-size'), false);
            toggleDisplay(row.querySelector('.wpdm-decimal-options'), false);
            toggleDisplay(row.querySelector('.wpdm-text-size'), false);

            // Show relevant options
            if (fieldType === 'dropdown') {
                toggleDisplay(row.querySelector('.wpdm-dropdown-options'), true);
            } else if (fieldType === 'integer') {
                toggleDisplay(row.querySelector('.wpdm-integer-size'), true);
            } else if (fieldType === 'number') {
                toggleDisplay(row.querySelector('.wpdm-decimal-options'), true);
            } else if (fieldType === 'text') {
                toggleDisplay(row.querySelector('.wpdm-text-size'), true);
            }
        }
    });

    /**
     * Add a new field row
     */
    function addFieldRow() {
        // Check if there are existing rows to resume counter
        if (fieldCounter === 0) {
            const existingRows = document.querySelectorAll('.wpdm-field-row');
            if (existingRows.length > 0) {
                // Should find max ID to avoid collisions if we were editing existing structure
                // But usually this form starts fresh. If editing, PHP should render rows.
                // For now, let's just increment safely.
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
                        <input type="text" name="fields[${fieldCounter}][name]" class="wpdm-field-slug" required pattern="[a-z0-9_]+" />
                        <small>Lowercase, numbers, underscores only</small>
                    </div>
                    
                    <div class="field-item">
                        <label>Type *</label>
                        <select name="fields[${fieldCounter}][type]" class="wpdm-field-type" required>
                            <option value="text">Text</option>
                            <option value="textarea" selected>Textarea</option>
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
                
                <!-- Integer Size (shown only for integer type) -->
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
                
                <!-- Decimal Options (shown only for number type) -->
                <div class="wpdm-decimal-options" style="display: none; margin-top: 15px;">
                    <label><strong>Decimal Options</strong></label>
                    <div style="margin-top: 8px;">
                        <label style="display: block; margin-bottom: 5px;">
                            Precision (total digits):
                            <input type="number" name="fields[${fieldCounter}][decimal_precision]" 
                                   value="10" min="1" max="65" style="width: 80px;" />
                        </label>
                        <label style="display: block;">
                            Scale (decimal places):
                            <input type="number" name="fields[${fieldCounter}][decimal_scale]" 
                                   value="2" min="0" max="30" style="width: 80px;" />
                        </label>
                        <small>E.g., DECIMAL(10,2) stores up to 99999999.99</small>
                    </div>
                </div>
                
                <!-- Text/VARCHAR Size (shown only for text type) -->
                <div class="wpdm-text-size" style="display: none; margin-top: 15px;">
                    <label><strong>Text Size</strong></label>
                    <select name="fields[${fieldCounter}][text_size]" style="width: 100%;">
                        <option value="50">VARCHAR(50) - Short text</option>
                        <option value="100">VARCHAR(100) - Medium text</option>
                        <option value="255" selected>VARCHAR(255) - Long text</option>
                        <option value="500">VARCHAR(500) - Very long text</option>
                        <option value="TEXT">TEXT - Unlimited size</option>
                    </select>
                </div>
                
                <!-- Dropdown Options (shown only for dropdown type) -->
                <div class="wpdm-dropdown-options" style="display: none; margin-top: 15px;">
                    <label><strong>Dropdown Options</strong> (one per line)</label>
                    <textarea name="fields[${fieldCounter}][options_text]" rows="4" placeholder="Option 1&#10;Option 2&#10;Option 3" style="width: 100%;"></textarea>
                    <small>Each option on a new line</small>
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

    // Add initial field if container is empty
    if (container && container.children.length === 0) {
        addFieldRow();
    }

    // Color Picker Sync
    // Sync native color picker input with text input
    document.addEventListener('input', function (e) {
        if (e.target.matches('.wpdm-color-picker-native')) {
            const group = e.target.closest('.wpdm-color-input-group');
            const textInput = group.querySelector('.wpdm-color-text');
            if (textInput) {
                textInput.value = e.target.value;
            }
        }

        if (e.target.matches('.wpdm-color-text')) {
            const group = e.target.closest('.wpdm-color-input-group');
            const colorInput = group.querySelector('.wpdm-color-picker-native');
            const val = e.target.value;

            // Only update picker if valid hex
            if (colorInput && /^#[0-9A-F]{6}$/i.test(val)) {
                colorInput.value = val;
            }
        }
    });

    // Copy to Clipboard Functionality
    document.addEventListener('click', function (e) {
        if (e.target.matches('.wpdm-copy-btn') || e.target.closest('.wpdm-copy-btn')) {
            const btn = e.target.matches('.wpdm-copy-btn') ? e.target : e.target.closest('.wpdm-copy-btn');
            const text = btn.getAttribute('data-clipboard-text');

            // Copy to clipboard
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function () {
                    // Success feedback
                    const originalText = btn.textContent;
                    btn.textContent = '✓';
                    btn.style.backgroundColor = '#00a32a';
                    btn.style.color = '#fff';

                    setTimeout(function () {
                        btn.textContent = originalText;
                        btn.style.backgroundColor = '';
                        btn.style.color = '';
                    }, 1500);
                }).catch(function (err) {
                    console.error('Could not copy text: ', err);
                    alert('Failed to copy. Please select and copy manually.');
                });
            } else {
                // Fallback for older browsers
                const input = btn.previousElementSibling;
                if (input && input.tagName === 'INPUT') {
                    input.select();
                    try {
                        document.execCommand('copy');
                        const originalText = btn.textContent;
                        btn.textContent = '✓';
                        btn.style.backgroundColor = '#00a32a';
                        btn.style.color = '#fff';

                        setTimeout(function () {
                            btn.textContent = originalText;
                            btn.style.backgroundColor = '';
                            btn.style.color = '';
                        }, 1500);
                    } catch (err) {
                        alert('Failed to copy. Please select and copy manually.');
                    }
                }
            }
        }
    });

    // WordPress Media Uploader for Image Fields
    let mediaUploader;

    document.addEventListener('click', function (e) {
        if (e.target.matches('.wpdm-upload-image-btn') || e.target.closest('.wpdm-upload-image-btn')) {
            e.preventDefault();

            const btn = e.target.matches('.wpdm-upload-image-btn') ? e.target : e.target.closest('.wpdm-upload-image-btn');
            const inputField = btn.previousElementSibling;
            const previewContainer = btn.nextElementSibling;

            // Check for wp object
            if (typeof wp === 'undefined' || !wp.media) {
                alert('WordPress Media Library not loaded.');
                return;
            }

            // If the uploader object has already been created, reopen the dialog
            if (mediaUploader) {
                mediaUploader.open();
                return;
            }

            // Create the media uploader
            mediaUploader = wp.media({
                title: 'Select Image',
                button: {
                    text: 'Use this image'
                },
                multiple: false,
                library: {
                    type: 'image'
                }
            });

            // When an image is selected, run a callback
            mediaUploader.on('select', function () {
                const attachment = mediaUploader.state().get('selection').first().toJSON();

                // Set the image URL in the input field
                inputField.value = attachment.url;

                // Show thumbnail preview
                if (previewContainer) {
                    previewContainer.innerHTML = `
                        <img src="${attachment.url}" style="max-width: 100px; max-height: 100px; display: block; margin-top: 10px;" />
                        <button type="button" class="button wpdm-remove-image-btn" style="margin-top: 5px;">Remove Image</button>
                    `;
                }
            });

            // Open the uploader dialog
            mediaUploader.open();
        }

        // Remove image functionality
        if (e.target.matches('.wpdm-remove-image-btn')) {
            e.preventDefault();
            const previewContainer = e.target.parentElement;
            const uploadBtn = previewContainer.previousElementSibling;
            const inputField = uploadBtn.previousElementSibling;

            // Clear input and preview
            inputField.value = '';
            previewContainer.innerHTML = '';
        }
    });
});