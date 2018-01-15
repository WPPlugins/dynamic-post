<?php
if(!class_exists('Post_Type_Dynamic_Post'))
{
	/**
	 * A Post Type Dynamic Post class 
	*/
	class Post_Type_Dynamic_Post
	{
        const POST_TYPE = "post";
		const POST_TAXONOMY	= "category";
				
    	/**
    	 * The Constructor
    	*/
    	public function __construct()
    	{
    		// register actions
			add_action('init', array(&$this, 'init'));
			add_action('wp_ajax_nopriv_api_call', array( &$this, 'api_call'));       
			add_action('wp_ajax_api_call', array( &$this, 'api_call' ));
			add_action('wp_ajax_nopriv_check_api_type', array( &$this, 'check_api_type'));       
			add_action('wp_ajax_check_api_type', array( &$this, 'check_api_type' ));   		
    	} 
        // END public function __construct()

    	/**
    	 * hook into WP's init action hook
    	*/
    	public function init()
    	{
    		// Initialize Post Type and Taxonomy for paid user
            $this->return_result();
    	} 
		// END public function init()

    	/**
    	 * Create the post type
    	*/
    	

		/**
		  * Insert the specified posts object.  
		  * If the post doesn't already exist in the database, it will be created.
		  * @param    WP_Post $post The post to which we're adding the post.
		  * @access   public
		  * @since    1.0.0
		*/
    	public function insert_dynamic_posts($post)
		{       	
     		$dyc_data = $this->return_result();	
			//echo '<pre>';
			$checkFilter = [];
			$i=0;	
			$data=[];
			foreach($dyc_data->articlelist as $k => $value)
			{
				$checkFilter[] = $valu;		
				foreach($post['data_catgname'] as $valu)
				{
					$array_to=array(' ',"\\",'\'');
					$array_with=array('','','');
					if(strtolower(str_replace($array_to,$array_with,$value->category)) == strtolower(str_replace($array_to,$array_with,$valu)))
					{	
						$data[] = $value;
					}
				} 
				$i++;	
			}
			//print_r($data);
			//die;
			$ex = str_replace('$','jQuery',$dyc_data->disclaimer_summary);
			$data[] = $ex;
			$option_name = 'disclaimer_summary';
			$new_value = $ex;
			
			$ex1 = str_replace('$','jQuery',$dyc_data->disclaimer_article);
			$data[] = $ex1;
			$option_name1 = 'disclaimer_article';
			$new_value1 = $ex1;
			
			$data[] = $dyc_data->message;			
			$dyc_data->articlelist = $data;
			$date = 'index_date';
			$start_date = 'catstartdate';
			$content = 'article_body';
			$category = 'category';
			$category_shortcode = 'catshortcode';
			$category_slug = 'catslug';
			$img_url = 'article_image_url';
			$meta_keywords = 'meta_keywords';			
			$meta_description = 'meta_description';			
			
			//print_r($dyc_data);
			//die;
			if ( get_option( $option_name ) !== false ) 
			{
				// The option already exists, so we just update it.
				update_option( $option_name, $new_value );
			} 
			else 
			{
				// The option hasn't been added yet. We'll add it with $autoload set to 'no'.
				$deprecated = null;
				$autoload = 'no';
				add_option( $option_name, $new_value, $deprecated, $autoload );
			}
			if ( get_option( $option_name1 ) !== false ) 
			{
				// The option already exists, so we just update it.
				update_option( $option_name1, $new_value1 );
			} 
			else 
			{
				// The option hasn't been added yet. We'll add it with $autoload set to 'no'.
				$deprecated1 = null;
				$autoload1 = 'no';
				add_option( $option_name1, $new_value1, $deprecated1, $autoload1 );
			}
        	
			if($dyc_data->message !== 'Invalid API Key / API Key not found')
			{
        		foreach($dyc_data->articlelist as $dyc)
				{
					$ptitle = $dyc->title;
					$pdate = $dyc->{$date};
					$pstartdate = $dyc->{$start_date};
					$pcategory = $dyc->{$category};
					$pcategoryshortcode = $dyc->{$category_shortcode};
					$pcategoryslug = $dyc->{$category_slug};
					$pcontent = $dyc->{$content};
					$pimgpath = $dyc->{$img_url};
					$pmetakeywords = $dyc->meta_keywords;
					$pmetadescription = $dyc->meta_description;
            		
					if(is_array($checkFilter))
					{
            			
							global $user_ID, $wpdb;
							$new_date = date('Y-m-d H:i:s', strtotime($pdate));							
							$query = $wpdb->prepare('SELECT ID FROM ' . $wpdb->posts . ' WHERE post_title = %s AND post_type = \''.self::POST_TYPE.'\'', $ptitle);
							$wpdb->query( $query );

            				if ( $wpdb->num_rows ) 
							{
								$post_id = $wpdb->get_var( $query );
								$meta = get_post_meta( $post_id, 'times', TRUE );
								$meta++;
								update_post_meta( $post_id, 'times', $meta );
								update_post_meta( $post_id, 'meta_keywords', $pmetakeywords );
								update_post_meta( $post_id, 'meta_description', $pmetadescription );
								update_post_meta( $post_id, 'post_start_date', $pstartdate );
								update_post_meta( $post_id, 'category_shortcode', $pcategoryshortcode );
								update_post_meta( $post_id, 'category_slug', $pcategoryslug );
								update_post_meta( $post_id, 'featured_img', $pimgpath );
            				}
							else
							{
								$args =  array(
												'post_author'       =>    1,
												'post_name'         =>    $ptitle,
												'post_title'        =>    $ptitle,
												'post_content'      =>    $pcontent,
												'post_date'         =>    $new_date,
												'meta_keywords'     =>    $pmetakeywords,
												'meta_description'  =>    $pmetadescription,
												'post_start_date'   =>    $pstartdate,
												'category_shortcode'=>    $pcategoryshortcode,
												'category_slug'		=>    $pcategoryslug,
												'featured_img'		=>    $pimgpath,
												'post_status'       =>    'publish',
												'post_type'         =>    self::POST_TYPE,
											);
            					$post_id = wp_insert_post( $args );
            					$this->set_custom_post_term($post_id, $pcategory,self::POST_TAXONOMY);
            					add_post_meta($post_id, 'times', '1');
								add_post_meta($post_id, 'meta_keywords', $pmetakeywords);
								add_post_meta($post_id, 'meta_description', $pmetadescription);
								add_post_meta($post_id, 'post_start_date', $pstartdate);
								add_post_meta($post_id, 'category_shortcode', $pcategoryshortcode);
								add_post_meta($post_id, 'category_slug', $pcategoryslug);
								add_post_meta($post_id, 'featured_img', $pimgpath);
           						$this->generate_featured_image_by_url($pimgpath,$post_id);
                 			}
            			
					}
					else
					{
                    	global $user_ID, $wpdb;
              			$new_date = date('Y-m-d H:i:s', strtotime($pdate));
                		$query = $wpdb->prepare('SELECT ID FROM ' . $wpdb->posts . ' WHERE post_title = %s AND post_type = \''.self::POST_TYPE.'\'', $ptitle);
						$wpdb->query( $query );

            			if ( $wpdb->num_rows ) 
						{
							$post_id = $wpdb->get_var( $query );
							$meta = get_post_meta( $post_id, 'times', TRUE );
							$meta++;
							update_post_meta( $post_id, 'times', $meta );
							update_post_meta( $post_id, 'meta_keywords', $pmetakeywords );
							update_post_meta( $post_id, 'meta_description', $pmetadescription );
							update_post_meta( $post_id, 'post_start_date', $pstartdate );
							update_post_meta( $post_id, 'category_shortcode', $pcategoryshortcode );
							update_post_meta( $post_id, 'category_slug', $pcategoryslug );
							update_post_meta( $post_id, 'featured_img', $pimgpath );
            			}
						else
						{
							$args =  array(
											'post_author'       =>    1,
											'post_name'         =>    $ptitle,
											'post_title'        =>    $ptitle,
											'post_content'      =>    $pcontent,
											'post_date'         =>    $new_date,
											'meta_keywords'     =>    $pmetakeywords,
											'meta_description'  =>    $pmetadescription,
											'post_start_date'   =>    $pstartdate,
											'category_shortcode'=>    $pcategoryshortcode,
											'category_slug'		=>    $pcategoryslug,
											'featured_img'		=>    $pimgpath,
											'post_status'       =>    'publish',
											'post_type'         =>    self::POST_TYPE,
							 			);
							$post_id = wp_insert_post( $args );
							$this->set_custom_post_term($post_id, $pcategory,self::POST_TAXONOMY);
							add_post_meta($post_id, 'times', '1');
							add_post_meta($post_id, 'meta_keywords', $pmetakeywords);
							add_post_meta($post_id, 'meta_description', $pmetadescription);
							add_post_meta($post_id, 'post_start_date', $pstartdate);
							add_post_meta($post_id, 'category_shortcode', $pcategoryshortcode);
							add_post_meta($post_id, 'category_slug', $pcategoryslug);
							add_post_meta($post_id, 'featured_img', $pimgpath );
						    $this->generate_featured_image_by_url($pimgpath,$post_id);
                 		}
            		}
            	}
         	}
    	}

		/**
		 * Call api to get results.  
		 * @param    All DCY post to which we're adding the post.
	     * @access   public
		 * @since    1.0.0
		*/ 
		public function return_result()
		{
			$apikey = get_option('api_key'); 
			$ch = curl_init();
			$referer = $_SERVER['SERVER_NAME'];
			curl_setopt($ch, CURLOPT_URL, 'https://www.dynamicontent.net/api/getmonthlyarticles.php');
			curl_setopt($ch, CURLOPT_POST, 1);
			curl_setopt($ch, CURLOPT_POSTFIELDS,'dckey='.$apikey);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
			curl_setopt($ch, CURLOPT_REFERER, $_SERVER['HTTP_ORIGIN']);
			curl_setopt($ch, CURLOPT_REFERER, $referer);
			$json = curl_exec($ch);
			$data = json_decode($json);
			$i=0;
			//echo'<pre>';
			$dp = [];
			foreach($data->articlelist as $k =>$val)
			{
				foreach($data->shortcodelist as $key =>$value)
				{				
					if(strtolower(str_replace(' ','_',$value->category)) == strtolower(str_replace(' ','_',$val->category)))
					{

						$data->articlelist[$i]->catstartdate =$value->startdate;
						$data->articlelist[$i]->catshortcode = $value->shortcode;
						$data->articlelist[$i]->catslug = $value->slug;
						$i++;
						$dp[$val->category][]=$val;
					}
				}
			}
			
			//echo "<pre>";
			// print_r($data->->articlelist[0]->category); die;
			// foreach ($data->articlelist as $key => $value) 
			// {
			// 	// print_r($value);die;
			// 	// print_r(strtolower(str_replace(' ','_',$value->category))); die;
			// 	$dp[$value->category][]=$value;

			// }
			$data->articlelistnewarray = $dp;
			// echo'<pre>'; print_r($dp); die;

			return $data;
			//echo $data;
    	}
   
		/**
		 * Appends the specified taxonomy term to the incoming post object. If 
		 * the term doesn't already exist in the database, it will be created.
		 *
		 * @param    WP_Post    $post        The post to which we're adding the taxonomy term.
		 * @param    string     $value       The name of the taxonomy term
		 * @param    string     $taxonomy    The name of the taxonomy.
		 * @access   private
		 * @since    1.0.0
		*/
		private function set_custom_post_term( $post, $value, $taxonomy ) 
		{
    		$term = term_exists( $value, $taxonomy );
    		//If the taxonomy doesn't exist, then we create it
    		if ( 0 === $term || null === $term ) 
			{
    			$term = wp_insert_term($value,$taxonomy,array('slug' => strtolower( str_ireplace( ' ', '-', $value ) ) ) );
			}
    		//Then we can set the taxonomy
    		wp_set_post_terms( $post, $term, $taxonomy, true );
		}

		/**
		 * Generate fetured image by url 
		 * the term doesn't already exist in the database, it will be created.
		 *
		 * @param    WP_Post    $post        The post to which we're adding the thumbnail.
		 * @access   private
		 * @since    1.0.0
		 * @param    Dev Rakesh
		*/ 
		private function generate_featured_image_by_url( $image_url, $post_id  )
		{
			$upload_dir = wp_upload_dir();
			$image_data = file_get_contents($image_url);
			$filename = basename($image_url);
    		if(wp_mkdir_p($upload_dir['path']))
			{
				$file = $upload_dir['path'] . '/' . $filename;
			}
			else
			{
				$file = $upload_dir['basedir'] . '/' . $filename;
			}
    		file_put_contents($file, $image_data);

    		$wp_filetype = wp_check_filetype($filename, null );
    		$attachment = array(
								'post_mime_type' => $wp_filetype['type'],
								'post_title' => sanitize_file_name($filename),
								'post_content' => '',
								'post_status' => 'inherit'
							);
			$attach_id = wp_insert_attachment( $attachment, $file, $post_id );
			require_once(ABSPATH . 'wp-admin/includes/image.php');
			$attach_data = wp_generate_attachment_metadata( $attach_id, $file );
			$res1= wp_update_attachment_metadata( $attach_id, $attach_data );
			$res2= set_post_thumbnail( $post_id, $attach_id );
		}
        public function api_call()
		{
            $this->insert_dynamic_posts($_POST);   
            echo 'done';
            wp_die();
        }
        public function check_api_type()
		{       
			$dyc_data = $this->return_result();
			$key = trim($dyc_data->message);

			if( $dyc_data->error == 1)
			{
				$keytype= "Invalid API Key / API Key not found"; 
			}
			else if($key == 'Valid Licensed API Key; Articles found' )
			{
				$keytype = 'Full API Key';  
			}
			else if($key == 'Free API Key Articles' )
			{
				$keytype = 'Free API Key';  
			}
			echo $keytype;  
			wp_die();
        }
    } 
	// END class Post_Type_Template
} 
// END if(!class_exists('Post_Type_Template'))
