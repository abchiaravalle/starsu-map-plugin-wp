<?php
/**
 * Plugin Name: AC Immersive Map
 * Plugin URI: https://github.com/abchiaravalle/ac-immersive-map
 * Description: An immersive interactive map plugin with Mapbox integration, location management, and customizable styling.
 * Version: 1.0.0
 * Author: Adam Chiaravalle
 * Author URI: https://abchiaravalle.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ac-immersive-map
 * Domain Path: /languages
 * 
 * @package AC_Immersive_Map
 * @version 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('AC_IMMERSIVE_MAP_VERSION', '1.0.33');
define('AC_IMMERSIVE_MAP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('AC_IMMERSIVE_MAP_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('AC_IMMERSIVE_MAP_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class
 */
class AC_Immersive_Map {
    
    /**
     * Plugin instance
     */
    private static $instance = null;
    
    /**
     * Track if shortcode has been rendered (to prevent duplicate video overlay)
     */
    private static $shortcode_rendered = false;
    
    /**
     * Get plugin instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        add_action('init', array($this, 'init'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        // Only render in footer if shortcode was used (tracked via static var)
        add_action('wp_footer', array($this, 'render_map_html'));
        add_filter('the_content', array($this, 'maybe_force_load'), 5);
    }
    
    /**
     * Check content for shortcode and force load if found
     */
    public function maybe_force_load($content) {
        if (has_shortcode($content, 'immersive_map')) {
            add_filter('ac_immersive_map_force_load', '__return_true');
        }
        return $content;
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Load text domain
        load_plugin_textdomain('ac-immersive-map', false, dirname(plugin_basename(__FILE__)) . '/languages');
        
        // Load admin settings
        if (is_admin()) {
            require_once AC_IMMERSIVE_MAP_PLUGIN_PATH . 'includes/admin-settings.php';
        }
        
        // Load ACF fields registration
        if (function_exists('acf_add_local_field_group')) {
            require_once AC_IMMERSIVE_MAP_PLUGIN_PATH . 'includes/acf-fields.php';
        }
        
        // Locations are now managed via ACF options page - no need for custom admin
        
        // Register shortcode
        add_shortcode('immersive_map', array($this, 'map_shortcode'));
    }
    
    /**
     * Enqueue scripts and styles
     */
    public function enqueue_scripts() {
        // Check if forced to load (via shortcode)
        $force_load = apply_filters('ac_immersive_map_force_load', false);
        
        // Only enqueue on pages that use the map
        if (!$force_load && !$this->should_load_map()) {
            return;
        }
        
        // Mapbox GL JS
        wp_enqueue_style(
            'mapbox-gl-css',
            'https://api.mapbox.com/mapbox-gl-js/v3.1.0/mapbox-gl.css',
            array(),
            '3.1.0'
        );
        
        wp_enqueue_script(
            'mapbox-gl-js',
            'https://api.mapbox.com/mapbox-gl-js/v3.1.0/mapbox-gl.js',
            array(),
            '3.1.0',
            true
        );
        
        // FontAwesome - check for Pro kit ID or use free version
        $fa_pro_kit = get_option('ac_immersive_map_fontawesome_pro_kit', '');
        $fa_already_loaded = false;
        
        // Check if FontAwesome is already enqueued via WordPress
        if (wp_style_is('font-awesome', 'enqueued') || 
            wp_style_is('fontawesome', 'enqueued') ||
            wp_style_is('font-awesome-pro', 'enqueued')) {
            $fa_already_loaded = true;
        }
        
        // Check registered styles for FontAwesome
        if (!$fa_already_loaded) {
            global $wp_styles;
            if (isset($wp_styles->registered)) {
                foreach ($wp_styles->registered as $handle => $style) {
                    if (isset($style->src) && (
                        stripos($style->src, 'font-awesome') !== false ||
                        stripos($style->src, 'fontawesome') !== false ||
                        stripos($style->src, 'fontawesome.com') !== false ||
                        stripos($style->src, 'cdnjs.cloudflare.com/ajax/libs/font-awesome') !== false ||
                        stripos($style->src, 'use.fontawesome.com') !== false ||
                        stripos($style->src, 'kit.fontawesome.com') !== false
                    )) {
                        $fa_already_loaded = true;
                        break;
                    }
                }
            }
        }
        
        // Check DOM for FontAwesome kit script (Pro) - check in footer since scripts are often loaded there
        if (!$fa_already_loaded && !empty($fa_pro_kit)) {
            // FontAwesome Pro loads via script tag
            // Check if script is already enqueued or in the page
            $script_already_present = false;
            global $wp_scripts;
            if (isset($wp_scripts->registered)) {
                foreach ($wp_scripts->registered as $handle => $script) {
                    if (isset($script->src) && stripos($script->src, 'kit.fontawesome.com') !== false) {
                        $script_already_present = true;
                        break;
                    }
                }
            }
            
            if (!$script_already_present) {
                // Add Pro kit script
                add_action('wp_head', function() use ($fa_pro_kit) {
                    echo '<script src="https://kit.fontawesome.com/' . esc_attr($fa_pro_kit) . '.js" crossorigin="anonymous"></script>' . "\n";
                }, 1);
            }
            $fa_already_loaded = true; // Mark as loaded since we're adding it or it's already there
        }
        
        // Only enqueue free version if not already loaded and no Pro kit is set
        if (!$fa_already_loaded && empty($fa_pro_kit)) {
            wp_enqueue_style(
                'ac-immersive-map-font-awesome',
                'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css',
                array(),
                '6.5.2'
            );
        }
        
        // Plugin CSS
        wp_enqueue_style(
            'ac-immersive-map',
            AC_IMMERSIVE_MAP_PLUGIN_URL . 'assets/css/map.css',
            array('mapbox-gl-css'),
            AC_IMMERSIVE_MAP_VERSION
        );
        
        // Plugin JS
        wp_enqueue_script(
            'ac-immersive-map',
            AC_IMMERSIVE_MAP_PLUGIN_URL . 'assets/js/map.js',
            array('jquery', 'mapbox-gl-js'),
            AC_IMMERSIVE_MAP_VERSION,
            true
        );
        
        // Get settings
        $settings = $this->get_settings();
        
        // Get locations from ACF
        $locations = $this->get_locations();
        
        // Get sales managers from ACF
        $sales_managers = $this->get_sales_managers();
        
        // Debug: Log if locations are empty (only in debug mode)
        if (defined('WP_DEBUG') && WP_DEBUG && empty($locations)) {
            error_log('AC Immersive Map: No locations found. Check Settings > AC Immersive Map > Locations tab.');
        }
        
        // Localize script with data
        wp_localize_script('ac-immersive-map', 'immersiveMapData', array(
            'apiKey' => 'pk.eyJ1IjoiYWRhbWNoaWFyYXZhbGxlIiwiYSI6ImNtY2FxbzJpdjAxNWMyanB2MDE0MjhqeTIifQ.AM269LncqRDc_dIlVxvHYw',
            'locations' => $locations,
            'salesManagers' => $sales_managers,
            'settings' => $settings,
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ac_immersive_map_nonce'),
        ));
    }
    
