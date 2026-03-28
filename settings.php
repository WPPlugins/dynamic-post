<?php
error_reporting(0);
if(!class_exists('WP_Plugin_Dynamic_Post_Settings'))
{
	class WP_Plugin_Dynamic_Post_Settings
	{
		public function __construct()
		{
			add_action('admin_init', array(&$this, 'admin_init'));
			add_action('admin_menu', array(&$this, 'add_menu'));    
		} 

		public function admin_init()
		{
			register_setting('wp_plugin_dynamic_post-group', 'terms_of_use');
			register_setting('wp_plugin_dynamic_post-group', 'api_key');
			register_setting('wp_plugin_dynamic_post-group', 'hide_images');
			register_setting('wp_plugin_dynamic_post-group', 'hide_metadata');
			register_setting('wp_plugin_dynamic_post-group', 'canonical_metadata');
			register_setting('wp_plugin_dynamic_post-group', 'feat_ured');
			register_setting('wp_plugin_dynamic_post-group', 'feat_ured2');
			register_setting('wp_plugin_dynamic_post-group', 'auto_up');
			register_setting('wp_plugin_dynamic_post-group', 'content_css');

			add_settings_section('wp_plugin_dynamic_post-section', '', array(&$this, 'settings_section_wp_plugin_dynamic_post'), 'wp_plugin_dynamic_post');

			add_settings_field('wp_plugin_dynamic_post-api_key', 'API Key', array(&$this, 'settings_field_input_text'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'api_key'));
			add_settings_field('wp_plugin_dynamic_post-terms_of_use', 'Terms of Service', array(&$this, 'settings_field_input_checkbox2'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'terms_of_use'));
			add_settings_field('wp_plugin_dynamic_post-auto_up', 'Auto Posting Blogs every month', array(&$this, 'settings_field_input_checkbox_aut'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'auto_up'));
			add_settings_field('wp_plugin_dynamic_post-hide_metadata', 'Show/Hide Meta Data', array(&$this, 'settings_field_input_checkbox1'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'hide_metadata'));
			add_settings_field('wp_plugin_dynamic_post-canonical_metadata', 'Canonical Option', array(&$this, 'settings_field_input_canonical'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'canonical_metadata'));
			add_settings_field('wp_plugin_dynamic_post-featured', 'Show/Hide Content Image of a Post on Post Page', array(&$this, 'settings_field_input_checkbox_f'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'feat_ured'));
			add_settings_field('wp_plugin_dynamic_post-hide_images', 'Show/Hide Thumbnail Image of Pages', array(&$this, 'settings_field_input_checkbox'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'hide_images'));
			add_settings_field('wp_plugin_dynamic_single-featured', 'Show/Hide Featured Image of Post', array(&$this, 'settings_field_input_checkbox_single'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'feat_ured2'));
			add_settings_field('wp_plugin_dynamic_post-content_css', 'Custom CSS', array(&$this, 'settings_field_input_textarea'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'content_css'));
		} 

		public function settings_section_wp_plugin_dynamic_post()
		{
			echo '<kbd class="pluging-type api-key-msg">Loading...</kbd>';
		}

		public function settings_field_input_text($args)
		{
			$field = $args['field'];   
			$value = ( get_option($field) ) ? get_option($field) : '79C6DA03-9130-4649-8448-15B4AB2CC7DF';
			echo sprintf('<input type="text" class="form-control" placeholder="/* Enter Your Paid/Free API Key Here */" name="%s" id="%s" value="%s" />', $field, $field, $value);
		}

		public function settings_field_input_checkbox2($args)
		{ ?>
			<?php
				$field = $args['field'];   
				$checked = get_option( 'terms_of_use' ) ? 'checked="checked"' : '';
			?>
			<label class="custom-control custom-checkbox <?php echo (get_option('terms_of_use')== 1) ? "rt-fal" : '' ?>">
				<input type="checkbox" id="terms_of_use" name="terms_of_use" class="custom-control-input" value="1" <?php checked( 1, get_option('terms_of_use'), true ); ?> >
				<span class="custom-control-indicator"></span>
				I have read and accept the Terms of Service
			</label>
		<?php }

		public function settings_field_input_checkbox_aut($args){ 
			$field = $args['field'];   
			?>
			<label class="custom-control custom-checkbox">
				<input type="checkbox" id="auto_up" name="auto_up" class="custom-control-input" value="1" <?php checked(1, get_option('auto_up'), true); ?> >
				<span class="custom-control-indicator"></span>
				<?php echo (get_option('auto_up') == 1) ? "<span class='cus-sp toggle_auto_up'>Auto Posting is Turned On</span>" : "<span class='cus-sp toggle_auto_up'>Auto Posting is Turned Off</span>"; ?>
			</label>
		<?php }

		public function settings_field_input_checkbox($args)
		{ ?>
			<?php
				$field = $args['field'];   
				$checked = get_option( 'hide_images' ) ? 'checked="checked"' : '';
			?>
			<label class="custom-control custom-checkbox">
				<input type="checkbox" id="hide_images" name="hide_images" class="custom-control-input" value="1" <?php checked(1, get_option('hide_images'), true); ?> >
				<span class="custom-control-indicator"></span>
				<?php echo (get_option( 'hide_images' ) == 1) ? "<span class='cus-sp toggle_hide_images'>Pages Thumbnail Image is visible (Belongs to Pages using Page Builder like Elementor, Divi etc).</span>" : "<span class='cus-sp toggle_hide_images'>Pages Thumbnail Image is not visible (Belongs to Pages using Page Builder like Elementor, Divi etc).</span>"; ?>
			</label>
		<?php }

		public function settings_field_input_checkbox_f($args)
		{ ?>
			<?php
				$field = $args['field'];   
				$checked = get_option( 'feat_ured' ) ? 'checked="checked"' : '';
			?>
			<label class="custom-control custom-checkbox">
				<input type="checkbox" id="feat_ured" name="feat_ured" class="custom-control-input" value="1" <?php checked(1, get_option('feat_ured'), true); ?> >
				<span class="custom-control-indicator"></span>
				<?php echo (get_option( 'feat_ured' ) == 1) ? "<span class='cus-sp toggle_feat_ured'>Post Content Thumbnail Image is visible.</span>" : "<span class='cus-sp toggle_feat_ured'>Post Content Thumbnail Image is not visible.</span>"; ?>
			</label>
		<?php }

		public function settings_field_input_checkbox_single($args)
		{ ?>
			<?php
				$field = $args['field'];   
				$checked = get_option( 'feat_ured2' ) ? 'checked="checked"' : '';
			?>
			<label class="custom-control custom-checkbox">
				<input type="checkbox" id="feat_ured2" name="feat_ured2" class="custom-control-input" value="1" <?php checked(1, get_option('feat_ured2'), true); ?> >
				<span class="custom-control-indicator"></span>
				<?php echo (get_option( 'feat_ured2' ) == 1) ? "<span class='cus-sp toggle_feat_ured2'>Post Feature Image is visible.</span>" : "<span class='cus-sp toggle_feat_ured2'>Post Featured Image is not visible.</span>"; ?>
			</label>
		<?php }

		public function settings_field_input_checkbox1($args)
		{ ?>
			<?php
				$field = $args['field'];   
				$checked = get_option( 'hide_metadata' ) ? 'checked="checked"' : '';
			?>
			<label class="custom-control custom-checkbox">
				<input type="checkbox" id="hide_metadata" name="hide_metadata" class="custom-control-input" value="1" <?php checked(1, get_option('hide_metadata'), true); ?> >
				<span class="custom-control-indicator"></span>
				<?php echo (get_option( 'hide_metadata' ) == 1) ? "<span class='cus-sp toggle_hide_metadata'>Preoptimized Meta keywords & Description.</span>" : "<span class='cus-sp toggle_hide_metadata'>Use this option if you are doing your own SEO on these posts.</span>"; ?>
			</label>
		<?php }

		public function settings_field_input_canonical($args)
		{ ?>
			<?php
				$field = $args['field'];   
				$checked = get_option( 'canonical_metadata' ) ? 'checked="checked"' : '';
			?>
			<label class="custom-control custom-checkbox">
				<input type="checkbox" id="canonical_metadata" name="canonical_metadata" class="custom-control-input" value="1" <?php checked(1, get_option('canonical_metadata'), true); ?> >
				<span class="custom-control-indicator"></span>
				<?php echo (get_option( 'canonical_metadata' ) == 1) ? "<span class='cus-sp toggle_canonical_metadata'>WordPress canonical.</span>" : "<span class='cus-sp toggle_canonical_metadata'>Dynamicontent.net canonical.</span>"; ?>
			</label>
		<?php }

		public function settings_field_input_textarea($args)
		{
			$field = $args['field']; 
			$value = get_option($field);
			echo sprintf('<textarea class="form-control" placeholder="/* Enter Your Custom CSS Here */" rows="6" cols="120" name="%s" id="%s" />%s</textarea>', $field, $field, $value);
		} 

		public function add_menu()
		{            
			add_menu_page(__('Dynamic Post'), 'Dynamic Post', 'manage_options', 'dynamic_post', array(&$this, 'plugin_settings_page'),'dashicons-visibility');
		} 

		public function plugin_settings_page()
		{           
			if(!current_user_can('manage_options')) wp_die( __( 'Sorry, you are not allowed to manage options for this site.' ) );
			include(sprintf("%s/setting_template/settings.php", dirname(__FILE__)));	
		}
	} 
}

