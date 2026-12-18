// dynamic-content-gutenberg.js
// Gutenberg Block Editor support for Dynamic Post plugin (v10.3)
//
// Primary surface: a "Dynamic Content" panel in the editor's Settings sidebar
// (right-hand column, under the Post tab, below the core panels). It shows the
// same grouped list the Classic-editor TinyMCE button uses, with an Insert
// button. Choosing an item and clicking Insert drops a Custom HTML block
// containing the Dynamic Content iframe. The panel stays open after inserting
// (with a brief "Inserted ✓") so it's reusable.
//
// Fallback: if the sidebar-panel API isn't available on this WordPress, we fall
// back to the older ⋮ block-options menu item so there is always a working entry
// point. Nothing is ever lost.
//
// Safe by design:
//   - Bails out cleanly if the block-editor globals aren't present (e.g. on a
//     Classic-only editor screen), so it never throws there.
//   - Prefers the current wp.editor.* APIs and falls back to wp.editPost.* on
//     older WordPress, so it works on new and older installs without firing the
//     6.6 deprecation notice on current sites.
//   - The inserted markup (iframe id, [DCS2CKEY] placeholder, URL shape, the
//     News & Tools link) is identical to the original, preserving the contract
//     with the front-end key replacement and the iframe resizer.

(function () {
    'use strict';

    // --- Guard: only run inside the block editor. ---------------------------
    if (!window.wp || !wp.plugins || !wp.element || !wp.data || !wp.blocks || !wp.components) {
        return;
    }

    // Prefer current APIs (wp.editor), fall back to deprecated (wp.editPost).
    var editorPkg = wp.editor || {};
    var editPostPkg = wp.editPost || {};
    var PluginDocumentSettingPanel =
        editorPkg.PluginDocumentSettingPanel ||
        editPostPkg.PluginDocumentSettingPanel;
    var PluginBlockSettingsMenuItem =
        editorPkg.PluginBlockSettingsMenuItem ||
        editPostPkg.PluginBlockSettingsMenuItem;

    // If neither a sidebar panel nor a menu item is available, there's no entry
    // point at all — bail rather than throw.
    if (!PluginDocumentSettingPanel && !PluginBlockSettingsMenuItem) {
        return;
    }

    var registerPlugin = wp.plugins.registerPlugin;
    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var useState = wp.element.useState;
    var Modal = wp.components.Modal;
    var Button = wp.components.Button;
    var select = wp.data.select;
    var dispatch = wp.data.dispatch;
    var createBlock = wp.blocks.createBlock;

    // Items passed from PHP (group / text / value). Guard if not localized.
    var items = (window.dynamicPostData && dynamicPostData.items) || [];

    // --- Insertion: builds the iframe + link and inserts a Custom HTML block.
    // Markup is intentionally identical to the original implementation.
    function insertDynamicContent(selectedValue) {
        if (!selectedValue) { return; }

        var baseUrl = 'https://www.dynamicontent.net/dcv2/' + selectedValue;
        var separator = selectedValue.indexOf('?') > -1 ? '&' : '?';
        var uniqueId = 's2ccontentframe-' + Date.now();
        var fullUrl = baseUrl + separator + 'key=[DCS2CKEY]';

        var iframeHTML = '<p><iframe id="' + uniqueId + '" src="' + fullUrl + '" width="100%" height="600" frameborder="0" scrolling="no"></iframe></p>';
        var linkHTML = '<p>&lt;--- <a href="/news-tools/">News & Tools</a></p>';

        var block = createBlock('core/html', {
            content: iframeHTML + linkHTML
        });

        var editor = select('core/block-editor');
        var selectedBlockClientId = editor ? editor.getSelectedBlockClientId() : null;

        if (selectedBlockClientId) {
            dispatch('core/block-editor').insertBlocks(block, undefined, selectedBlockClientId);
        } else {
            dispatch('core/block-editor').insertBlocks(block);
        }
    }

    // --- Build the grouped <option>/<optgroup> tree for the picker. ----------
    function buildSelectChildren() {
        var children = [el('option', { key: 'placeholder', value: '' }, '--- Select Item ---')];
        var group = null;
        var buf = [];

        function flush() {
            if (group !== null && buf.length) {
                children.push(el('optgroup', { key: 'grp-' + group, label: group }, buf.slice()));
            }
            buf = [];
        }

        items.forEach(function (item, i) {
            if (item.group && item.group !== group) {
                flush();
                group = item.group;
            }
            if (item.text && item.value) {
                var opt = el('option', { key: 'opt-' + i, value: item.value }, item.text);
                if (group === null) {
                    children.push(opt);
                } else {
                    buf.push(opt);
                }
            }
        });
        flush();

        return children;
    }

    // A reusable select element bound to a value + setter.
    function pickerSelect(value, setValue) {
        return el('select',
            {
                value: value,
                onChange: function (e) { setValue(e.target.value); },
                style: { width: '100%', padding: '8px', marginBottom: '10px' }
            },
            buildSelectChildren()
        );
    }

    // === PRIMARY UI: the Settings-sidebar panel. ============================
    function DynamicContentPanel() {
        var valueState = useState('');
        var value = valueState[0];
        var setValue = valueState[1];

        // Brief "Inserted ✓" confirmation; the panel stays open and resets so a
        // second item can be inserted right away.
        var doneState = useState(false);
        var justInserted = doneState[0];
        var setJustInserted = doneState[1];

        function doInsert() {
            if (!value) { return; }
            insertDynamicContent(value);
            setValue('');
            setJustInserted(true);
            setTimeout(function () { setJustInserted(false); }, 2500);
        }

        return el(
            PluginDocumentSettingPanel,
            {
                name: 'dynamic-post-dc-panel',
                title: 'Dynamic Content',
                className: 'dynamic-post-dc-panel'
            },
            el('p', { style: { marginTop: 0, fontSize: '12px', color: '#555' } },
                'Pick an item to embed. The current site key is inserted automatically.'),
            pickerSelect(value, setValue),
            el('div',
                { style: { display: 'flex', alignItems: 'center', gap: '10px' } },
                el(Button, { variant: 'primary', disabled: !value, onClick: doInsert }, 'Insert'),
                justInserted
                    ? el('span', { style: { color: '#1e7e34', fontSize: '13px', fontWeight: 600 } }, 'Inserted \u2713')
                    : null
            )
        );
    }

    // === FALLBACK UI: ⋮ block-options menu item + modal. ====================
    // Only used when the sidebar-panel API isn't available on this WordPress.
    function DynamicContentMenuItem() {
        var openState = useState(false);
        var isOpen = openState[0];
        var setOpen = openState[1];

        var valueState = useState('');
        var value = valueState[0];
        var setValue = valueState[1];

        function close() {
            setOpen(false);
            setValue('');
        }

        function doInsert() {
            if (value) { insertDynamicContent(value); }
            close();
        }

        return el(
            Fragment,
            null,
            el(PluginBlockSettingsMenuItem, {
                icon: 'insert',
                label: 'Insert Dynamic Content',
                onClick: function () { setOpen(true); }
            }),
            isOpen && el(
                Modal,
                { title: 'Insert Dynamic Content', onRequestClose: close },
                el('p', { style: { marginTop: 0 } },
                    'Choose an item to embed. The current site key is inserted automatically.'),
                pickerSelect(value, setValue),
                el('div',
                    { style: { display: 'flex', gap: '8px', justifyContent: 'flex-end' } },
                    el(Button, { variant: 'secondary', onClick: close }, 'Cancel'),
                    el(Button, { variant: 'primary', disabled: !value, onClick: doInsert }, 'Insert')
                )
            )
        );
    }

    // Register the best available surface: panel preferred, menu item fallback.
    registerPlugin('dynamic-post-gutenberg', {
        render: PluginDocumentSettingPanel ? DynamicContentPanel : DynamicContentMenuItem
    });

    console.log('✅ Dynamic Post Gutenberg support loaded (v10.3)');
})();