    /**
     * Check if map should be loaded on current page
     */
    private function should_load_map() {
        global $post;
        
        // Check if shortcode is used in post content
        if (is_a($post, 'WP_Post') && has_shortcode($post->post_content, 'immersive_map')) {
            return true;
        }
        
        // Check if we're on a page/post with the map-wrap div
        // This is a fallback - ideally use shortcode
        if (is_a($post, 'WP_Post') && strpos($post->post_content, 'map-wrap') !== false) {
            return true;
        }
        
        // Check if current page is using a template that might contain the shortcode
        // This handles cases where shortcode is in the template file itself
        if (is_page()) {
            $template = get_page_template_slug();
            // Check for common template names that might use the map
            if ($template && (
                strpos($template, 'cloned') !== false ||
                strpos($template, 'map') !== false ||
                strpos($template, 'page-cloned') !== false
            )) {
                return true;
            }
            
            // Also check the actual template file being used
            $template_file = get_page_template();
            if ($template_file && (
                strpos($template_file, 'cloned') !== false ||
                strpos($template_file, 'map') !== false
            )) {
                return true;
            }
        }
        
        // Also check if forced to load (set by shortcode or filter)
        $force_load = apply_filters('ac_immersive_map_force_load', false);
        if ($force_load) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Get map center coordinates based on preset
     */
    private function get_map_center() {
        $preset = get_option('ac_immersive_map_center_preset', 'worldwide');
        
        // Preset coordinates (longitude, latitude)
        $presets = array(
            'worldwide' => array(12.5, 42.5), // Italy/Europe center for global view
            'north_america' => array(-98.5795, 39.8283), // USA center
            'europe' => array(10.0, 54.0), // Central Europe
            'asia' => array(100.0, 35.0), // Central Asia
            'south_america' => array(-60.0, -15.0), // Central South America
            'africa' => array(20.0, 0.0), // Central Africa
            'oceania' => array(135.0, -25.0), // Australia
            'middle_east' => array(45.0, 30.0), // Middle East
            'united_states' => array(-95.7129, 37.0902), // USA center
        );
        
        if ($preset === 'custom') {
            $custom = get_option('ac_immersive_map_center_custom', '12.5, 42.5');
            $coords = array_map('trim', explode(',', $custom));
            if (count($coords) === 2) {
                $lon = floatval($coords[0]);
                $lat = floatval($coords[1]);
                if (!is_nan($lon) && !is_nan($lat)) {
                    // Ensure numeric array with sequential keys for wp_localize_script
                    return array(0 => $lon, 1 => $lat);
                }
            }
        }
        
        // Return preset or default - ensure numeric array with sequential keys
        $result = isset($presets[$preset]) ? $presets[$preset] : $presets['worldwide'];
        // Ensure it's a numeric array (re-index if needed)
        return array_values($result);
    }
    
    /**
     * Get plugin settings
     */
    private function get_settings() {
        $categories = get_option('ac_immersive_map_categories', array());
        
        // Build category icon map
        $category_icons = array();
        if (!empty($categories)) {
            foreach ($categories as $category) {
                if (isset($category['name']) && isset($category['icon'])) {
                    $category_icons[$category['name']] = $category['icon'];
                }
            }
        }
        
        $map_center = $this->get_map_center();
        
        return array(
            'brandColor' => get_option('ac_immersive_map_brand_color', '#0066ff'),
            'accentColor' => get_option('ac_immersive_map_accent_color', '#ff0000'),
            'glassColor' => get_option('ac_immersive_map_glass_color', 'rgba(0,0,0,.55)'),
            'borderColor' => get_option('ac_immersive_map_border_color', 'rgba(255,255,255,.12)'),
            'textColor' => get_option('ac_immersive_map_text_color', '#f5f5f7'),
            'bgColor' => get_option('ac_immersive_map_bg_color', '#0b0c0f'),
            'categories' => $categories,
            'categoryIcons' => $category_icons,
            'defaultIcon' => get_option('ac_immersive_map_default_icon', ''),
            'showWeather' => get_option('ac_immersive_map_show_weather', '1') === '1',
            'ctaText' => get_option('ac_immersive_map_cta_text', 'Click for more'),
            'ctaClasses' => get_option('ac_immersive_map_cta_classes', 'map-cta-btn'),
            'drivingDirectionsText' => get_option('ac_immersive_map_driving_directions_text', 'Driving directions'),
            'mapCenter' => $map_center,
            'zoomLevel' => floatval(get_option('ac_immersive_map_zoom_level', '2.1')),
            'cardBorderRadius' => get_option('ac_immersive_map_card_border_radius', '12px'),
        );
    }
    
    /**
     * Get locations from ACF repeater field
     */
    private function get_locations() {
        $locations = array();
        
        // Get locations from ACF options page repeater field (if ACF is available)
        $repeater_locations = array();
        if (function_exists('get_field')) {
            $repeater_locations = get_field('ac_immersive_map_locations', 'option');
        }
        
        // Fallback to WordPress options if ACF is not available
        if (empty($repeater_locations)) {
            $repeater_locations = get_option('ac_immersive_map_locations', array());
        }
        
        if ($repeater_locations && is_array($repeater_locations)) {
            foreach ($repeater_locations as $location_data) {
                // Skip if no coordinates
                if (empty($location_data['coordinates'])) {
                    continue;
                }
                
                // Get title (use override if available, otherwise use title)
                $title = !empty($location_data['title_override']) ? $location_data['title_override'] : $location_data['title'];
                
                // Build link label from links array
                $link_labels = array();
                $links = isset($location_data['links']) && is_array($location_data['links']) ? $location_data['links'] : array();
                if (!empty($links)) {
                    foreach ($links as $link) {
                        if (isset($link['label']) && !empty($link['label'])) {
                            $link_labels[] = $link['label'];
                        }
                    }
                }
                $link_label = implode(', ', $link_labels);
                
                // Get logo URL if it's an image array
                $logo = '';
                if (!empty($location_data['logo'])) {
                    if (is_array($location_data['logo']) && isset($location_data['logo']['url'])) {
                        $logo = $location_data['logo']['url'];
                    } elseif (is_string($location_data['logo'])) {
                        $logo = $location_data['logo'];
                    }
                }
                
                // Validate and format coordinates
                $coords = $location_data['coordinates'] ?? '';
                if (!empty($coords)) {
                    $coords_parts = array_map('trim', explode(',', $coords));
                    if (count($coords_parts) === 2) {
                        $lat = floatval($coords_parts[0]);
                        $lon = floatval($coords_parts[1]);
                        // Validate ranges and format consistently
                        if ($lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180) {
                            $coords = number_format($lat, 6, '.', '') . ', ' . number_format($lon, 6, '.', '');
                        } else {
                            // Invalid coordinates - skip this location
                            continue;
                        }
                    } else {
                        // Invalid format - skip this location
                        continue;
                    }
                } else {
                    // No coordinates - skip this location
                    continue;
                }
                
                // Build location array
                $location = array(
                    'coords' => $coords,
                    'title' => $title ?: '',
                    'address' => isset($location_data['address']) ? $location_data['address'] : '',
                    'bu' => isset($location_data['business_unit']) ? $location_data['business_unit'] : '',
                    'buHq' => isset($location_data['business_unit_hq']) ? $location_data['business_unit_hq'] : '',
                    'linkLabel' => $link_label,
                    'links' => $links,
                    'linksHeader' => isset($location_data['links_header']) ? $location_data['links_header'] : '',
                    'video' => isset($location_data['video']) ? $location_data['video'] : '',
                    'logo' => $logo,
                    'phone' => isset($location_data['phone']) ? $location_data['phone'] : '',
                    'category' => isset($location_data['category']) ? $location_data['category'] : ''
                );
                
                $locations[] = $location;
            }
        }
        
        return $locations;
    }
    
    /**
     * Get sales managers with normalized coverage data
     */
    private function get_sales_managers() {
        $sales_managers = array();
        
        // Prefer new option-based storage
        $saved_managers = get_option('ac_immersive_map_sales_managers', array());
        if (!empty($saved_managers) && is_array($saved_managers)) {
            foreach ($saved_managers as $manager_data) {
                if (empty($manager_data['name'])) {
                    continue;
                }
                
                $photo = '';
                if (!empty($manager_data['photo'])) {
                    $photo = is_array($manager_data['photo']) && isset($manager_data['photo']['url'])
                        ? $manager_data['photo']['url']
                        : $manager_data['photo'];
                }
                
                $states = array();
                if (!empty($manager_data['states']) && is_array($manager_data['states'])) {
                    foreach ($manager_data['states'] as $state_code) {
                        $state_code = strtoupper(sanitize_text_field($state_code));
                        if ($state_code !== '' && preg_match('/^[A-Z]{2}$/', $state_code)) {
                            $states[] = $state_code;
                        }
                    }
                    $states = array_values(array_unique($states));
                }
                
                $countries = array();
                if (!empty($manager_data['countries']) && is_array($manager_data['countries'])) {
                    foreach ($manager_data['countries'] as $country_name) {
                        $country = trim(wp_strip_all_tags($country_name));
                        if ($country !== '') {
                            $countries[] = $country;
                        }
                    }
                    $countries = array_values(array_unique($countries));
                }
                
                $sales_managers[] = array(
                    'name' => $manager_data['name'],
                    'title' => isset($manager_data['title']) ? $manager_data['title'] : '',
                    'email' => isset($manager_data['email']) ? $manager_data['email'] : '',
                    'phone' => isset($manager_data['phone']) ? $manager_data['phone'] : '',
                    'photo' => $photo,
                    'states' => $states,
                    'countries' => $countries,
                    'regions' => array_values(array_unique(array_merge($states, $countries))),
                );
            }
            
            return $sales_managers;
        }
        
        // Legacy fallback: attempt to read from ACF repeater field
        $legacy_managers = array();
        if (function_exists('get_field')) {
            $legacy_managers = get_field('ac_immersive_map_sales_managers', 'option');
        }
        if (empty($legacy_managers)) {
            $legacy_managers = get_option('ac_immersive_map_sales_managers', array());
        }
        
        if ($legacy_managers && is_array($legacy_managers)) {
            foreach ($legacy_managers as $manager_data) {
                if (empty($manager_data['name'])) {
                    continue;
                }
                
                $photo = '';
                if (!empty($manager_data['photo'])) {
                    $photo = is_array($manager_data['photo']) && isset($manager_data['photo']['url'])
                        ? $manager_data['photo']['url']
                        : $manager_data['photo'];
                }
                
                $states = array();
                $countries = array();
                $regions_raw = isset($manager_data['regions']) ? $manager_data['regions'] : '';
                if (!empty($regions_raw)) {
                    $tokens = is_array($regions_raw) ? $regions_raw : explode(',', $regions_raw);
                    foreach ($tokens as $token) {
                        $value = strtoupper(trim($token));
                        if (preg_match('/^[A-Z]{2}$/', $value)) {
                            $states[] = $value;
                        } else {
                            $country = trim($token);
                            if ($country !== '') {
                                $countries[] = $country;
                            }
                        }
                    }
                }
                
                $sales_managers[] = array(
                    'name' => $manager_data['name'],
                    'title' => isset($manager_data['title']) ? $manager_data['title'] : '',
                    'email' => isset($manager_data['email']) ? $manager_data['email'] : '',
                    'phone' => isset($manager_data['phone']) ? $manager_data['phone'] : '',
                    'photo' => $photo,
                    'states' => array_values(array_unique($states)),
                    'countries' => array_values(array_unique($countries)),
                    'regions' => array_values(array_unique(array_merge($states, $countries))),
                );
            }
        }
        
        return $sales_managers;
    }
    
    /**
     * Map shortcode handler
     * 
     * Usage: [immersive_map]
     * 
     * @param array $atts Shortcode attributes
     * @return string Shortcode output
     */
    public function map_shortcode($atts = array()) {
        $atts = shortcode_atts(array(
            'height' => '100vh',
        ), $atts, 'immersive_map');
        
        // Mark that shortcode has been rendered
        self::$shortcode_rendered = true;
        
        // Force enqueue scripts for this page
        add_filter('ac_immersive_map_force_load', '__return_true');
        
        // Get welcome text from settings
        $welcome_text = get_option('ac_immersive_map_welcome_text', 'Locations');
        
        // Get categories to determine if filter should be shown
        $categories = get_option('ac_immersive_map_categories', array());
        $show_filter = !empty($categories);
        
        // Get color settings to prevent flash of wrong colors
        $brand_color = get_option('ac_immersive_map_brand_color', '#0066ff');
        $accent_color = get_option('ac_immersive_map_accent_color', '#ff0000');
        $glass_color = get_option('ac_immersive_map_glass_color', 'rgba(0,0,0,.55)');
        $border_color = get_option('ac_immersive_map_border_color', 'rgba(255,255,255,.12)');
        $text_color = get_option('ac_immersive_map_text_color', '#f5f5f7');
        $bg_color = get_option('ac_immersive_map_bg_color', '#0b0c0f');
        $card_border_radius = get_option('ac_immersive_map_card_border_radius', '12px');
        
        // Get CTA classes for styling
        $cta_classes = get_option('ac_immersive_map_cta_classes', 'map-cta-btn');
        
        // Render map HTML directly in shortcode
        ob_start();
        ?>
        <style>
            :root {
                --brand: <?php echo esc_attr($brand_color); ?>;
                --accent: <?php echo esc_attr($accent_color); ?>;
                --glass: <?php echo esc_attr($glass_color); ?>;
                --border: <?php echo esc_attr($border_color); ?>;
                --text: <?php echo esc_attr($text_color); ?>;
                --bg: <?php echo esc_attr($bg_color); ?>;
                --card-border-radius: <?php echo esc_attr($card_border_radius); ?>;
            }
            /* Ensure sidebar closes properly on desktop */
            #map-wrap.sidebar-closed #sidebar,
            #map-wrap.closed #sidebar,
            #map-wrap.sidebar-hidden #sidebar,
            #sidebar.sidebar-closed,
            #sidebar.closed,
            #sidebar.sidebar-hidden,
            #sidebar.hidden {
                transform: translateX(-100%) !important;
                visibility: hidden !important;
                opacity: 0 !important;
                pointer-events: none !important;
            }
            @media (min-width: 768px) {
                /* Hide sidebar toggle button on desktop */
                #sidebarTab {
                    display: none !important;
                }
                #map-wrap.sidebar-closed #sidebar,
                #map-wrap.closed #sidebar,
                #map-wrap.sidebar-hidden #sidebar,
                #sidebar.sidebar-closed,
                #sidebar.closed,
                #sidebar.sidebar-hidden,
                #sidebar.hidden {
                    transform: translateX(-100%) !important;
                    visibility: hidden !important;
                    opacity: 0 !important;
                    pointer-events: none !important;
                    width: 0 !important;
                    overflow: hidden !important;
                    max-width: 0 !important;
                    padding: 0 !important;
                    margin: 0 !important;
                }
            }
            /* Button styling - all buttons in the map */
            <?php
            // Parse CTA classes and create CSS rules
            $cta_class_array = array_filter(array_map('trim', explode(' ', $cta_classes)));
            if (!empty($cta_class_array)) {
                $cta_selectors = array();
                foreach ($cta_class_array as $class) {
                    $cta_selectors[] = 'button.' . esc_attr($class);
                }
                $cta_selector = implode(', ', $cta_selectors);
            } else {
                $cta_selector = 'button.map-cta-btn';
            }
            ?>
            /* CTA buttons and driving directions buttons */
            button.kc-btn,
            button.kc-seconday,
            button.kc-secondary,
            <?php echo $cta_selector; ?>,
            button[class*="map-cta"],
            button[class*="driving-directions"],
            button.map-driving-directions,
            #map-wrap button:not(#sidebarTab):not(#resetBtn):not(#themeToggle):not(.vo-close):not(.mapboxgl-ctrl-zoom-in):not(.mapboxgl-ctrl-zoom-out):not(.sb-tab) {
                background: transparent !important;
                color: white !important;
                border: none !important;
                border-radius: 0 !important;
                text-transform: uppercase !important;
                padding: 0.5rem 1rem !important;
                margin: 0 !important;
                font: inherit !important;
                cursor: pointer !important;
                display: inline-block !important;
                box-shadow: none !important;
                outline: none !important;
                -webkit-appearance: none !important;
                -moz-appearance: none !important;
                appearance: none !important;
                text-align: center !important;
                transition: background 0.2s, color 0.2s !important;
            }
            button.kc-btn:hover,
            button.kc-seconday:hover,
            button.kc-secondary:hover,
            <?php echo $cta_selector; ?>:hover,
            button[class*="map-cta"]:hover,
            button[class*="driving-directions"]:hover,
            button.map-driving-directions:hover,
            #map-wrap button:not(#sidebarTab):not(#resetBtn):not(#themeToggle):not(.vo-close):not(.mapboxgl-ctrl-zoom-in):not(.mapboxgl-ctrl-zoom-out):not(.sb-tab):hover,
            a.kc-btn:hover,
            a.kc-seconday:hover,
            a.kc-secondary:hover,
            a[class*="map-cta"]:hover,
            a[class*="driving-directions"]:hover,
            a.map-driving-directions:hover,
            #map-wrap a:not(.vo-close):hover {
                background: white !important;
                color: black !important;
                border: none !important;
            }
            /* Specific styling for directions button/link - white text and uppercase */
            button[class*="driving-directions"],
            button.map-driving-directions,
            button[class*="directions"],
            #map-wrap button[data-action*="directions"],
            #map-wrap button[data-action*="driving"],
            a[class*="driving-directions"],
            a.map-driving-directions,
            a[href*="maps.google.com"],
            a[href*="maps.apple.com"],
            a[href*="waze.com"],
            #map-wrap a.mb-4,
            <?php
            // Also target links with CTA classes that contain directions text
            if (!empty($cta_class_array)) {
                foreach ($cta_class_array as $class) {
                    echo 'a.' . esc_attr($class) . '[href*="maps"], ';
                }
            }
            ?>
            a[class*="map-cta"][href*="maps"] {
                color: white !important;
                text-transform: uppercase !important;
            }
            /* Remove border and hover effect from X (close) button */
            .vo-close,
            button.vo-close {
                border: none !important;
                background: transparent !important;
            }
            .vo-close:hover,
            button.vo-close:hover {
                border: none !important;
                background: transparent !important;
                background-color: transparent !important;
                color: inherit !important;
            }
            /* Compact sidebar list items */
            #list,
            #list li,
            .sb-list,
            .sb-list li {
                margin: 0 !important;
                padding: 0 !important;
            }
            /* Make list items use grid - title on top (col-12), content below in 2 columns (col-6 each) */
            #list li,
            .sb-list li {
                margin-bottom: 0.5rem !important;
                padding: 0.5rem !important;
                display: grid !important;
                grid-template-columns: 1fr !important;
                gap: 0.25rem 0 !important;
            }
            /* Compact spacing within list items */
            #list li p,
            .sb-list li p,
            #list li div,
            .sb-list li div,
            #list li span,
            .sb-list li span {
                margin: 0.25rem 0 !important;
                padding: 0 !important;
                line-height: 1.3 !important;
            }
            /* Title/main content on top - full width (col-12) */
            #list li h3,
            .sb-list li h3,
            #list li .location-title,
            .sb-list li .location-title,
            #list li strong,
            .sb-list li strong {
                grid-column: 1 !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                font-size: 0.9rem !important;
                line-height: 1.2 !important;
            }
            /* Content row below title - 2 column grid (col-6 each) - side by side */
            #list li .location-content-row,
            .sb-list li .location-content-row {
                display: grid !important;
                grid-template-columns: 1fr 1fr !important;
                gap: 0.5rem !important;
                width: 100% !important;
                margin: 0.25rem 0 0 0 !important;
            }
            /* Ensure left and right columns are in a row (not stacked) */
            #list li .location-content-row > div:first-child,
            .sb-list li .location-content-row > div:first-child {
                grid-column: 1 !important;
                display: flex !important;
                flex-direction: column !important;
                gap: 0.25rem !important;
            }
            #list li .location-content-row > div:last-child,
            .sb-list li .location-content-row > div:last-child {
                grid-column: 2 !important;
                display: flex !important;
                flex-direction: column !important;
                gap: 0.25rem !important;
                align-items: flex-end !important;
            }
            #list li > div:has(.location-address),
            .sb-list li > div:has(.location-address),
            #list li > div:has(address),
            .sb-list li > div:has(address) {
                display: grid !important;
                grid-template-columns: 1fr 1fr !important;
                gap: 0.5rem !important;
                width: 100% !important;
            }
            /* Left column (col-6): Address and website button */
            #list li .location-address,
            .sb-list li .location-address,
            #list li address,
            .sb-list li address,
            #list li a[class*="map-cta"],
            .sb-list li a[class*="map-cta"],
            #list li a[href*="website"],
            .sb-list li a[href*="website"],
            #list li a:has-text("Visit website"),
            .sb-list li a:has-text("Visit website") {
                grid-column: 1 !important;
                text-align: left !important;
                font-size: 0.85rem !important;
                color: rgba(255, 255, 255, 0.7) !important;
                padding: 0 !important;
                margin: 0.125rem 0 !important;
            }
            /* Right column (col-6): Phone and weather */
            #list li .location-phone,
            .sb-list li .location-phone,
            #list li a[href^="tel:"],
            .sb-list li a[href^="tel:"],
            #list li .location-weather,
            .sb-list li .location-weather,
            #list li .weather-time,
            .sb-list li .weather-time {
                grid-column: 2 !important;
                text-align: right !important;
                font-size: 0.85rem !important;
                color: rgba(255, 255, 255, 0.7) !important;
                padding: 0 !important;
                margin: 0.125rem 0 !important;
            }
            /* Fallback for other secondary info */
            #list li .location-meta,
            .sb-list li .location-meta,
            #list li .location-details,
            .sb-list li .location-details,
            #list li .location-category,
            .sb-list li .location-category,
            #list li .location-bu,
            .sb-list li .location-bu {
                width: 100% !important;
                text-align: left !important;
                font-size: 0.85rem !important;
                color: rgba(255, 255, 255, 0.7) !important;
                padding: 0 !important;
                margin: 0.125rem 0 !important;
            }
            /* Compact header and search */
            .sb-header {
                padding: 100px 0 0.75rem 0 !important;
                margin-bottom: 0.75rem !important;
                margin-top: 0 !important;
            }
            .sb-header h1 {
                margin: 0 !important;
                padding: 0 !important;
                font-size: 1.5rem !important;
                line-height: 1.3 !important;
                overflow: hidden !important;
                text-overflow: ellipsis !important;
                word-wrap: break-word !important;
            }
            .sb-search {
                padding: 0.5rem 0 !important;
                margin-bottom: 0.5rem !important;
                margin-top: 0 !important;
            }
            /* Mobile-specific adjustments to prevent overlap */
            @media (max-width: 768px) {
                .sb-header {
                    padding: 100px 0 1rem 0 !important;
                    margin-bottom: 1rem !important;
                }
                .sb-header h1 {
                    font-size: 1.25rem !important;
                    line-height: 1.4 !important;
                }
                #sidebar {
                    padding-top: 0 !important;
                }
            }
            .sb-search input,
            .sb-search select {
                margin-bottom: 0.5rem !important;
                padding: 0.4rem !important;
                font-size: 0.9rem !important;
            }
            /* Reduce overall sidebar padding */
            #sidebar {
                padding: 0.75rem !important;
            }
            /* Mapbox zoom controls - style with brand color and FontAwesome icons */
            .mapboxgl-ctrl-group {
                z-index: 100 !important;
                position: relative !important;
                border: none !important;
                box-shadow: none !important;
                display: block !important;
                visibility: visible !important;
                opacity: 1 !important;
            }
            /* Shift zoom controls to the right on desktop when sidebar is open */
            @media (min-width: 768px) {
                #map-wrap .mapboxgl-ctrl-top-left,
                .mapboxgl-ctrl-top-left {
                    left: calc(12px + 360px) !important;
                    top: 20px !important;
                    display: block !important;
                    visibility: visible !important;
                    opacity: 1 !important;
                    z-index: 100 !important;
                    position: absolute !important;
                }
            }
            /* On mobile, position at 75px from top and 5px from left */
            @media (max-width: 767px) {
                #map-wrap .mapboxgl-ctrl-top-left,
                .mapboxgl-ctrl-top-left {
                    top: 75px !important;
                    left: 5px !important;
                }
            }
            .mapboxgl-ctrl-zoom-in,
            .mapboxgl-ctrl-zoom-out {
                background-color: var(--brand) !important;
                background: var(--brand) !important;
                border: none !important;
                color: white !important;
                width: 30px !important;
                height: 30px !important;
                border-radius: 50% !important;
                display: flex !important;
                visibility: visible !important;
                opacity: 1 !important;
                align-items: center !important;
                justify-content: center !important;
                font-size: 16px !important;
                cursor: pointer !important;
                position: relative !important;
                z-index: 100 !important;
            }
            /* Make FontAwesome icons white */
            .mapboxgl-ctrl-zoom-in i,
            .mapboxgl-ctrl-zoom-out i {
                color: white !important;
            }
            .mapboxgl-ctrl-zoom-in:hover,
            .mapboxgl-ctrl-zoom-out:hover {
                background-color: var(--brand) !important;
                background: var(--brand) !important;
                opacity: 0.8 !important;
            }
            .mapboxgl-ctrl-zoom-in .mapboxgl-ctrl-icon,
            .mapboxgl-ctrl-zoom-out .mapboxgl-ctrl-icon {
                display: none !important;
            }
            /* Compact any nested elements */
            #list li *,
            .sb-list li * {
                font-size: 0.85rem !important;
            }
            #list li h1,
            #list li h2,
            #list li h3,
            #list li h4,
            .sb-list li h1,
            .sb-list li h2,
            .sb-list li h3,
            .sb-list li h4 {
                font-size: 0.95rem !important;
                margin: 0 0 0.25rem 0 !important;
            }
            <?php
            // Output custom CSS from settings
            $custom_css = get_option('ac_immersive_map_custom_css', '');
            if (!empty($custom_css)) {
                echo "\n            /* Custom CSS from settings */\n";
                echo $custom_css . "\n";
            }
            ?>
        </style>
        <div id="map-wrap">
            <div id="sidebar" class="balance">
                <div class="sb-header pt-0 mt-0">
                    <h1 class="sb-title-hero text-white text-center font-36 pb-3" style="line-height: 1.3em!important; margin: 0!important; padding: 0!important;"><?php echo wp_kses_post($welcome_text); ?></h1>
                    <div class="sb-stats d-none"><span id="countVisible">0</span> / <span id="countTotal">0</span></div>
                </div>
                <div class="sb-search py-3">
                    <?php if ($show_filter): ?>
                    <select id="buFilter" aria-label="Filter by business unit" style="display: block;">
                        <option value="all">All business units</option>
                    </select>
                    <?php endif; ?>
                    <input id="searchBox" type="text" placeholder="Enter a reps name or your state/country" class="d-block">
                    <div class="sb-tabs" style="display: flex; gap: 2px; margin-top: 12px; background: rgba(255,255,255,0.05); border-radius: 6px; padding: 2px;">
                        <button class="sb-tab active" data-filter="locations" type="button" style="flex: 1; padding: 12px 16px !important; background: var(--accent) !important; border: none !important; border-radius: 4px !important; color: #fff !important; cursor: pointer !important; font-size: 12px !important; font-weight: 600 !important; display: flex !important; align-items: center !important; justify-content: center !important; text-align: center !important; box-shadow: 0 2px 4px rgba(0,0,0,0.2) !important; position: relative !important; min-height: 40px !important; text-transform: none !important; line-height: 1.2 !important; margin: 0 !important; margin-bottom: 0 !important; margin-top: 0 !important; margin-bottom: 0!important;">Locations</button>
                        <button class="sb-tab" data-filter="global-reps" type="button" style="flex: 1; padding: 12px 16px !important; background: transparent !important; border: none !important; border-radius: 4px !important; color: rgba(255,255,255,0.6) !important; cursor: pointer !important; font-size: 12px !important; font-weight: 600 !important; display: flex !important; align-items: center !important; justify-content: center !important; text-align: center !important; position: relative !important; min-height: 40px !important; text-transform: none !important; line-height: 1.2 !important; margin: 0 !important; margin-bottom: 0 !important; margin-top: 0 !important; margin-bottom: 0px!important">Global Reps</button>
                        <button class="sb-tab" data-filter="outside-reps" type="button" style="flex: 1; padding: 12px 16px !important; background: transparent !important; border: none !important; border-radius: 4px !important; color: rgba(255,255,255,0.6) !important; cursor: pointer !important; font-size: 12px !important; font-weight: 600 !important; display: flex !important; align-items: center !important; justify-content: center !important; text-align: center !important; position: relative !important; min-height: 40px !important; text-transform: none !important; line-height: 1.2 !important; margin: 0 !important; margin-bottom: 0 !important; margin-top: 0 !important; margin-bottom: 0px!important">Outside Reps</button>
                    </div>
                </div>
                <ul id="list" class="sb-list"></ul>
            </div>

            <button id="sidebarTab" title="Toggle sidebar" type="button" aria-label="Toggle sidebar">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 12l4-4-4-4"/>
                </svg>
            </button>
            <button id="resetBtn" title="Reset view" type="button" aria-label="Reset view" style="background: transparent !important;">RESET</button>
            <button id="themeToggle" title="Toggle light/dark" type="button" aria-label="Toggle theme" style="background: transparent !important;">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="8" cy="8" r="3"/>
                    <path d="M8 1v2M8 13v2M1 8h2M13 8h2M2.3 2.3l1.4 1.4M12.3 12.3l1.4 1.4M2.3 13.7l1.4-1.4M12.3 3.7l1.4-1.4"/>
                </svg>
            </button>

            <div id="business-map"></div>
        </div>

        <!-- Global video overlay (used when a popup video is clicked) -->
        <div id="videoOverlay" aria-hidden="true" role="dialog">
            <div class="vo-modal">
                <button class="vo-close" type="button" aria-label="Close video" style="border: none !important; outline: none !important;">&times;</button>
                <iframe src="" loading="lazy" allow="accelerometer; gyroscope; autoplay; encrypted-media; picture-in-picture;" allowfullscreen="true"></iframe>
            </div>
        </div>
        
        <script>
        (function() {
            // Function to restructure sidebar list items into 2-column layout
            function restructureSidebarItems() {
                var listItems = document.querySelectorAll('#list li, .sb-list li');
                listItems.forEach(function(li) {
                    // Skip if already restructured
                    if (li.querySelector('.location-content-row')) {
                        return;
                    }
                    
                    // Find title (h3, strong, or .location-title)
                    var title = li.querySelector('h3, .location-title, strong');
                    if (!title) return;
                    
                    // Get all elements after the title
                    var allChildren = Array.from(li.children);
                    var titleIndex = allChildren.indexOf(title);
                    var contentElements = allChildren.slice(titleIndex + 1);
                    
                    if (contentElements.length === 0) return;
                    
                    // Create wrapper div for 2-column layout
                    var wrapper = document.createElement('div');
                    wrapper.className = 'location-content-row';
                    wrapper.style.cssText = 'display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; width: 100%;';
                    
                    // Create left column (address + website button)
                    var leftCol = document.createElement('div');
                    leftCol.style.cssText = 'grid-column: 1; text-align: left; display: flex; flex-direction: column; gap: 0.25rem;';
                    
                    // Create right column (phone + weather)
                    var rightCol = document.createElement('div');
                    rightCol.style.cssText = 'grid-column: 2; text-align: right; display: flex; flex-direction: column; gap: 0.25rem; align-items: flex-end;';
                    
                    // Distribute content
                    contentElements.forEach(function(el) {
                        var text = el.textContent.toLowerCase();
                        var isAddress = text.includes('address') || el.classList.contains('location-address') || el.tagName === 'ADDRESS';
                        var isWebsite = text.includes('website') || text.includes('visit') || el.classList.contains('map-cta') || (el.tagName === 'A' && el.href && !el.href.startsWith('tel:'));
                        var isPhone = text.includes('phone') || el.href && el.href.startsWith('tel:') || el.classList.contains('location-phone');
                        var isWeather = text.includes('weather') || text.includes('°') || text.includes('pm') || text.includes('am') || el.classList.contains('weather') || el.classList.contains('location-weather');
                        
                        if (isAddress || isWebsite) {
                            leftCol.appendChild(el);
                        } else if (isPhone || isWeather) {
                            rightCol.appendChild(el);
                        } else {
                            // Default to left column
                            leftCol.appendChild(el);
                        }
                    });
                    
                    wrapper.appendChild(leftCol);
                    wrapper.appendChild(rightCol);
                    
                    // Insert wrapper after title
                    title.parentNode.insertBefore(wrapper, title.nextSibling);
                });
            }
            
            // Function to replace Mapbox zoom icons with FontAwesome
            function replaceZoomIcons() {
                // Wait for map to be initialized
                setTimeout(function() {
                    var zoomIn = document.querySelector('.mapboxgl-ctrl-zoom-in');
                    var zoomOut = document.querySelector('.mapboxgl-ctrl-zoom-out');
                    
                    if (zoomIn && !zoomIn.querySelector('i.fa-plus')) {
                        // Hide default icon and add FontAwesome plus icon
                        var iconIn = zoomIn.querySelector('.mapboxgl-ctrl-icon');
                        if (iconIn) {
                            iconIn.style.display = 'none';
                        }
                        var faPlus = document.createElement('i');
                        faPlus.className = 'fa-solid fa-plus';
                        faPlus.style.color = 'white';
                        faPlus.style.fontSize = '14px';
                        zoomIn.appendChild(faPlus);
                    }
                    
                    if (zoomOut && !zoomOut.querySelector('i.fa-minus')) {
                        // Hide default icon and add FontAwesome minus icon
                        var iconOut = zoomOut.querySelector('.mapboxgl-ctrl-icon');
                        if (iconOut) {
                            iconOut.style.display = 'none';
                        }
                        var faMinus = document.createElement('i');
                        faMinus.className = 'fa-solid fa-minus';
                        faMinus.style.color = 'white';
                        faMinus.style.fontSize = '14px';
                        zoomOut.appendChild(faMinus);
                    }
                }, 500);
            }
            
            // Run restructuring when DOM is ready
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', function() {
                    setTimeout(restructureSidebarItems, 100);
                    replaceZoomIcons();
                });
            } else {
                setTimeout(restructureSidebarItems, 100);
                replaceZoomIcons();
            }
            
            // Also run after a short delay to catch dynamically created content
            setTimeout(function() {
                restructureSidebarItems();
                replaceZoomIcons();
            }, 500);
            setTimeout(function() {
                restructureSidebarItems();
                replaceZoomIcons();
            }, 1000);
            setTimeout(function() {
                restructureSidebarItems();
                replaceZoomIcons();
            }, 2000);
            
            // Use MutationObserver to catch content added dynamically
            if (typeof MutationObserver !== 'undefined') {
                var observer = new MutationObserver(function(mutations) {
                    var shouldRestructure = false;
                    mutations.forEach(function(mutation) {
                        if (mutation.addedNodes.length > 0) {
                            mutation.addedNodes.forEach(function(node) {
                                if (node.nodeType === 1) { // Element node
                                    if (node.tagName === 'LI' || 
                                        (node.querySelector && node.querySelector('li'))) {
                                        shouldRestructure = true;
                                    }
                                }
                            });
                        }
                    });
                    if (shouldRestructure) {
                        restructureSidebarItems();
                    }
                    // Also check for zoom controls
                    if (document.querySelector('.mapboxgl-ctrl-zoom-in') || document.querySelector('.mapboxgl-ctrl-zoom-out')) {
                        replaceZoomIcons();
                    }
                });
                
                // Observe the map-wrap container for changes
                var mapWrap = document.getElementById('map-wrap');
                if (mapWrap) {
                    observer.observe(mapWrap, {
                        childList: true,
                        subtree: true
                    });
                }
            }
        })();
        </script>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Render map HTML structure (for footer rendering if needed)
     * Note: This is mainly kept for backward compatibility. 
     * The shortcode renders the HTML directly.
     */
    public function render_map_html() {
        // Only render on frontend when needed
        if (is_admin()) {
            return;
        }
        
        // Check if forced to load (via shortcode)
        $force_load = apply_filters('ac_immersive_map_force_load', false);
        
        // Check if map should be rendered (shortcode or other method)
        if (!$force_load && !$this->should_load_map()) {
            return;
        }
        
        // The shortcode already renders everything including the video overlay
        // So we should never render anything here when the shortcode is used
        if (self::$shortcode_rendered) {
            return; // Shortcode already rendered everything, don't duplicate
        }
        
        // Also check if shortcode is in post content (backward compatibility check)
        global $post;
        if (is_a($post, 'WP_Post') && has_shortcode($post->post_content, 'immersive_map')) {
            return; // Shortcode already rendered everything
        }
        
        // Check output buffer for map-wrap or videoOverlay (shortcode includes them)
        $output = ob_get_contents() ?: '';
        if (strpos($output, 'id="map-wrap"') !== false || strpos($output, 'id="videoOverlay"') !== false) {
            return; // Shortcode already rendered everything
        }
        
        // Fallback: render video overlay only if shortcode wasn't used
        // This should rarely happen now since shortcode is the primary method
        ?>
        <!-- Global video overlay (used when a popup video is clicked) -->
        <div id="videoOverlay" aria-hidden="true" role="dialog">
            <div class="vo-modal">
                <button class="vo-close" type="button" aria-label="Close video" style="border: none !important; outline: none !important;">&times;</button>
                <iframe src="" loading="lazy" allow="accelerometer; gyroscope; autoplay; encrypted-media; picture-in-picture;" allowfullscreen="true"></iframe>
            </div>
        </div>
        <?php
    }
}

/**
 * Initialize plugin
 */
function ac_immersive_map_init() {
    return AC_Immersive_Map::get_instance();
}

// Initialize plugin
ac_immersive_map_init();