/******************** Shortcodes ************************************/
// Function to create Shortcode for Articles (exact 5.02 code retained)
function create_dynamic_post_shortcode($atts)
{
    global $post;
    $get_current_month = date('n');
    $get_current_year = date('Y');
    $post_start_date = get_option( 'post_start_date' );

    $class = new Post_Type_Dynamic_Post;                               
    $json = $class->return_result();

    $exclude_args = array ('exclude'=>1,'fields'=>'ids');   
    $exclude_uncategorized = get_terms('category',$exclude_args);

    $get_shortcode_atts = shortcode_atts(
    array(
        'cat' => '',
    ), $atts );
    $args = array(
                    'category_name' => $get_shortcode_atts['cat'], 
                    'monthnum' => $get_current_month,
                    'year'     => $get_current_year,
                    'post_type'=>'post', 
                    'order' => 'asc',
                    'category__in' => $exclude_uncategorized,
                    'post_status'=>'publish',
                    'posts_per_page'=>-1
                );
    $output = '';
    $posts = get_posts($args);
    if ($posts && $post_start_date == $json->start_date && $json->message == 'Valid Licensed API Key; Articles found')
    {
        foreach ($posts as $post) 
        {
            $text = strip_shortcodes( $post->post_content );
            $text = apply_filters( 'the_content', $text );
            $text = str_replace(']]>', ']]&gt;', $text);
            $excerpt_length = apply_filters( 'excerpt_length', 55 );
            $text = wp_trim_words( $text, $excerpt_length );
            $read_full_article = '<p class="link-more"><a href="'.get_permalink( $post->ID ).'" class="more-link">Read Full Article</a><p>';
            $output .= '<article id="post-'.$post->ID.'" class="post-'.$post->ID.'">
                                <div class="entry-meta">
                                        <span class="screen-reader-text">Posted on</span>
                                        <time class="entry-date published updated">
                                                <a href="'.get_permalink( $post->ID ).'">'.get_the_time('F j, Y', $post->ID).'</a>
                                        </time>
                                </div>
                                <h3 class="dynamic-post-title"><a href="'.get_permalink( $post->ID ).'" title="'.$post->post_title.'">'.$post->post_title.'</a></h3>
                                <div class="post-thumbnail">
                                        <a href="'.get_permalink( $post->ID ).'" title="'.$post->post_title.'">'.get_the_post_thumbnail( $post->ID ).'</a>
                                </div>
                                <div class="entry-content">'.$text.'<br/>'.$read_full_article.'</div><hr>
                        </article>';
        }
    }
    else if ($posts && $json->message == 'Free API Key Articles')
    {
        foreach ($posts as $post) 
        {
            $text = strip_shortcodes( $post->post_content );
            $text = apply_filters( 'the_content', $text );
            $text = str_replace(']]>', ']]&gt;', $text);
            $excerpt_length = apply_filters( 'excerpt_length', 55 );
            $text = wp_trim_words( $text, $excerpt_length );
            $read_full_article = '<p class="link-more"><a href="'.get_permalink( $post->ID ).'" class="more-link">Read Full Article</a><p>';

            $output .= '<article id="post-'.$post->ID.'" class="post-'.$post->ID.'">
                                <div class="entry-meta">
                                        <span class="screen-reader-text">Posted on</span>
                                        <time class="entry-date published updated">
                                                <a href="'.get_permalink( $post->ID ).'">'.get_the_time('F j, Y', $post->ID).'</a>
                                        </time>
                                </div>
                                <h3 class="dynamic-post-title"><a href="'.get_permalink( $post->ID ).'" title="'.$post->post_title.'">'.$post->post_title.'</a></h3>
                                <div class="post-thumbnail">
                                        <a href="'.get_permalink( $post->ID ).'" title="'.$post->post_title.'">'.get_the_post_thumbnail( $post->ID ).'</a>
                                </div>
                                <div class="entry-content">'.$text.'<br/>'.$read_full_article.'</div><hr>
                        </article>';
        }
    }
    else 
    {
        $output .= '<div class="alert alert-danger">
                            <strong>Sorry !</strong> No articles found.
                    </div>';
    }
    return $output;
}
add_shortcode('dynamic-post', 'create_dynamic_post_shortcode');

