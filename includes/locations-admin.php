<?php
/**
 * Locations Admin Panel for AC Immersive Map
 * 
 * @package AC_Immersive_Map
 * @version 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Locations admin class
 */
class AC_Immersive_Map_Locations_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('init', array($this, 'register_location_post_type'));
        // Remove duplicate admin_menu hook - post type will auto-register under the menu
        add_action('add_meta_boxes', array($this, 'add_meta_boxes'));
        add_action('save_post', array($this, 'save_location_meta'), 10, 2);
        add_filter('manage_ac_map_location_posts_columns', array($this, 'add_custom_columns'));
        add_action('manage_ac_map_location_posts_custom_column', array($this, 'render_custom_columns'), 10, 2);
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }
    
    /**
     * Register custom post type for locations
     */
    public function register_location_post_type() {
        $labels = array(
            'name' => 'Map Locations',
            'singular_name' => 'Map Location',
            'menu_name' => 'Map Locations',
            'add_new' => 'Add New Location',
            'add_new_item' => 'Add New Map Location',
            'edit_item' => 'Edit Map Location',
            'new_item' => 'New Map Location',
            'view_item' => 'View Map Location',
            'search_items' => 'Search Map Locations',
            'not_found' => 'No map locations found',
            'not_found_in_trash' => 'No map locations found in trash',
        );
        
        $args = array(
            'labels' => $labels,
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => 'ac-immersive-map',
            'menu_icon' => 'dashicons-location-alt',
            'capability_type' => 'post',
            'supports' => array('title'),
            'has_archive' => false,
            'rewrite' => false,
            'query_var' => false,
        );
        
        register_post_type('ac_map_location', $args);
    }
    
    
    /**
     * Add meta boxes
     */
    public function add_meta_boxes() {
        add_meta_box(
            'ac_map_location_details',
            'Location Details',
            array($this, 'render_location_details_meta_box'),
            'ac_map_location',
            'normal',
            'high'
        );
        
        add_meta_box(
            'ac_map_location_coordinates',
            'Coordinates',
            array($this, 'render_coordinates_meta_box'),
            'ac_map_location',
            'normal',
            'high'
        );
        
        add_meta_box(
            'ac_map_location_media',
            'Media & Links',
            array($this, 'render_media_meta_box'),
            'ac_map_location',
            'normal',
            'high'
        );
        
        add_meta_box(
            'ac_map_location_business',
            'Business Information',
            array($this, 'render_business_meta_box'),
            'ac_map_location',
            'normal',
            'high'
        );
    }
    
    /**
     * Render location details meta box
     */
    public function render_location_details_meta_box($post) {
        wp_nonce_field('ac_map_location_meta_box', 'ac_map_location_meta_box_nonce');
        
        $address = get_post_meta($post->ID, '_ac_map_location_address', true);
        $title_override = get_post_meta($post->ID, '_ac_map_location_title_override', true);
        ?>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="ac_map_location_address">Address</label>
                </th>
                <td>
                    <textarea 
                        id="ac_map_location_address" 
                        name="ac_map_location_address" 
                        rows="3" 
                        class="large-text" 
                        required><?php echo esc_textarea($address); ?></textarea>
                    <p class="description">Full address for this location</p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="ac_map_location_title_override">Title Override</label>
                </th>
                <td>
                    <input 
                        type="text" 
                        id="ac_map_location_title_override" 
                        name="ac_map_location_title_override" 
                        value="<?php echo esc_attr($title_override); ?>" 
                        class="large-text" 
/>
                    <p class="description">Override the display title (defaults to post title if empty)</p>
                </td>
            </tr>
        </table>
        <?php
    }
    
    /**
     * Render coordinates meta box
     */
    public function render_coordinates_meta_box($post) {
        $coordinates = get_post_meta($post->ID, '_ac_map_location_coordinates', true);
        ?>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="ac_map_location_coordinates">Coordinates</label>
                </th>
                <td>
                    <input 
                        type="text" 
                        id="ac_map_location_coordinates" 
                        name="ac_map_location_coordinates" 
                        value="<?php echo esc_attr($coordinates); ?>" 
                        class="regular-text" 
                        required />
                    <p class="description">Enter coordinates as "latitude, longitude" (e.g., 42.975923, -85.623271)</p>
                    <button type="button" id="ac_map_location_find_coords" class="button button-secondary">Find Coordinates from Address</button>
                    <div id="ac_map_location_coords_result" style="margin-top: 10px; padding: 10px; background: #f0f0f0; display: none;"></div>
                </td>
            </tr>
        </table>
        <?php
    }
    
    /**
     * Render media meta box
     */
    public function render_media_meta_box($post) {
        $video_url = get_post_meta($post->ID, '_ac_map_location_video', true);
        $logo_url = get_post_meta($post->ID, '_ac_map_location_logo', true);
        $links_header = get_post_meta($post->ID, '_ac_map_location_links_header', true);
        $links = get_post_meta($post->ID, '_ac_map_location_links', true);
        if (!is_array($links)) {
            $links = array();
        }
        ?>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="ac_map_location_video">Featured Video URL</label>
                </th>
                <td>
                    <input 
                        type="text" 
                        id="ac_map_location_video" 
                        name="ac_map_location_video" 
                        value="<?php echo esc_attr($video_url); ?>" 
                        class="large-text" 
/>
                    <p class="description">Optional video URL for location preview (Cloudflare Stream or other iframe-compatible URL)</p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="ac_map_location_logo">Logo URL</label>
                </th>
                <td>
                    <input 
                        type="text" 
                        id="ac_map_location_logo" 
                        name="ac_map_location_logo" 
                        value="<?php echo esc_attr($logo_url); ?>" 
                        class="large-text" 
/>
                    <p class="description">Optional logo image URL for partner locations</p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="ac_map_location_links_header">"What We Do Here" Header</label>
                </th>
                <td>
                    <input 
                        type="text" 
                        id="ac_map_location_links_header" 
                        name="ac_map_location_links_header" 
                        value="<?php echo esc_attr($links_header); ?>" 
                        class="large-text" 
/>
                    <p class="description">Override the default "See what we do here:" header text</p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label>What We Do Here Links</label>
                </th>
                <td>
                    <div id="ac_map_location_links_container">
                        <?php
                        if (!empty($links)) {
                            foreach ($links as $index => $link) {
                                $link_label = isset($link['label']) ? $link['label'] : '';
                                $link_url = isset($link['url']) ? $link['url'] : '';
                                ?>
                                <div class="ac_map_location_link_item" style="margin-bottom: 10px; padding: 10px; border: 1px solid #ddd; background: #f9f9f9;">
                                    <div style="display: flex; gap: 10px; align-items: center;">
                                        <input 
                                            type="text" 
                                            name="ac_map_location_links[<?php echo esc_attr($index); ?>][label]" 
                                            value="<?php echo esc_attr($link_label); ?>" 
                                            class="regular-text" 
                                            style="flex: 1;" 
                                            required />
                                        <input 
                                            type="text" 
                                            name="ac_map_location_links[<?php echo esc_attr($index); ?>][url]" 
                                            value="<?php echo esc_attr($link_url); ?>" 
                                            class="regular-text" 
                                            style="flex: 1;" 
                                            required />
                                        <button type="button" class="button remove-link" style="background: #dc3232; color: white; border-color: #dc3232;">Remove</button>
                                    </div>
                                </div>
                                <?php
                            }
                        }
                        ?>
                    </div>
                    <button type="button" id="ac_map_location_add_link" class="button button-secondary">Add Link</button>
                    <p class="description">Add links that appear in the "What we do here" section of the location popup</p>
                </td>
            </tr>
        </table>
        <?php
    }
    
    /**
     * Render business meta box
     */
    public function render_business_meta_box($post) {
        $phone = get_post_meta($post->ID, '_ac_map_location_phone', true);
        $business_unit = get_post_meta($post->ID, '_ac_map_location_business_unit', true);
        $business_unit_hq = get_post_meta($post->ID, '_ac_map_location_business_unit_hq', true);
        $category = get_post_meta($post->ID, '_ac_map_location_category', true);
        
        // Get categories from settings
        $categories = get_option('ac_immersive_map_categories', array());
        ?>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="ac_map_location_phone">Phone Number</label>
                </th>
                <td>
                    <input 
                        type="text" 
                        id="ac_map_location_phone" 
                        name="ac_map_location_phone" 
                        value="<?php echo esc_attr($phone); ?>" 
                        class="regular-text" 
/>
                    <p class="description">Phone number for this location (defaults to main number if not provided)</p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="ac_map_location_business_unit">Business Unit</label>
                </th>
                <td>
                    <input 
                        type="text" 
                        id="ac_map_location_business_unit" 
                        name="ac_map_location_business_unit" 
                        value="<?php echo esc_attr($business_unit); ?>" 
                        class="regular-text" 
/>
                    <p class="description">Business unit abbreviation (e.g., TRP, A&I)</p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="ac_map_location_business_unit_hq">Business Unit HQ</label>
                </th>
                <td>
                    <input 
                        type="text" 
                        id="ac_map_location_business_unit_hq" 
                        name="ac_map_location_business_unit_hq" 
                        value="<?php echo esc_attr($business_unit_hq); ?>" 
                        class="regular-text" 
/>
                    <p class="description">Business unit headquarters label (e.g., TRP AMEA, A&I EMEA)</p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="ac_map_location_category">Category</label>
                </th>
                <td>
                    <select 
                        id="ac_map_location_category" 
                        name="ac_map_location_category" 
                        class="regular-text">
                        <option value="">-- Select Category --</option>
                        <?php
                        foreach ($categories as $cat) {
                            $cat_name = isset($cat['name']) ? $cat['name'] : '';
                            if (!empty($cat_name)) {
                                $selected = selected($category, $cat_name, false);
                                echo '<option value="' . esc_attr($cat_name) . '"' . $selected . '>' . esc_html($cat_name) . '</option>';
                            }
                        }
                        ?>
                    </select>
                    <p class="description">Select the business category for this location</p>
                </td>
            </tr>
        </table>
        <?php
    }
    
    /**
     * Save location meta
     */
    public function save_location_meta($post_id, $post) {
        // Check if nonce is set
        if (!isset($_POST['ac_map_location_meta_box_nonce'])) {
            return;
        }
        
        // Verify nonce
        if (!wp_verify_nonce($_POST['ac_map_location_meta_box_nonce'], 'ac_map_location_meta_box')) {
            return;
        }
        
        // Check if autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        // Check post type
        if ($post->post_type !== 'ac_map_location') {
            return;
        }
        
        // Check permissions
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        
        // Helper function to normalize URLs
        $normalize_url = function($url) {
            if (empty($url)) {
                return '';
            }
            $url = trim($url);
            // If it doesn't start with http:// or https://, add https://
            if (!preg_match('#^https?://#i', $url)) {
                $url = 'https://' . $url;
            }
            return esc_url_raw($url);
        };
        
        // Save meta fields
        $fields = array(
            'ac_map_location_address',
            'ac_map_location_coordinates',
            'ac_map_location_title_override',
            'ac_map_location_video',
            'ac_map_location_logo',
            'ac_map_location_phone',
            'ac_map_location_business_unit',
            'ac_map_location_business_unit_hq',
            'ac_map_location_category',
            'ac_map_location_links_header',
        );
        
        foreach ($fields as $field) {
            if (isset($_POST[$field])) {
                $value = sanitize_text_field($_POST[$field]);
                if ($field === 'ac_map_location_address') {
                    $value = sanitize_textarea_field($_POST[$field]);
                } elseif ($field === 'ac_map_location_video' || $field === 'ac_map_location_logo') {
                    $value = $normalize_url($_POST[$field]);
                }
                update_post_meta($post_id, '_' . $field, $value);
            } else {
                delete_post_meta($post_id, '_' . $field);
            }
        }
        
        // Save links array
        if (isset($_POST['ac_map_location_links']) && is_array($_POST['ac_map_location_links'])) {
            $links = array();
            foreach ($_POST['ac_map_location_links'] as $link) {
                if (!empty($link['label']) && !empty($link['url'])) {
                    $links[] = array(
                        'label' => sanitize_text_field($link['label']),
                        'url' => $normalize_url($link['url']),
                    );
                }
            }
            update_post_meta($post_id, '_ac_map_location_links', $links);
        } else {
            delete_post_meta($post_id, '_ac_map_location_links');
        }
    }
    
    /**
     * Add custom columns
     */
    public function add_custom_columns($columns) {
        $new_columns = array();
        $new_columns['cb'] = $columns['cb'];
        $new_columns['title'] = $columns['title'];
        $new_columns['address'] = 'Address';
        $new_columns['coordinates'] = 'Coordinates';
        $new_columns['category'] = 'Category';
        $new_columns['date'] = $columns['date'];
        return $new_columns;
    }
    
    /**
     * Render custom columns
     */
    public function render_custom_columns($column, $post_id) {
        switch ($column) {
            case 'address':
                $address = get_post_meta($post_id, '_ac_map_location_address', true);
                echo esc_html($address ?: '—');
                break;
            case 'coordinates':
                $coords = get_post_meta($post_id, '_ac_map_location_coordinates', true);
                echo esc_html($coords ?: '—');
                break;
            case 'category':
                $category = get_post_meta($post_id, '_ac_map_location_category', true);
                echo esc_html($category ?: '—');
                break;
        }
    }
    
    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts($hook) {
        global $post_type;
        
        if ($post_type !== 'ac_map_location') {
            return;
        }
        
        wp_enqueue_script(
            'ac-immersive-map-admin',
            AC_IMMERSIVE_MAP_PLUGIN_URL . 'assets/js/admin-locations.js',
            array('jquery'),
            AC_IMMERSIVE_MAP_VERSION,
            true
        );
        
        wp_localize_script('ac-immersive-map-admin', 'acMapLocationAdmin', array(
            'apiKey' => 'AIzaSyBvOkBvXCIl0z3h7yD3qJ2jJ2jJ2jJ2jJ2j', // Google Maps Geocoding API key (you'll need to replace this)
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ac_map_location_admin'),
        ));
    }
}

// Initialize locations admin
new AC_Immersive_Map_Locations_Admin();
