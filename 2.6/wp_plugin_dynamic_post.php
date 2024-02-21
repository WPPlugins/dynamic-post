<?php
error_reporting(0);
/*
Plugin Name: Dynamic Post
Plugin URI: https://www.service2client.com/dynamicpost
Description: Auto post Service2Clients Dynamic Content articles to your blog on a monthly basis.
Version: 2.6
Author: Service2Client
Author URI: https://www.service2client.com
License: GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

//error_reporting(E_ALL ^ E_NOTICE);
//error_reporting(E_ALL);

$pluginpath= plugin_dir_url(__FILE__);
define('PLUGIN_PATH_DP', $pluginpath );

if(!class_exists("WP_Plugin_Dynamic_Post"))
{
    class WP_Plugin_Dynamic_Post
    {
        /**
         * Construct the plugin object
        */
        public function __construct()
        {
            // register actions
            // Initialize Settings
            require_once plugin_dir_path(__FILE__)."settings.php";
            $WP_Plugin_Dynamic_Post_Settings = new WP_Plugin_Dynamic_Post_Settings();

            // Register custom post type dynamic post
            require_once(sprintf("%s/post-types/post_type_dynamic_post.php", dirname(__FILE__)));
            $Post_Type_Dynamic_Post = new Post_Type_Dynamic_Post();

            $plugin = plugin_basename(__FILE__);
            add_filter("plugin_action_links_$plugin", array( $this, 'plugin_settings_link' ));
        }
        // END public function __construct

        /**
         * Activate the plugin
        */
        public static function activate()
        {
            // Do nothing
        }
        // END public static function activate

        /**
         * Deactivate the plugin
        */
        public static function deactivate()
        {
            // Do nothing
        }
        // END public static function deactivate

        // Add the settings link to the plugins page
        function plugin_settings_link($links)
        {
            $settings_link = '<a href="admin.php?page=dynamic_post">Settings</a>';
            array_unshift($links, $settings_link);
            return $links;
        }


    }
    // END class WP_Plugin_Dynamic_Post
}
// END if(!class_exists('WP_Plugin_Dynamic_Post'))


if(class_exists('WP_Plugin_Dynamic_Post'))
{
    // Installation and uninstallation hooks
    register_activation_hook(__FILE__, array('WP_Plugin_Dynamic_Post', 'activate'));
    register_deactivation_hook(__FILE__, array('WP_Plugin_Dynamic_Post', 'deactivate'));

    // instantiate the plugin class
    $wp_plugin_dynamic_post = new WP_Plugin_Dynamic_Post();
}

// Function to include Plugin Admin CSS & JS
function include_dynamic_post_scripts_for_backend()
{
    wp_enqueue_style('dc-style', PLUGIN_PATH_DP. 'assets/css/dc-style.css');
	wp_enqueue_style('bootstrap', PLUGIN_PATH_DP . 'assets/css/bootstrap.css');
	wp_enqueue_style('font-awesome', PLUGIN_PATH_DP. 'assets/css/font-awesome.css');
	wp_enqueue_style('bootstrap-toggle.min', PLUGIN_PATH_DP. 'assets/css/bootstrap-toggle.min.css');
	wp_enqueue_script('bootstrap-toggle.min', PLUGIN_PATH_DP . 'assets/js/bootstrap-toggle.min.js');
	wp_enqueue_script('bootstrap', PLUGIN_PATH_DP . 'assets/js/bootstrap.js');
}

function include_dynamic_post_scripts_for_frontend(){
    wp_register_style( 'dc-frontend-stlye', PLUGIN_PATH_DP. 'assets/css/dc-frontend-style.css');
    wp_enqueue_style( 'dc-frontend-stlye' );
}
add_action( 'wp_enqueue_scripts', 'include_dynamic_post_scripts_for_frontend' );

//Function to display Custom CSS
add_action( 'wp_head', 'display_custom_css' );
function display_custom_css()
{
    $custom_css = get_option( 'content_css' );
    if ( ! empty( $custom_css ) )
    { ?>
        <style type="text/css">
            <?php
                echo '/* Custom CSS */' . "\n";
                echo $custom_css;
            ?>
        </style>
    <?php
    }
}

