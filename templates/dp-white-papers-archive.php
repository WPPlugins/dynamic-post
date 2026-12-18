<?php
/**
 * Dynamic Post — public White Papers archive template.
 *
 * Loaded via template_include (see Post_Type_Dynamic_Post::dp_wp_archive_template)
 * ONLY on the dp_white_paper post-type archive, and ONLY when White Papers are
 * available (Enterprise + toggle). It keeps the active theme's header/footer so the
 * archive matches the rest of the site.
 *
 * The body HTML was already built by the plugin (published native + adopted papers
 * via the shared card renderer, or an empty-state message) and stashed in the static
 * Post_Type_Dynamic_Post::$dp_wp_archive_html. This template only echoes it: it runs
 * no queries, writes nothing, and can never hide or delete a paper.
 *
 * @package DynamicPost
 */

if (!defined('ABSPATH')) { exit; }

get_header();

$dp_wp_archive_html = '';
if (class_exists('Post_Type_Dynamic_Post') && isset(Post_Type_Dynamic_Post::$dp_wp_archive_html)) {
    $dp_wp_archive_html = Post_Type_Dynamic_Post::$dp_wp_archive_html;
}
?>
<div class="dp-wp-archive-wrap" style="max-width:900px;margin:40px auto;padding:0 20px;">
    <header class="dp-wp-archive-header" style="margin-bottom:26px;">
        <h1 style="margin:0;font-size:28px;line-height:1.25;"><?php echo esc_html(post_type_archive_title('', false)); ?></h1>
    </header>
    <?php
    // $dp_wp_archive_html is plugin-built markup. Every dynamic field inside it is
    // already escaped at build time (dp_wp_render_card uses esc_url / esc_html /
    // esc_attr; the empty-state links use esc_url). It is intentionally echoed as HTML.
    echo $dp_wp_archive_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    ?>
</div>
<?php
get_footer();