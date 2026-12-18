// dynamic-content-gutenberg.js
// Gutenberg Block Editor support for Dynamic Post plugin (v8.0)

(function() {
    'use strict';

    const { registerPlugin } = wp.plugins;
    const { PluginBlockSettingsMenuItem } = wp.editPost;
    const { select, dispatch } = wp.data;
    const { createBlock } = wp.blocks;

    // Get the dropdown items passed from PHP
    const items = dynamicPostData.items || [];

    function insertDynamicContent(selectedValue) {
        if (!selectedValue) return;

        const baseUrl = 'https://www.dynamicontent.net/dcv2/' + selectedValue;
        const separator = selectedValue.indexOf('?') > -1 ? '&' : '?';
        const uniqueId = 's2ccontentframe-' + Date.now();
        const fullUrl = baseUrl + separator + 'key=[DCS2CKEY]';

        const iframeHTML = `<p><iframe id="${uniqueId}" src="${fullUrl}" width="100%" height="600" frameborder="0" scrolling="no"></iframe></p>`;
        const linkHTML = `<p>&lt;--- <a href="/news-tools/">News & Tools</a></p>`;

        const block = createBlock('core/html', {
            content: iframeHTML + linkHTML
        });

        const editor = select('core/block-editor');
        const selectedBlockClientId = editor.getSelectedBlockClientId();

        if (selectedBlockClientId) {
            dispatch('core/block-editor').insertBlocks(block, undefined, selectedBlockClientId);
        } else {
            dispatch('core/block-editor').insertBlocks(block);
        }
    }

    // Register a menu item in the block toolbar (top right of selected block)
    registerPlugin('dynamic-post-gutenberg', {
        render: () => {
            return wp.element.createElement(
                PluginBlockSettingsMenuItem,
                {
                    icon: 'insert',
                    label: 'Insert Dynamic Content',
                    onClick: () => {
                        // Simple prompt-style dropdown using browser confirm/select for now
                        let optionsHTML = '<option value="">--- Select Item ---</option>';

                        let currentGroup = '';
                        items.forEach(item => {
                            if (item.group && item.group !== currentGroup) {
                                optionsHTML += `<optgroup label="--- ${item.group} ---"></optgroup>`;
                                currentGroup = item.group;
                            }
                            if (item.text && item.value) {
                                optionsHTML += `<option value="${item.value}">${item.text}</option>`;
                            }
                        });

                        const selectHTML = `<select id="dynamic-content-select" style="width:100%;padding:8px;">${optionsHTML}</select>`;

                        const result = prompt('Select Dynamic Content to insert:\n\n' + 
                            'Paste this into a Custom HTML block or use the dropdown below (basic version):\n\n' +
                            selectHTML);

                        // This is a simple fallback – full rich dropdown coming in next step if needed
                        if (result && result.indexOf('value=') > -1) {
                            // Very basic parsing for now
                            console.log('Selected via prompt – full rich UI coming soon');
                        }
                    }
                }
            );
        }
    });

    console.log('✅ Dynamic Post Gutenberg support loaded');
})();