// Function to create Shortcode for Archives (exact 5.02 code retained)
function create_dynamic_post_shortcode_archive($atts_archive)
{
    global $post_archive;
    $get_cat_name_archive = get_the_category( $post->ID );
    $get_current_month_archive = date("M", strtotime( $post_archive->post_date )); // retained original
    $get_current_year_archive = date("Y", strtotime( $post_archive->post_date ));
    $class = new Post_Type_Dynamic_Post;                               
    $json = $class->return_result();
    $get_shortcode_atts_archive = shortcode_atts(
    array(
        'cat' => $get_cat_name_archive,
        'month' => $get_current_month_archive,
        'year' => $get_current_year_archive,
    ), $atts_archive );	
	if(!is_numeric($get_shortcode_atts_archive['month'])){
	$get_shortcode_atts_archive['month'] = date_parse($get_shortcode_atts_archive['month']);
	$get_shortcode_atts_archive['month'] = $get_shortcode_atts_archive['month']['month'];
	}

    $exclude_args = array ('exclude'=>1,'fields'=>'ids');   
    $exclude_uncategorized = get_terms('category',$exclude_args);
    $args_archive = array(
                            'category_name' => $get_shortcode_atts_archive['cat'], 
                            'monthnum' => $get_shortcode_atts_archive['month'], 
                            'year' => $get_shortcode_atts_archive['year'],
                            'post_type'=>'post', 
                            'order' => 'asc',
                            'category__in' => $exclude_uncategorized,
                            'post_status'=>'publish',
                            'posts_per_page'=>-1 
                        );
    $output_archive = '';
    $posts_archive = get_posts($args_archive);
    if ( $posts_archive && $json->message == 'Valid Licensed API Key; Articles found' )
    {
        foreach ($posts_archive as $post_archive) 
        {
            $text_archive = strip_shortcodes( $post_archive->post_content );
            $text_archive = apply_filters( 'the_content', $text_archive );
            $text_archive = str_replace(']]>', ']]&gt;', $text_archive);
            $excerpt_length_archive = apply_filters( 'excerpt_length', 55 );
            $text_archive = wp_trim_words( $text_archive, $excerpt_length_archive );
            $read_full_article_archive = '<p class="link-more"><a href="'.get_permalink( $post_archive->ID ).'" class="more-link">Read Full Article</a><p>';
            $output_archive .= '<article id="post-'.$post->ID.'" class="post-'.$post->ID.'">
                                        <div class="entry-meta">
                                                <span class="screen-reader-text">Posted on</span>
                                                <time class="entry-date published updated">
                                                        <a href="'.get_permalink( $post_archive->ID ).'">'.get_the_time('F j, Y', $post_archive->ID).'</a>
                                                </time>
                                        </div>
                                        <h3 class="dynamic-post-title"><a href="'.get_permalink( $post_archive->ID ).'" title="'.$post_archive->post_title.'">'.$post_archive->post_title.'</a></h3>
                                        <div class="post-thumbnail">
                                                <a href="'.get_permalink( $post_archive->ID ).'" title="'.$post_archive->post_title.'">'.get_the_post_thumbnail( $post_archive->ID ).'</a>
                                        </div>
                                        <div class="entry-content">'.$text_archive.'<br/>'.$read_full_article_archive.'</div><hr>
                                </article>';
        }
    }
    else 
    {
    $output_archive .= '<div class="alert alert-danger">
                                <strong>Sorry !</strong> No articles found for this month.
                        </div>';
    }
    return $output_archive;
}
add_shortcode('dynamic-posts', 'create_dynamic_post_shortcode_archive');
?>