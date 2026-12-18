<?php
if (!defined('ABSPATH')) exit;

class Dynamic_Content_Elementor_Widget extends \Elementor\Widget_Base {

    public function get_name() {
        return 'dynamic_content_widget';
    }

    public function get_title() {
        return 'Dynamic Content +';
    }

    public function get_icon() {
        return 'eicon-code';
    }

    // === Shared dropdown source =========================================
    // Pull the SAME list the Classic and Gutenberg pickers use, without
    // instantiating the whole 22k-line main class in the editor (its
    // constructor registers hooks/CPTs -- too heavy and risky to spin up
    // just to read a static array). We read the method statically when we
    // can; if that isn't possible we degrade to an empty list rather than
    // fatally erroring the Elementor editor.
    private function dc_get_items() {
        if (class_exists('Post_Type_Dynamic_Post')
            && method_exists('Post_Type_Dynamic_Post', 'get_excel_dropdown_items_data')) {
            // get_excel_dropdown_items_data() is a normal (non-static) instance
            // method whose body is a pure "return array(...)" and uses no $this
            // state. We must NOT call it statically -- on PHP 8 calling a
            // non-static method statically is a fatal Error, which is what made
            // the Elementor widget render as an empty gray box with no controls.
            // We also do NOT want "new Post_Type_Dynamic_Post()", whose
            // constructor registers hooks/CPTs (heavy + risky in the editor).
            // ReflectionClass::newInstanceWithoutConstructor() gives us a bare
            // instance with NO constructor side effects, on which a normal
            // instance call is valid and side-effect free.
            try {
                $ref = new ReflectionClass('Post_Type_Dynamic_Post');
                $obj = $ref->newInstanceWithoutConstructor();
                $items = $obj->get_excel_dropdown_items_data();
                if (is_array($items)) {
                    return $items;
                }
            } catch (\Throwable $e) {
                // Fall through to the empty list below rather than breaking
                // the Elementor editor if anything unexpected happens.
            }
        }
        return array();
    }

    protected function register_controls() {
        $this->start_controls_section(
            'content_section',
            [
                'label' => 'Dynamic Content',
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        // Get the same dropdown data the other editors use.
        $items = $this->dc_get_items();

        $options = [];
        foreach ($items as $item) {
            if (!empty($item['text']) && !empty($item['value'])) {
                $options[$item['value']] = $item['text'];
            }
        }

        $this->add_control(
            'dynamic_item',
            [
                'label' => 'Select Content',
                'type' => \Elementor\Controls_Manager::SELECT2,
                'options' => $options,
                'default' => 'calcs.php?set=1',
            ]
        );

        $this->end_controls_section();
    }
    // === Show widget under General category in Elementor ===
    public function get_categories() {
        return [ 'general' ];
    }

    protected function render() {
        $settings = $this->get_settings_for_display();
        $selected = isset($settings['dynamic_item']) ? $settings['dynamic_item'] : '';

        if (empty($selected)) return;

        // IMPORTANT: keep the [DCS2CKEY] placeholder in the output. The plugin
        // swaps [DCS2CKEY] for the real site key elsewhere, the same way the
        // Classic and Gutenberg inserts do. Do NOT bake a key in here -- that
        // would either ship a wrong/empty key or leak one site's key. (When the
        // canonical dynamic_post_dc_key setting lands, the central swap handles
        // it; this widget stays placeholder-only.)
        $base_url  = 'https://www.dynamicontent.net/dcv2/' . $selected;
        $separator = (strpos($selected, '?') !== false) ? '&' : '?';
        $full_url  = $base_url . $separator . 'key=[DCS2CKEY]';

        // Build a unique id like the other inserts (s2ccontentframe-...).
        $frame_id = 's2ccontentframe-' . uniqid();

        // NOTE: we deliberately do NOT esc_url() the src, because esc_url()
        // strips the square brackets in the [DCS2CKEY] placeholder and would
        // break the downstream key replacement. The URL is built entirely from
        // a fixed base plus a value chosen from our own controlled dropdown, so
        // there is no user-supplied free text here. We escape the attribute
        // instead, which preserves the brackets.
        echo '<div class="dynamic-content-elementor">';
        echo '<iframe id="' . esc_attr($frame_id) . '" src="' . esc_attr($full_url) . '" width="100%" height="600" frameborder="0" scrolling="no"></iframe>';
        echo '<p>&lt;--- <a href="/news-tools/">News &amp; Tools</a></p>';
        echo '</div>';
    }
}