//Function to Hide Images inside the post content
add_action( 'wp_head', 'display_custom_css_to_hide_image' );
function display_custom_css_to_hide_image()
{
    $class_nnnew = new Post_Type_Dynamic_Post;
    $value_api = $class_nnnew->get_api_type();
    if($value_api == 'Full API Key'){
        $hide_images = get_option( 'hide_images' );
        if ( $hide_images == 1 )
        { ?>
            <style type="text/css">
                <?php echo '/* Hide Content Image Custom CSS */' . "\n"; ?>
                img.S2CDCImage { display: none; }
            </style>
        <?php
        }

        $featured = get_option( 'feat_ured' );
        if ( $featured == 1 )
        { ?>
            <style type="text/css">
                <?php echo '/* Hide Featured Image Custom CSS */' . "\n"; ?>
                img.dc_img_fea { display: none; }
            </style>
        <?php
        }
    }
}

//Function to add Meta Data in Header
add_action( 'wp_head', 'meta_keywords_and_desc' );
function meta_keywords_and_desc()
{
    global $post;
    $hide_metadata = get_option( 'hide_metadata' );
    if (is_single()||is_page())
    {
        if ( $hide_metadata == "" )
        {
            if(get_post_meta($post->ID,'meta_keywords',true) != '')
            {
                echo '<meta name="keywords" content="'.get_post_meta($post->ID,'meta_keywords',true).'">';
            }
            if(get_post_meta($post->ID,'meta_description',true) != '')
            {
                echo '<meta name="description" content="'.get_post_meta($post->ID,'meta_description',true).'">';
            }
        }
    }
}
function wpse8170_get_posts_count() {
    global $wp_query;
    return $wp_query->post_count;
}

//Function to Add disclaimer text after post content
add_action( 'wp_footer', 'display_disclaimer_summary' );
function display_disclaimer_summary($content)
{
    global $post;

    if ( is_page() )
    {
        if( isset($post->post_content) )
        {
            if( has_shortcode( $post->post_content, 'dynamic-post') || has_shortcode( $post->post_content, 'dynamic-posts') )
            {
                $array_to = array('\'',"\\",'<script>','</script>','<p>');
                $array_with = array('"','','','','<p class="disc">');
                $get_disclaimer_summary =  str_replace($array_to, $array_with, get_option( 'disclaimer_summary' ));

                if (have_posts()) :

                    echo '<script>';
                    echo "var get_disclaimer_summary = '$get_disclaimer_summary';";
                    echo 'jQuery( ".articles" ).';
                    echo "append(get_disclaimer_summary)";
                    echo '</script>';

                endif;
            }
        }
    }
    return $content;
}

//Function to display disclaimer article after individual post content
add_filter('the_content', 'display_disclaimer_article_after_individual_post_content');
function display_disclaimer_article_after_individual_post_content($content)
{
    if ( is_single() )
    {
        //global $post;
        $class = new Post_Type_Dynamic_Post;
        $json = $class->return_result();
        $category = get_the_category();

        //echo '<pre>';
        //print_r($category);
        $catArray = array();
        foreach ($category as $catNames) {
            $catArray[] = $catNames->cat_name;
        }

        //$get_curr_cat = $category[0]->cat_name;
        $display_disclaimer_article='';

        foreach($json->articlelist as $dyc)
        {
            $get_api_cat = $dyc->category;
            //if($get_curr_cat == $get_api_cat)
            if (in_array($get_api_cat, $catArray))
            {
                $get_disclaimer_article =  '<hr>'.get_option( 'disclaimer_article' );
                $display_disclaimer_article = $get_disclaimer_article;
                break;
            }
        }
        return $content.$display_disclaimer_article;
    }
    else
        return $content;
}

/*add_action( 'wp_head', 'update_if_free' );
function update_if_free()
{
    $class = new Post_Type_Dynamic_Post;
    $api_value = $class->get_api_type();
    if($api_value == 'Free API Key')
    {

    }
}*/
// Hook my above function to the pre_get_posts action
/*add_filter( 'pre_get_posts', 'my_modify_main_query' );
// My function to modify the main query object
function my_modify_main_query( $query )
{
    $current_month = date('n');
    $class = new Post_Type_Dynamic_Post;
    $json = $class->return_result();

    if ( is_home() )
    {
        if($json->message == 'Free API Key Articles')
        {
            // Run only on the homepage
            // Set up your argument array for WP_Query:
            $query->set('post_type', 'post');
            $query->set('order', 'DESC');
            $query->set('date_query', array(
                                                array(
                                                        'monthnum' => $current_month,
                                                     )
                                            )
                        );
        }
    }
    return $query;
}*/