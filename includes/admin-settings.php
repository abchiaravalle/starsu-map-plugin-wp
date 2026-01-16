<?php
/**
 * Admin Settings for AC Immersive Map
 * 
 * @package AC_Immersive_Map
 * @version 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin settings class
 */
class AC_Immersive_Map_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        // Register menu early to ensure it exists before post type registration
        add_action('admin_menu', array($this, 'add_admin_menu'), 5);
        add_action('admin_init', array($this, 'register_settings'));
        
        // AJAX handlers for saving settings
        add_action('wp_ajax_ac_immersive_map_save_settings', array($this, 'ajax_save_settings'));
        
        // AJAX handlers for saving locations (separate from settings)
        add_action('wp_ajax_ac_immersive_map_save_locations', array($this, 'ajax_save_locations'));
        
        // Handle sales managers form submission (non-AJAX, for fallback when ACF not available)
        add_action('admin_init', array($this, 'handle_sales_managers_save'));
        
        // Hook into settings save process
        add_action('update_option', array($this, 'log_option_update'), 10, 3);
        add_action('add_option', array($this, 'log_option_add'), 10, 2);
    }
    
    /**
     * AJAX handler for saving settings
     */
    public function ajax_save_settings() {
        // Verify nonce - check both possible field names
        $nonce = isset($_POST['nonce']) ? $_POST['nonce'] : (isset($_POST['ac_immersive_map_settings_nonce']) ? $_POST['ac_immersive_map_settings_nonce'] : '');
        
        error_log('=== NONCE VERIFICATION ===');
        error_log('Nonce in POST[nonce]: ' . (isset($_POST['nonce']) ? 'YES' : 'NO'));
        error_log('Nonce in POST[ac_immersive_map_settings_nonce]: ' . (isset($_POST['ac_immersive_map_settings_nonce']) ? 'YES' : 'NO'));
        error_log('Nonce value: ' . substr($nonce, 0, 20) . '...');
        
        if (empty($nonce) || !wp_verify_nonce($nonce, 'ac_immersive_map_save_settings')) {
            error_log('Nonce verification FAILED');
            error_log('POST keys: ' . implode(', ', array_keys($_POST)));
            wp_send_json_error(array('message' => 'Security check failed. Please refresh and try again.'));
            return;
        }
        
        error_log('Nonce verification PASSED');
        
        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'You do not have permission to save settings.'));
            return;
        }
        
        error_log('=== AJAX SETTINGS SAVE ===');
        error_log('POST data: ' . print_r($_POST, true));
        
        // Get all settings from POST
        $settings_to_save = array(
            'ac_immersive_map_brand_color',
            'ac_immersive_map_accent_color',
            'ac_immersive_map_glass_color',
            'ac_immersive_map_border_color',
            'ac_immersive_map_text_color',
            'ac_immersive_map_bg_color',
            'ac_immersive_map_default_icon',
            'ac_immersive_map_welcome_text',
            'ac_immersive_map_show_weather',
                'ac_immersive_map_cta_text',
                'ac_immersive_map_cta_classes',
                'ac_immersive_map_driving_directions_text',
                'ac_immersive_map_center_preset',
            'ac_immersive_map_center_custom',
            'ac_immersive_map_zoom_level',
            'ac_immersive_map_card_border_radius',
            'ac_immersive_map_fontawesome_pro_kit',
            'ac_immersive_map_custom_css',
        );
        
        $saved_count = 0;
        $errors = array();
        
        // Checkbox settings that need special handling (not in POST when unchecked)
        $checkbox_settings = array('ac_immersive_map_show_weather');
        
        foreach ($settings_to_save as $setting) {
            // Handle checkboxes specially - they don't appear in POST when unchecked
            if (in_array($setting, $checkbox_settings)) {
                $value = isset($_POST[$setting]) ? '1' : '0';
            } else {
                // Skip if not in POST (except for checkboxes which we handled above)
                if (!isset($_POST[$setting])) {
                    continue;
                }
                $value = $_POST[$setting];
            }
            
            // Sanitize based on setting type
            if (is_string($value)) {
                // Special handling for custom CSS
                if ($setting === 'ac_immersive_map_custom_css') {
                    // Use the registered sanitize callback for CSS
                    global $wp_registered_settings;
                    if (isset($wp_registered_settings[$setting]['sanitize_callback']) && 
                        is_callable($wp_registered_settings[$setting]['sanitize_callback'])) {
                        $value = call_user_func($wp_registered_settings[$setting]['sanitize_callback'], $value);
                    } else {
                        // Fallback: strip tags and dangerous content
                        $value = strip_tags($value);
                        $value = preg_replace('/javascript:/i', '', $value);
                        $value = preg_replace('/on\w+\s*=/i', '', $value);
                    }
                } elseif (strpos($setting, '_color') !== false) {
                    // For color values, allow hex and rgba
                    if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value) || 
                        preg_match('/^rgba?\([\d\s.,]+\)$/', $value)) {
                        $value = sanitize_text_field($value);
                    } else {
                        error_log("⚠ Invalid color format for $setting: $value");
                        $value = sanitize_text_field($value); // Still sanitize, but log warning
                    }
                } else {
                    $value = sanitize_text_field($value);
                }
            }
            
            // Get current value to check if it changed
            $current_value = get_option($setting, '');
            
            error_log("Saving $setting: " . var_export($value, true));
            error_log("Current value: " . var_export($current_value, true));
            
            // Compare as strings to handle type differences
            if ((string)$value !== (string)$current_value) {
                // Direct database update to bypass any registered sanitization callbacks
                global $wpdb;
                $rows_affected = $wpdb->update(
                    $wpdb->options,
                    array('option_value' => $value),
                    array('option_name' => $setting),
                    array('%s'),
                    array('%s')
                );
                
                // $wpdb->update returns false on error, or number of rows affected (0 if no change)
                if ($rows_affected === false) {
                    // Database error - try fallback
                    error_log("⚠ DB update failed for $setting, trying update_option fallback");
                    $result = update_option($setting, $value, false);
                    if ($result !== false) {
                        error_log("✓ Saved $setting successfully (via update_option fallback)");
                        $saved_count++;
                    } else {
                        error_log("✗ Failed to save $setting (both methods failed)");
                        $errors[] = $setting;
                    }
                } else if ($rows_affected > 0) {
                    // Clear cache
                    wp_cache_delete($setting, 'options');
                    error_log("✓ Saved $setting successfully ($rows_affected row(s) updated)");
                    $saved_count++;
                } else {
                    // No rows affected - value might already be set (but we checked, so this shouldn't happen)
                    error_log("⚠ No rows affected for $setting (unexpected)");
                    // Try update_option anyway
                    $result = update_option($setting, $value, false);
                    if ($result !== false) {
                        error_log("✓ Saved $setting successfully (via update_option)");
                        $saved_count++;
                    } else {
                        // Maybe option doesn't exist yet - try add_option
                        $result = add_option($setting, $value, '', 'no');
                        if ($result) {
                            error_log("✓ Created $setting (option didn't exist)");
                            $saved_count++;
                        } else {
                            error_log("✗ Failed to save $setting (all methods failed)");
                            $errors[] = $setting;
                        }
                    }
                }
            } else {
                error_log("⊙ Skipped $setting (value unchanged)");
                // Still count as "saved" since it's already correct
                $saved_count++;
            }
        }
        
        // Handle categories separately (it's an array)
        if (isset($_POST['ac_immersive_map_categories'])) {
            $categories = $_POST['ac_immersive_map_categories'];
            // Handle JSON string if sent as string
            if (is_string($categories)) {
                $categories = json_decode(stripslashes($categories), true);
            }
            // Basic sanitization for categories array
            if (is_array($categories)) {
                $sanitized_categories = array();
                foreach ($categories as $cat) {
                    if (isset($cat['name']) && !empty($cat['name'])) {
                        $sanitized_categories[] = array(
                            'name' => sanitize_text_field($cat['name']),
                            'icon' => isset($cat['icon']) ? sanitize_text_field($cat['icon']) : ''
                        );
                    }
                }
                error_log("Saving categories: " . print_r($sanitized_categories, true));
                update_option('ac_immersive_map_categories', $sanitized_categories);
                $saved_count++;
            }
        }
        
        error_log("=== Saved $saved_count settings ===");
        
        if ($saved_count > 0) {
            wp_send_json_success(array(
                'message' => "Settings saved successfully! ($saved_count settings updated)",
                'saved_count' => $saved_count
            ));
        } else {
            wp_send_json_error(array(
                'message' => 'No settings were saved. Please check the debug log.',
                'errors' => $errors
            ));
        }
    }
    
    /**
     * Handle settings form submission manually
     */
    public function handle_settings_save() {
        // Only process if this is our settings form
        if (!isset($_POST['option_page']) || $_POST['option_page'] !== 'ac_immersive_map_settings') {
            return;
        }
        
        // Only process if action is update
        if (!isset($_POST['action']) || $_POST['action'] !== 'update') {
            return;
        }
        
        // Verify nonce
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'ac_immersive_map_settings-options')) {
            error_log('=== SETTINGS SAVE: Nonce verification failed ===');
            wp_die('Security check failed. Please try again.');
            return;
        }
        
        error_log('=== MANUAL SETTINGS SAVE HANDLER (admin_init) ===');
        error_log('POST data received for ac_immersive_map_settings');
        error_log('POST keys: ' . implode(', ', array_keys($_POST)));
        
        // Get all our registered settings and save them manually
        $settings_to_save = array(
            'ac_immersive_map_brand_color',
            'ac_immersive_map_accent_color',
            'ac_immersive_map_glass_color',
            'ac_immersive_map_border_color',
            'ac_immersive_map_text_color',
            'ac_immersive_map_bg_color',
            'ac_immersive_map_default_icon',
            'ac_immersive_map_welcome_text',
            'ac_immersive_map_show_weather',
                'ac_immersive_map_cta_text',
                'ac_immersive_map_cta_classes',
                'ac_immersive_map_driving_directions_text',
                'ac_immersive_map_center_preset',
            'ac_immersive_map_center_custom',
            'ac_immersive_map_zoom_level',
            'ac_immersive_map_card_border_radius',
            'ac_immersive_map_fontawesome_pro_kit',
            'ac_immersive_map_custom_css',
        );
        
        $saved_count = 0;
        foreach ($settings_to_save as $setting) {
            if (isset($_POST[$setting])) {
                $value = $_POST[$setting];
                error_log("Saving $setting: " . var_export($value, true));
                
                // Get sanitize callback if registered
                global $wp_registered_settings;
                $sanitized_value = $value;
                if (isset($wp_registered_settings[$setting]['sanitize_callback']) && 
                    is_callable($wp_registered_settings[$setting]['sanitize_callback'])) {
                    $sanitized_value = call_user_func($wp_registered_settings[$setting]['sanitize_callback'], $value);
                    error_log("Sanitized $setting: " . var_export($sanitized_value, true));
                }
                
                $result = update_option($setting, $sanitized_value);
                if ($result) {
                    error_log("✓ Saved $setting successfully");
                    $saved_count++;
                } else {
                    error_log("✗ Failed to save $setting (value may be unchanged)");
                }
            } else {
                error_log("Setting $setting not in POST");
            }
        }
        
        // Handle categories separately (it's an array)
        if (isset($_POST['ac_immersive_map_categories']) && is_array($_POST['ac_immersive_map_categories'])) {
            $categories = $this->sanitize_categories($_POST['ac_immersive_map_categories']);
            error_log("Saving categories: " . print_r($categories, true));
            update_option('ac_immersive_map_categories', $categories);
            $saved_count++;
        }
        
        error_log("=== Saved $saved_count settings ===");
        
        // Add admin notice
        if ($saved_count > 0) {
            add_action('admin_notices', function() use ($saved_count) {
                echo '<div class="notice notice-success is-dismissible"><p><strong>AC Immersive Map:</strong> Settings saved successfully! (' . $saved_count . ' settings updated)</p></div>';
            });
        } else {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error is-dismissible"><p><strong>AC Immersive Map:</strong> No settings were saved. Please check the debug log at the bottom of this page for details.</p></div>';
            });
        }
        
        // Store count in transient for display after redirect
        set_transient('ac_immersive_map_settings_saved_count', $saved_count, 30);
        
        // Let WordPress continue with its normal processing
        // Don't redirect here - let options.php handle it
    }
    
    /**
     * Ensure our settings group is in the allowed options list
     */
    public function add_to_allowed_options($allowed_options) {
        error_log('=== ALLOWED OPTIONS FILTER ===');
        error_log('Current allowed_options: ' . print_r($allowed_options, true));
        
        // Get all registered settings for our group
        global $wp_registered_settings;
        $our_settings = array();
        if (isset($wp_registered_settings)) {
            foreach ($wp_registered_settings as $setting_name => $setting_data) {
                if (isset($setting_data['group']) && $setting_data['group'] === 'ac_immersive_map_settings') {
                    $our_settings[] = $setting_name;
                    error_log("Found registered setting: $setting_name in group ac_immersive_map_settings");
                }
            }
        }
        
        // If no settings found via group, manually add all our settings
        if (empty($our_settings)) {
            error_log('No settings found via group, manually adding all settings');
            $our_settings = array(
                'ac_immersive_map_brand_color',
                'ac_immersive_map_accent_color',
                'ac_immersive_map_glass_color',
                'ac_immersive_map_border_color',
                'ac_immersive_map_text_color',
                'ac_immersive_map_bg_color',
                'ac_immersive_map_default_icon',
                'ac_immersive_map_welcome_text',
                'ac_immersive_map_show_weather',
                'ac_immersive_map_cta_text',
                'ac_immersive_map_cta_classes',
                'ac_immersive_map_driving_directions_text',
                'ac_immersive_map_center_preset',
                'ac_immersive_map_center_custom',
                'ac_immersive_map_zoom_level',
                'ac_immersive_map_card_border_radius',
                'ac_immersive_map_fontawesome_pro_kit',
                'ac_immersive_map_custom_css',
                'ac_immersive_map_categories',
            );
        }
        
        error_log('Our registered settings: ' . print_r($our_settings, true));
        $allowed_options['ac_immersive_map_settings'] = $our_settings;
        
        error_log('Updated allowed_options: ' . print_r($allowed_options, true));
        return $allowed_options;
    }
    
    /**
     * Log when an option is updated
     */
    public function log_option_update($option_name, $old_value, $value) {
        if (strpos($option_name, 'ac_immersive_map_') === 0) {
            error_log("=== OPTION UPDATED: $option_name ===");
            error_log("Old value: " . var_export($old_value, true));
            error_log("New value: " . var_export($value, true));
        }
    }
    
    /**
     * Log when an option is added
     */
    public function log_option_add($option_name, $value) {
        if (strpos($option_name, 'ac_immersive_map_') === 0) {
            error_log("=== OPTION ADDED: $option_name ===");
            error_log("Value: " . var_export($value, true));
        }
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        // Add top-level menu
        add_menu_page(
            'AC Immersive Map',
            'AC Immersive Map',
            'manage_options',
            'ac-immersive-map',
            array($this, 'admin_page'),
            'dashicons-location-alt',
            30
        );
        
        // Add settings submenu (this will be the first submenu, which WordPress uses for the main page)
        add_submenu_page(
            'ac-immersive-map',
            'Settings',
            'Settings',
            'manage_options',
            'ac-immersive-map',
            array($this, 'admin_page')
        );
        
        // Map Locations submenu will be automatically added by ACF options page
    }
    
    /**
     * Sanitize categories array
     */
    public function sanitize_categories($categories) {
        if (!is_array($categories)) {
            return array();
        }
        
        $sanitized = array();
        foreach ($categories as $category) {
            if (isset($category['name']) && !empty($category['name'])) {
                $sanitized[] = array(
                    'name' => sanitize_text_field($category['name']),
                    'icon' => sanitize_text_field(isset($category['icon']) ? $category['icon'] : '')
                );
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        // Debug logging
        error_log('=== AC IMMERSIVE MAP: register_settings() called ===');
        error_log('POST data present: ' . (isset($_POST) ? 'YES' : 'NO'));
        if (isset($_POST)) {
            error_log('POST keys: ' . implode(', ', array_keys($_POST)));
            error_log('POST option_page: ' . (isset($_POST['option_page']) ? $_POST['option_page'] : 'NOT SET'));
        }
        // Color settings with sanitize callbacks
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_brand_color', array(
            'sanitize_callback' => function($value) {
                error_log('=== SANITIZE: ac_immersive_map_brand_color ===');
                error_log('Raw value: ' . var_export($value, true));
                // Use WordPress sanitize_hex_color if available, otherwise validate manually
                if (function_exists('sanitize_hex_color')) {
                    $sanitized = sanitize_hex_color($value);
                    $result = $sanitized ? $sanitized : sanitize_text_field($value);
                    error_log('Sanitized (hex_color): ' . var_export($result, true));
                    return $result;
                }
                // Manual validation for hex color
                if (preg_match('/^#[a-fA-F0-9]{6}$/', $value)) {
                    $result = sanitize_text_field($value);
                    error_log('Sanitized (manual match): ' . var_export($result, true));
                    return $result;
                }
                $result = sanitize_text_field($value); // Still save even if format is slightly off
                error_log('Sanitized (fallback): ' . var_export($result, true));
                return $result;
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_accent_color', array(
            'sanitize_callback' => function($value) {
                if (function_exists('sanitize_hex_color')) {
                    $sanitized = sanitize_hex_color($value);
                    return $sanitized ? $sanitized : sanitize_text_field($value);
                }
                if (preg_match('/^#[a-fA-F0-9]{6}$/', $value)) {
                    return sanitize_text_field($value);
                }
                return sanitize_text_field($value);
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_glass_color', array(
            'sanitize_callback' => function($value) {
                // Allow rgba, rgb, hex colors
                return sanitize_text_field($value);
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_border_color', array(
            'sanitize_callback' => function($value) {
                // Allow rgba, rgb, hex colors
                return sanitize_text_field($value);
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_text_color', array(
            'sanitize_callback' => function($value) {
                if (function_exists('sanitize_hex_color')) {
                    $sanitized = sanitize_hex_color($value);
                    return $sanitized ? $sanitized : sanitize_text_field($value);
                }
                if (preg_match('/^#[a-fA-F0-9]{6}$/', $value)) {
                    return sanitize_text_field($value);
                }
                return sanitize_text_field($value);
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_bg_color', array(
            'sanitize_callback' => function($value) {
                if (function_exists('sanitize_hex_color')) {
                    $sanitized = sanitize_hex_color($value);
                    return $sanitized ? $sanitized : sanitize_text_field($value);
                }
                if (preg_match('/^#[a-fA-F0-9]{6}$/', $value)) {
                    return sanitize_text_field($value);
                }
                return sanitize_text_field($value);
            }
        ));
        
        // Icon settings
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_default_icon');
        
        // General settings
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_welcome_text', array(
            'sanitize_callback' => function($value) {
                // Allow safe HTML tags for formatting
                return wp_kses_post($value);
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_show_weather', array(
            'sanitize_callback' => function($value) {
                return $value === '1' ? '1' : '0';
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_cta_text');
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_cta_classes');
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_driving_directions_text');
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_center_preset', array(
            'sanitize_callback' => function($value) {
                $valid_presets = array('worldwide', 'north_america', 'europe', 'asia', 'south_america', 'africa', 'oceania', 'middle_east', 'united_states', 'custom');
                return in_array($value, $valid_presets) ? $value : 'worldwide';
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_center_custom', array(
            'sanitize_callback' => function($value) {
                // Validate format: "longitude, latitude"
                $coords = array_map('trim', explode(',', $value));
                if (count($coords) === 2) {
                    $lon = floatval($coords[0]);
                    $lat = floatval($coords[1]);
                    if (!is_nan($lon) && !is_nan($lat) && $lon >= -180 && $lon <= 180 && $lat >= -90 && $lat <= 90) {
                        return sanitize_text_field($value);
                    }
                }
                return '12.5, 42.5'; // Default fallback
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_zoom_level', array(
            'sanitize_callback' => function($value) {
                $zoom = floatval($value);
                if (is_nan($zoom) || $zoom < 0 || $zoom > 22) {
                    return '2.1';
                }
                return strval($zoom);
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_card_border_radius', array(
            'sanitize_callback' => function($value) {
                $radius = sanitize_text_field($value);
                // Validate it's a valid CSS value (number with optional unit like px, rem, em, etc.)
                if (preg_match('/^\d+(\.\d+)?(px|rem|em|%)?$/', $radius)) {
                    return $radius;
                }
                return '12px'; // Default fallback
            }
        ));
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_fontawesome_pro_kit', array(
            'sanitize_callback' => function($value) {
                // Sanitize FontAwesome Pro kit ID (alphanumeric and hyphens)
                $kit = sanitize_text_field($value);
                if (preg_match('/^[a-zA-Z0-9-]+$/', $kit)) {
                    return $kit;
                }
                return ''; // Empty if invalid
            }
        ));
        
        // Category settings
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_categories', array(
            'sanitize_callback' => array($this, 'sanitize_categories')
        ));
        
        // Custom CSS setting
        register_setting('ac_immersive_map_settings', 'ac_immersive_map_custom_css', array(
            'sanitize_callback' => function($value) {
                // Allow CSS but strip out potentially dangerous content
                // Remove script tags and other potentially harmful content
                $value = preg_replace('/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/gi', '', $value);
                // Remove HTML tags but keep CSS content
                $value = strip_tags($value);
                // Remove any remaining potentially dangerous patterns
                $value = preg_replace('/javascript:/i', '', $value);
                $value = preg_replace('/on\w+\s*=/i', '', $value);
                // Return sanitized CSS
                return $value;
            }
        ));
        
        // Log when settings are being saved - check both option_page and action
        $is_settings_form = (isset($_POST['option_page']) && $_POST['option_page'] === 'ac_immersive_map_settings') ||
                          (isset($_POST['action']) && $_POST['action'] === 'update');
        
        if ($is_settings_form || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit']))) {
            error_log('=== AC IMMERSIVE MAP: Settings form submitted ===');
            error_log('REQUEST_METHOD: ' . $_SERVER['REQUEST_METHOD']);
            error_log('POST data (full): ' . print_r($_POST, true));
            error_log('GET data: ' . print_r($_GET, true));
            error_log('option_page in POST: ' . (isset($_POST['option_page']) ? $_POST['option_page'] : 'NOT SET'));
            error_log('action in POST: ' . (isset($_POST['action']) ? $_POST['action'] : 'NOT SET'));
            error_log('submit in POST: ' . (isset($_POST['submit']) ? $_POST['submit'] : 'NOT SET'));
            error_log('Nonce check: ' . (isset($_POST['_wpnonce']) ? 'Present' : 'Missing'));
            if (isset($_POST['_wpnonce'])) {
                $nonce_valid = wp_verify_nonce($_POST['_wpnonce'], 'ac_immersive_map_settings-options');
                error_log('Nonce verify: ' . ($nonce_valid ? 'VALID' : 'INVALID'));
                error_log('Nonce value: ' . substr($_POST['_wpnonce'], 0, 20) . '...');
            }
            
            // Log each setting value
            $settings_to_check = array(
                'ac_immersive_map_brand_color',
                'ac_immersive_map_accent_color',
                'ac_immersive_map_glass_color',
                'ac_immersive_map_border_color',
                'ac_immersive_map_text_color',
                'ac_immersive_map_bg_color',
                'ac_immersive_map_welcome_text',
                'ac_immersive_map_show_weather',
                'ac_immersive_map_center_preset',
                'ac_immersive_map_center_custom',
                'ac_immersive_map_zoom_level',
                'ac_immersive_map_card_border_radius',
                'ac_immersive_map_fontawesome_pro_kit',
                'ac_immersive_map_default_icon',
                'ac_immersive_map_cta_text',
                'ac_immersive_map_cta_classes',
            );
            
            foreach ($settings_to_check as $setting) {
                if (isset($_POST[$setting])) {
                    error_log("✓ Setting '$setting' in POST: " . var_export($_POST[$setting], true));
                } else {
                    error_log("✗ Setting '$setting' NOT in POST");
                }
            }
            
            // Check what WordPress will process
            error_log('Registered settings for group: ' . print_r(get_registered_settings(), true));
        }
    }
    
    /**
     * Save locations data
     * Returns array with success status and message
     */
    private function save_locations_data() {
        $locations = array();
        $errors = array();
        
        if (isset($_POST['locations']) && is_array($_POST['locations'])) {
            foreach ($_POST['locations'] as $index => $location_data) {
                // Skip empty rows
                if (empty($location_data['title']) && empty($location_data['address'])) {
                    continue;
                }
                
                // Validate coordinates format (should be "lat, lon")
                $coords = sanitize_text_field($location_data['coordinates'] ?? '');
                if (!empty($coords)) {
                    $coords_parts = array_map('trim', explode(',', $coords));
                    if (count($coords_parts) === 2) {
                        $lat = floatval($coords_parts[0]);
                        $lon = floatval($coords_parts[1]);
                        // Validate lat/lon ranges
                        if ($lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180) {
                            // Format coordinates consistently
                            $coords = number_format($lat, 6, '.', '') . ', ' . number_format($lon, 6, '.', '');
                        } else {
                            // Invalid coordinates - set to empty so location is skipped
                            $coords = '';
                        }
                    } else {
                        // Invalid format - set to empty
                        $coords = '';
                    }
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
                
                $location = array(
                    'title' => sanitize_text_field($location_data['title'] ?? ''),
                    'title_override' => sanitize_text_field($location_data['title_override'] ?? ''),
                    'address' => sanitize_textarea_field($location_data['address'] ?? ''),
                    'coordinates' => $coords,
                    'category' => sanitize_text_field($location_data['category'] ?? ''),
                    'business_unit' => sanitize_text_field($location_data['business_unit'] ?? ''),
                    'business_unit_hq' => sanitize_text_field($location_data['business_unit_hq'] ?? ''),
                    'phone' => sanitize_text_field($location_data['phone'] ?? ''),
                    'video' => $normalize_url($location_data['video'] ?? ''),
                    'logo' => $normalize_url($location_data['logo'] ?? ''),
                    'links_header' => sanitize_text_field($location_data['links_header'] ?? ''),
                    'links' => array(),
                );
                
                // Process links
                if (isset($location_data['links']) && is_array($location_data['links'])) {
                    foreach ($location_data['links'] as $link) {
                        if (!empty($link['label']) && !empty($link['url'])) {
                            $location['links'][] = array(
                                'label' => sanitize_text_field($link['label']),
                                'url' => $normalize_url($link['url']),
                            );
                        }
                    }
                }
                
                $locations[] = $location;
            }
        }
        
        // Save to ACF if available, otherwise save to WordPress options
        $saved = false;
        if (function_exists('update_field')) {
            $saved = update_field('ac_immersive_map_locations', $locations, 'option');
        } else {
            $saved = update_option('ac_immersive_map_locations', $locations);
        }
        
        if ($saved) {
            $count = count($locations);
            error_log("=== Successfully saved $count locations ===");
            return array(
                'success' => true,
                'message' => "Locations saved successfully! ($count " . ($count === 1 ? 'location' : 'locations') . " saved)",
                'locations_count' => $count
            );
        } else {
            error_log("=== Failed to save locations ===");
            return array(
                'success' => false,
                'message' => 'Failed to save locations. Please check the debug log.',
                'errors' => $errors
            );
        }
    }
    
    /**
     * AJAX handler for saving locations
     */
    public function ajax_save_locations() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'save_locations')) {
            error_log('=== LOCATIONS SAVE: Nonce verification failed ===');
            wp_send_json_error(array(
                'message' => 'Security check failed. Please refresh and try again.'
            ));
            return;
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array(
                'message' => 'You do not have permission to save locations.'
            ));
            return;
        }
        
        error_log('=== AC IMMERSIVE MAP: AJAX Save Locations ===');
        
        // Save locations data
        $result = $this->save_locations_data();
        
        if ($result['success']) {
            wp_send_json_success(array(
                'message' => $result['message'],
                'locations_count' => $result['locations_count']
            ));
        } else {
            wp_send_json_error(array(
                'message' => $result['message'],
                'errors' => isset($result['errors']) ? $result['errors'] : array()
            ));
        }
    }
    
    /**
     * Handle sales managers form submission (fallback when ACF not available)
     */
    public function handle_sales_managers_save() {
        if (!isset($_POST['save_sales_managers']) || !isset($_POST['ac_sales_managers_nonce'])) {
            return;
        }
        
        if (!wp_verify_nonce($_POST['ac_sales_managers_nonce'], 'save_sales_managers')) {
            wp_die('Security check failed');
        }
        
        if (!current_user_can('manage_options')) {
            wp_die('You do not have permission to save settings');
        }
        
        $payload = isset($_POST['sales_managers_payload']) ? wp_unslash($_POST['sales_managers_payload']) : '';
        $decoded = json_decode($payload, true);
        if (!is_array($decoded)) {
            $decoded = array();
        }
        
        $states_lookup = $this->get_us_states();
        $state_codes = array_keys($states_lookup);
        $state_flip = array_fill_keys($state_codes, true);
        
        $sanitized = array();
        
        foreach ($decoded as $manager_data) {
            $name = sanitize_text_field($manager_data['name'] ?? '');
            $email = sanitize_email($manager_data['email'] ?? '');
            
            if (empty($name) || empty($email)) {
                continue;
            }
            
            $states = array();
            if (!empty($manager_data['states']) && is_array($manager_data['states'])) {
                foreach ($manager_data['states'] as $state_code) {
                    $state_code = strtoupper(sanitize_text_field($state_code));
                    if (isset($state_flip[$state_code])) {
                        $states[] = $state_code;
                    }
                }
                $states = array_values(array_unique($states));
            }
            
            $countries = array();
            if (!empty($manager_data['countries']) && is_array($manager_data['countries'])) {
                foreach ($manager_data['countries'] as $country_name) {
                    $country = $this->normalize_country_name($country_name);
                    if (!empty($country)) {
                        $countries[] = $country;
                    }
                }
                $countries = array_values(array_unique($countries));
            }
            
            if (empty($states) && empty($countries)) {
                continue;
            }
            
            $sanitized[] = array(
                'name' => $name,
                'title' => sanitize_text_field($manager_data['title'] ?? ''),
                'email' => $email,
                'phone' => sanitize_text_field($manager_data['phone'] ?? ''),
                'photo' => esc_url_raw($manager_data['photo'] ?? ''),
                'states' => $states,
                'countries' => $countries,
            );
        }
        
        update_option('ac_immersive_map_sales_managers', $sanitized);
        
        wp_redirect(add_query_arg(array(
            'page' => 'ac-immersive-map',
            'tab' => 'sales-managers',
            'settings-updated' => 'true',
            'message' => 'sales_managers_saved'
        ), admin_url('admin.php')));
        exit;
    }
    
    /**
     * Get US states list
     */
    private function get_us_states() {
        return array(
            'AL' => 'Alabama',
            'AK' => 'Alaska',
            'AZ' => 'Arizona',
            'AR' => 'Arkansas',
            'CA' => 'California',
            'CO' => 'Colorado',
            'CT' => 'Connecticut',
            'DE' => 'Delaware',
            'DC' => 'District of Columbia',
            'FL' => 'Florida',
            'GA' => 'Georgia',
            'HI' => 'Hawaii',
            'ID' => 'Idaho',
            'IL' => 'Illinois',
            'IN' => 'Indiana',
            'IA' => 'Iowa',
            'KS' => 'Kansas',
            'KY' => 'Kentucky',
            'LA' => 'Louisiana',
            'ME' => 'Maine',
            'MD' => 'Maryland',
            'MA' => 'Massachusetts',
            'MI' => 'Michigan',
            'MN' => 'Minnesota',
            'MS' => 'Mississippi',
            'MO' => 'Missouri',
            'MT' => 'Montana',
            'NE' => 'Nebraska',
            'NV' => 'Nevada',
            'NH' => 'New Hampshire',
            'NJ' => 'New Jersey',
            'NM' => 'New Mexico',
            'NY' => 'New York',
            'NC' => 'North Carolina',
            'ND' => 'North Dakota',
            'OH' => 'Ohio',
            'OK' => 'Oklahoma',
            'OR' => 'Oregon',
            'PA' => 'Pennsylvania',
            'RI' => 'Rhode Island',
            'SC' => 'South Carolina',
            'SD' => 'South Dakota',
            'TN' => 'Tennessee',
            'TX' => 'Texas',
            'UT' => 'Utah',
            'VT' => 'Vermont',
            'VA' => 'Virginia',
            'WA' => 'Washington',
            'WV' => 'West Virginia',
            'WI' => 'Wisconsin',
            'WY' => 'Wyoming',
        );
    }
    
    /**
     * Get default country options
     */
    private function get_country_options() {
        return array(
            'United States',
            'Canada',
            'Mexico',
            'Brazil',
            'Argentina',
            'Chile',
            'Colombia',
            'Peru',
            'United Kingdom',
            'Ireland',
            'France',
            'Germany',
            'Italy',
            'Spain',
            'Portugal',
            'Netherlands',
            'Belgium',
            'Switzerland',
            'Sweden',
            'Norway',
            'Finland',
            'Denmark',
            'Poland',
            'Czech Republic',
            'Austria',
            'Hungary',
            'Australia',
            'New Zealand',
            'China',
            'Japan',
            'South Korea',
            'India',
            'Singapore',
            'Malaysia',
            'Thailand',
            'Vietnam',
            'Philippines',
            'Indonesia',
            'United Arab Emirates',
            'Saudi Arabia',
            'Qatar',
            'Kuwait',
            'South Africa',
            'Egypt',
            'Nigeria',
            'Kenya'
        );
    }
    
    /**
     * Normalize country labels
     */
    private function normalize_country_name($country) {
        if (empty($country)) {
            return '';
        }
        $country = trim(wp_strip_all_tags($country));
        if ($country === '') {
            return '';
        }
        $country = preg_replace('/\s+/', ' ', $country);
        if (function_exists('mb_convert_case')) {
            return mb_convert_case($country, MB_CASE_TITLE, 'UTF-8');
        }
        return ucwords(strtolower($country));
    }
    
    /**
     * Admin page
     */
    public function admin_page() {
        // Debug logging for admin page load
        error_log('=== AC IMMERSIVE MAP: admin_page() called ===');
        error_log('Current page: ' . (isset($_GET['page']) ? $_GET['page'] : 'NOT SET'));
        error_log('POST method: ' . ($_SERVER['REQUEST_METHOD'] ?? 'NOT SET'));
        error_log('Settings updated: ' . (isset($_GET['settings-updated']) ? $_GET['settings-updated'] : 'NOT SET'));
        
        // Log current option values
        error_log('Current brand_color: ' . get_option('ac_immersive_map_brand_color', 'NOT SET'));
        error_log('Current accent_color: ' . get_option('ac_immersive_map_accent_color', 'NOT SET'));
        
        // Check if form was just submitted
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            error_log('=== FORM WAS SUBMITTED ===');
            error_log('POST data keys: ' . implode(', ', array_keys($_POST)));
            error_log('option_page in POST: ' . (isset($_POST['option_page']) ? $_POST['option_page'] : 'NOT SET'));
            error_log('action in POST: ' . (isset($_POST['action']) ? $_POST['action'] : 'NOT SET'));
        }
        
        ?>
        <div class="wrap">
            <h1>AC Immersive Map Settingss</h1>
            
            <?php
            // Show success message if settings were updated
            if (isset($_GET['settings-updated'])) {
                $saved_count = get_transient('ac_immersive_map_settings_saved_count');
                if ($saved_count !== false) {
                    echo '<div class="notice notice-success is-dismissible"><p><strong>AC Immersive Map:</strong> Settings saved successfully! (' . intval($saved_count) . ' settings updated)</p></div>';
                    delete_transient('ac_immersive_map_settings_saved_count');
                } else {
                    echo '<div class="notice notice-success is-dismissible"><p><strong>AC Immersive Map:</strong> Settings saved successfully!</p></div>';
                }
                error_log('=== Settings updated flag detected ===');
            }
            
            // Show error if no settings were saved
            $saved_count = get_transient('ac_immersive_map_settings_saved_count');
            if ($saved_count === 0) {
                echo '<div class="notice notice-error is-dismissible"><p><strong>AC Immersive Map:</strong> No settings were saved. Please check the debug log below for details.</p></div>';
                delete_transient('ac_immersive_map_settings_saved_count');
            }
            ?>
            
            <div class="notice notice-info">
                <p><strong>ℹ️ FontAwesome:</strong> The plugin will automatically load FontAwesome free CDN if it's not already enqueued on your site. If you prefer to use your own FontAwesome setup, the plugin will detect and use it instead.</p>
            </div>
            
            <div class="notice notice-info">
                <p><strong>💾 Save Method:</strong> Settings are now saved via AJAX for better reliability and user feedback.</p>
            </div>
            
            <form id="ac-immersive-map-settings-form" method="post">
                <?php
                // AJAX nonce for settings save
                wp_nonce_field('ac_immersive_map_save_settings', 'ac_immersive_map_settings_nonce');
                ?>
                
                <h2 class="nav-tab-wrapper">
                    <a href="#general" class="nav-tab nav-tab-active">General</a>
                    <a href="#colors" class="nav-tab">Colors</a>
                    <a href="#icons" class="nav-tab">Icons</a>
                    <a href="#categories" class="nav-tab">Business Units</a>
                    <a href="#locations" class="nav-tab">Locations</a>
                    <a href="#sales-managers" class="nav-tab">Sales Managers</a>
                    <a href="#custom-css" class="nav-tab">Custom CSS</a>
                    <a href="#documentation" class="nav-tab">How to Use This</a>
                </h2>
                
                <div id="general" class="tab-content">
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_welcome_text">Welcome Text</label>
                            </th>
                            <td>
                                <textarea 
                                    id="ac_immersive_map_welcome_text" 
                                    name="ac_immersive_map_welcome_text" 
                                    rows="3" 
                                    class="large-text"><?php echo esc_textarea(get_option('ac_immersive_map_welcome_text', 'Locations')); ?></textarea>
                                <p class="description">Customize the welcome text displayed in the sidebar header. Use HTML for formatting. Default: "Locations"</p>
                                <p class="description"><strong>Note:</strong> Use <code>&lt;br&gt;</code> for line breaks. The text after the break will be styled with the accent color.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_show_weather">Show Weather & Time</label>
                            </th>
                            <td>
                                <label>
                                    <input 
                                        type="checkbox" 
                                        id="ac_immersive_map_show_weather" 
                                        name="ac_immersive_map_show_weather" 
                                        value="1" 
                                        <?php checked(get_option('ac_immersive_map_show_weather', '1'), '1'); ?> />
                                    Enable weather and local time display for locations
                                </label>
                                <p class="description">When enabled, the map will display current weather conditions and local time for each location in popups and the sidebar list.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_cta_text">Preview CTA Text</label>
                            </th>
                            <td>
                                <input 
                                    type="text" 
                                    id="ac_immersive_map_cta_text" 
                                    name="ac_immersive_map_cta_text" 
                                    value="<?php echo esc_attr(get_option('ac_immersive_map_cta_text', 'Click for more')); ?>" 
                                    class="regular-text" />
                                <p class="description">Text displayed on the "Click for more" button in location preview popups</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_cta_classes">Preview CTA Classes</label>
                            </th>
                            <td>
                                <input 
                                    type="text" 
                                    id="ac_immersive_map_cta_classes" 
                                    name="ac_immersive_map_cta_classes" 
                                    value="<?php echo esc_attr(get_option('ac_immersive_map_cta_classes', 'map-cta-btn')); ?>" 
                                    class="regular-text" />
                                <p class="description">CSS classes to add to the preview CTA button (space-separated). Default: "map-cta-btn"</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_driving_directions_text">Driving Directions Button Text</label>
                            </th>
                            <td>
                                <input 
                                    type="text" 
                                    id="ac_immersive_map_driving_directions_text" 
                                    name="ac_immersive_map_driving_directions_text" 
                                    value="<?php echo esc_attr(get_option('ac_immersive_map_driving_directions_text', 'Driving directions')); ?>" 
                                    class="regular-text" />
                                <p class="description">Text displayed on the "Driving directions" button in location popups. Default: "Driving directions"</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_center_preset">Map Center Location</label>
                            </th>
                            <td>
                                <select 
                                    id="ac_immersive_map_center_preset" 
                                    name="ac_immersive_map_center_preset" 
                                    class="regular-text">
                                    <option value="worldwide" <?php selected(get_option('ac_immersive_map_center_preset', 'worldwide'), 'worldwide'); ?>>Worldwide (Global View)</option>
                                    <option value="north_america" <?php selected(get_option('ac_immersive_map_center_preset', 'worldwide'), 'north_america'); ?>>North America</option>
                                    <option value="europe" <?php selected(get_option('ac_immersive_map_center_preset', 'worldwide'), 'europe'); ?>>Europe</option>
                                    <option value="asia" <?php selected(get_option('ac_immersive_map_center_preset', 'worldwide'), 'asia'); ?>>Asia</option>
                                    <option value="south_america" <?php selected(get_option('ac_immersive_map_center_preset', 'worldwide'), 'south_america'); ?>>South America</option>
                                    <option value="africa" <?php selected(get_option('ac_immersive_map_center_preset', 'worldwide'), 'africa'); ?>>Africa</option>
                                    <option value="oceania" <?php selected(get_option('ac_immersive_map_center_preset', 'worldwide'), 'oceania'); ?>>Oceania / Australia</option>
                                    <option value="middle_east" <?php selected(get_option('ac_immersive_map_center_preset', 'worldwide'), 'middle_east'); ?>>Middle East</option>
                                    <option value="united_states" <?php selected(get_option('ac_immersive_map_center_preset', 'worldwide'), 'united_states'); ?>>United States</option>
                                    <option value="custom" <?php selected(get_option('ac_immersive_map_center_preset', 'worldwide'), 'custom'); ?>>Custom Coordinates</option>
                                </select>
                                <p class="description">Select a preset location to center the map, or choose "Custom Coordinates" to set your own.</p>
                            </td>
                        </tr>
                        <tr id="custom-coords-row" style="<?php echo get_option('ac_immersive_map_center_preset', 'worldwide') === 'custom' ? '' : 'display:none;'; ?>">
                            <th scope="row">
                                <label for="ac_immersive_map_center_custom">Custom Map Center</label>
                            </th>
                            <td>
                                <input 
                                    type="text" 
                                    id="ac_immersive_map_center_custom" 
                                    name="ac_immersive_map_center_custom" 
                                    value="<?php echo esc_attr(get_option('ac_immersive_map_center_custom', '12.5, 42.5')); ?>" 
                                    class="regular-text" />
                                <p class="description">Enter custom coordinates as "longitude, latitude" (e.g., -95.7129, 37.0902 for USA center). Longitude comes first in Mapbox format.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_zoom_level">Initial Zoom Level</label>
                            </th>
                            <td>
                                <input 
                                    type="number" 
                                    id="ac_immersive_map_zoom_level" 
                                    name="ac_immersive_map_zoom_level" 
                                    value="<?php echo esc_attr(get_option('ac_immersive_map_zoom_level', '2.1')); ?>" 
                                    class="small-text" 
                                    min="0" 
                                    max="22" 
                                    step="0.1" />
                                <p class="description">Initial zoom level when the map loads (0 = world view, 22 = street level). Default: 2.1</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_card_border_radius">Card Border Radius</label>
                            </th>
                            <td>
                                <input 
                                    type="text" 
                                    id="ac_immersive_map_card_border_radius" 
                                    name="ac_immersive_map_card_border_radius" 
                                    value="<?php echo esc_attr(get_option('ac_immersive_map_card_border_radius', '12px')); ?>" 
                                    class="regular-text" />
                                <p class="description">Border radius for map popup cards (e.g., "12px", "1rem", "0" for square corners). Default: 12px</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_fontawesome_pro_kit">FontAwesome Pro Kit ID</label>
                            </th>
                            <td>
                                <input 
                                    type="text" 
                                    id="ac_immersive_map_fontawesome_pro_kit" 
                                    name="ac_immersive_map_fontawesome_pro_kit" 
                                    value="<?php echo esc_attr(get_option('ac_immersive_map_fontawesome_pro_kit', '')); ?>" 
                                    class="regular-text" />
                                <p class="description">Enter your FontAwesome Pro Kit ID to enable Pro icons. Leave empty to use the free version. You can find your Kit ID in your FontAwesome account dashboard.</p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <div id="colors" class="tab-content" style="display:none;">
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_brand_color">Brand Color</label>
                            </th>
                            <td>
                                <input type="color" 
                                       id="ac_immersive_map_brand_color" 
                                       name="ac_immersive_map_brand_color" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_brand_color', '#0066ff')); ?>" />
                                <input type="text" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_brand_color', '#0066ff')); ?>" 
                                       class="regular-text color-text" 
                                       data-color-input="ac_immersive_map_brand_color" />
                                <p class="description">Primary brand color used for buttons and accents</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_accent_color">Accent Color</label>
                            </th>
                            <td>
                                <input type="color" 
                                       id="ac_immersive_map_accent_color" 
                                       name="ac_immersive_map_accent_color" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_accent_color', '#ff0000')); ?>" />
                                <input type="text" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_accent_color', '#ff0000')); ?>" 
                                       class="regular-text color-text" 
                                       data-color-input="ac_immersive_map_accent_color" />
                                <p class="description">Secondary accent color for highlights and badges</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_glass_color">Glass Overlay Color</label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="ac_immersive_map_glass_color" 
                                       name="ac_immersive_map_glass_color" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_glass_color', 'rgba(0,0,0,.55)')); ?>" 
                                       class="regular-text" />
                                <p class="description">RGBA color for glass morphism effects (e.g., rgba(0,0,0,.55))</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_border_color">Border Color</label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="ac_immersive_map_border_color" 
                                       name="ac_immersive_map_border_color" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_border_color', 'rgba(255,255,255,.12)')); ?>" 
                                       class="regular-text" />
                                <p class="description">RGBA color for borders (e.g., rgba(255,255,255,.12))</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_text_color">Text Color</label>
                            </th>
                            <td>
                                <input type="color" 
                                       id="ac_immersive_map_text_color" 
                                       name="ac_immersive_map_text_color" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_text_color', '#f5f5f7')); ?>" />
                                <input type="text" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_text_color', '#f5f5f7')); ?>" 
                                       class="regular-text color-text" 
                                       data-color-input="ac_immersive_map_text_color" />
                                <p class="description">Primary text color</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_bg_color">Background Color</label>
                            </th>
                            <td>
                                <input type="color" 
                                       id="ac_immersive_map_bg_color" 
                                       name="ac_immersive_map_bg_color" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_bg_color', '#0b0c0f')); ?>" />
                                <input type="text" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_bg_color', '#0b0c0f')); ?>" 
                                       class="regular-text color-text" 
                                       data-color-input="ac_immersive_map_bg_color" />
                                <p class="description">Background color for popups and overlays</p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <div id="icons" class="tab-content" style="display:none;">
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_default_icon">Default Icon</label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="ac_immersive_map_default_icon" 
                                       name="ac_immersive_map_default_icon" 
                                       value="<?php echo esc_attr(get_option('ac_immersive_map_default_icon', '')); ?>" 
                                       class="regular-text" />
                                <p class="description">FontAwesome icon class for default locations (without the "fa-" or "fa-solid" prefix, e.g., "map-marker-alt")</p>
                                <p class="description"><strong>Available Icon Types:</strong> fa-solid, fa-regular, fa-brands</p>
                                <p class="description"><strong>Note:</strong> Category-specific icons are managed in the Categories tab.</p>
                            </td>
                        </tr>
                    </table>
                    
                    <div class="card">
                        <h3>FontAwesome Icon Reference</h3>
                        <p>Browse available icons at: <a href="https://fontawesome.com/icons" target="_blank">https://fontawesome.com/icons</a></p>
                        <p><strong>Note:</strong> Enter only the icon name without prefixes. The plugin will automatically add the appropriate prefix.</p>
                        <p><strong>Category Icons:</strong> Each category can have its own icon configured in the Categories tab.</p>
                    </div>
                </div>
                
                <div id="categories" class="tab-content" style="display:none;">
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label>Business Unit Categories</label>
                            </th>
                            <td>
                                <p class="description">Manage categories for your map locations. Each category can have a name and an associated FontAwesome icon.</p>
                                
                                <div id="categories-list">
                                    <?php
                                    $categories = get_option('ac_immersive_map_categories', array());
                                    
                                    foreach ($categories as $index => $category) {
                                        $category_name = isset($category['name']) ? $category['name'] : '';
                                        $category_icon = isset($category['icon']) ? $category['icon'] : '';
                                        ?>
                                        <div class="category-item" style="margin-bottom: 15px; padding: 15px; border: 1px solid #ddd; background: #f9f9f9;">
                                            <div style="display: flex; gap: 10px; align-items: center;">
                                                <input type="text" 
                                                       name="ac_immersive_map_categories[<?php echo esc_attr($index); ?>][name]" 
                                                       value="<?php echo esc_attr($category_name); ?>" 
                                                       class="regular-text category-name" 
                                                       style="flex: 1;" 
                                                       required />
                                                <input type="text" 
                                                       name="ac_immersive_map_categories[<?php echo esc_attr($index); ?>][icon]" 
                                                       value="<?php echo esc_attr($category_icon); ?>" 
                                                       class="regular-text category-icon" 
                                                       style="width: 200px;" 
                                                       required />
                                                <button type="button" class="button remove-category" style="background: #dc3232; color: white; border-color: #dc3232;">Remove</button>
                                            </div>
                                        </div>
                                        <?php
                                    }
                                    ?>
                                </div>
                                
                                <button type="button" id="add-category" class="button button-secondary" style="margin-top: 10px;">Add Category</button>
                                
                                <p class="description" style="margin-top: 15px;">
                                    <strong>Note:</strong> Category names should be unique. The icon field should be a FontAwesome icon name (e.g., "fa-car-side", "fa-plane", "fa-handshake") without the "fa-solid" prefix.
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <div id="locations" class="tab-content" style="display:none;">
                    <?php
                    // Get locations data
                    $locations = array();
                    if (function_exists('get_field')) {
                        $locations = get_field('ac_immersive_map_locations', 'option');
                    }
                    if (empty($locations)) {
                        $locations = get_option('ac_immersive_map_locations', array());
                    }
                    if (!is_array($locations)) {
                        $locations = array();
                    }
                    
                    // Get categories for dropdown
                    $categories = get_option('ac_immersive_map_categories', array());
                    ?>
                    <!-- Close settings form before locations form to prevent nesting -->
                    </form>
                    <form method="post" action="" id="locations-form">
                        <?php wp_nonce_field('save_locations', 'ac_locations_nonce'); ?>
                        
                        <div class="card" style="margin-bottom: 20px; padding: 15px;">
                            <h3>Import Locations from JSON</h3>
                            <p class="description">Paste JSON data in the format below to automatically create location rows. The JSON should be an array of objects with fields: Name, Lat, Long, Address, URL, Phone, Email, Country.</p>
                            <textarea id="json-import" rows="10" class="large-text code" style="font-family: monospace; font-size: 12px;"></textarea>
                            <p>
                                <button type="button" id="import-json" class="button button-primary">Import JSON and Add Locations</button>
                                <span id="import-status" style="margin-left: 10px;"></span>
                            </p>
                        </div>
                        
                        <div class="card" style="margin-bottom: 20px; padding: 15px;">
                            <h3>Bulk Geocoding</h3>
                            <p class="description">Find coordinates for all locations that don't have coordinates yet. This will use the address field to automatically geocode each location.</p>
                            <p>
                                <button type="button" id="find-all-coords" class="button button-secondary">Find All Coordinates</button>
                                <span id="find-all-status" style="margin-left: 10px;"></span>
                            </p>
                            <div id="find-all-progress" style="margin-top: 15px; display: none;">
                                <div style="background: #f0f0f0; border-radius: 4px; padding: 10px; margin-bottom: 10px;">
                                    <div id="find-all-progress-bar" style="background: #2271b1; height: 20px; border-radius: 4px; width: 0%; transition: width 0.3s;"></div>
                                </div>
                                <p id="find-all-progress-text" style="margin: 0; font-size: 12px; color: #666;"></p>
                            </div>
                        </div>
                        
                        <div id="locations-repeater">
                            <?php foreach ($locations as $index => $location): ?>
                                <div class="location-item" style="margin-bottom: 30px; padding: 20px; border: 1px solid #ddd; background: #f9f9f9; border-radius: 4px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                                        <h3 style="margin: 0;">Location <?php echo $index + 1; ?></h3>
                                        <button type="button" class="button remove-location" style="background: #dc3232; color: white; border-color: #dc3232;">Remove Location</button>
                                    </div>
                                    
                                    <table class="form-table">
                                        <tr>
                                            <th scope="row"><label>Title *</label></th>
                                            <td>
                                                <input type="text" name="locations[<?php echo $index; ?>][title]" value="<?php echo esc_attr($location['title'] ?? ''); ?>" class="regular-text" required />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>Title Override</label></th>
                                            <td>
                                                <input type="text" name="locations[<?php echo $index; ?>][title_override]" value="<?php echo esc_attr($location['title_override'] ?? ''); ?>" class="regular-text" />
                                                <p class="description">Override the display title (defaults to title above if empty)</p>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>Address *</label></th>
                                            <td>
                                                <textarea name="locations[<?php echo $index; ?>][address]" rows="3" class="large-text" required><?php echo esc_textarea($location['address'] ?? ''); ?></textarea>
                                                <button type="button" class="button button-secondary find-coords" style="margin-top: 5px;">Find Coordinates from Address</button>
                                                <div class="coords-result" style="margin-top: 10px; padding: 10px; background: #f0f0f0; display: none;"></div>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>Coordinates *</label></th>
                                            <td>
                                                <input type="text" name="locations[<?php echo $index; ?>][coordinates]" value="<?php echo esc_attr($location['coordinates'] ?? ''); ?>" class="regular-text" required />
                                                <p class="description">Enter coordinates as "latitude, longitude"</p>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>Category</label></th>
                                            <td>
                                                <select name="locations[<?php echo $index; ?>][category]" class="regular-text">
                                                    <option value="">-- Select Category --</option>
                                                    <?php foreach ($categories as $cat): 
                                                        $cat_name = isset($cat['name']) ? $cat['name'] : '';
                                                        if (!empty($cat_name)) {
                                                            $selected = selected($location['category'] ?? '', $cat_name, false);
                                                            echo '<option value="' . esc_attr($cat_name) . '"' . $selected . '>' . esc_html($cat_name) . '</option>';
                                                        }
                                                    endforeach; ?>
                                                </select>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>Business Unit</label></th>
                                            <td>
                                                <input type="text" name="locations[<?php echo $index; ?>][business_unit]" value="<?php echo esc_attr($location['business_unit'] ?? ''); ?>" class="regular-text" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>Business Unit HQ</label></th>
                                            <td>
                                                <input type="text" name="locations[<?php echo $index; ?>][business_unit_hq]" value="<?php echo esc_attr($location['business_unit_hq'] ?? ''); ?>" class="regular-text" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>Phone Number</label></th>
                                            <td>
                                                <input type="text" name="locations[<?php echo $index; ?>][phone]" value="<?php echo esc_attr($location['phone'] ?? ''); ?>" class="regular-text" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>Featured Video URL</label></th>
                                            <td>
                                                <input type="text" name="locations[<?php echo $index; ?>][video]" value="<?php echo esc_attr($location['video'] ?? ''); ?>" class="large-text" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>Logo URL</label></th>
                                            <td>
                                                <input type="text" name="locations[<?php echo $index; ?>][logo]" value="<?php echo esc_attr($location['logo'] ?? ''); ?>" class="large-text" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>"What We Do Here" Header</label></th>
                                            <td>
                                                <input type="text" name="locations[<?php echo $index; ?>][links_header]" value="<?php echo esc_attr($location['links_header'] ?? ''); ?>" class="large-text" />
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><label>What We Do Here Links</label></th>
                                            <td>
                                                <div class="links-container">
                                                    <?php 
                                                    $links = isset($location['links']) && is_array($location['links']) ? $location['links'] : array();
                                                    foreach ($links as $link_index => $link): ?>
                                                    <div class="link-item" style="margin-bottom: 10px; padding: 10px; border: 1px solid #ccc; background: white;">
                                                        <div style="display: flex; gap: 10px; align-items: center;">
                                                            <input type="text" name="locations[<?php echo $index; ?>][links][<?php echo $link_index; ?>][label]" value="<?php echo esc_attr($link['label'] ?? ''); ?>" class="regular-text" style="flex: 1;" required />
                                                            <input type="text" name="locations[<?php echo $index; ?>][links][<?php echo $link_index; ?>][url]" value="<?php echo esc_attr($link['url'] ?? ''); ?>" class="regular-text" style="flex: 1;" required />
                                                            <button type="button" class="button remove-link" style="background: #dc3232; color: white; border-color: #dc3232;">Remove</button>
                                                        </div>
                                                    </div>
                                                    <?php endforeach; ?>
                                                </div>
                                                <button type="button" class="button button-secondary add-link">Add Link</button>
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <p>
                            <button type="button" id="add-location" class="button button-primary">Add Location</button>
                            <button type="submit" name="save_locations" class="button button-primary" style="margin-left: 10px;">Save Locations</button>
                        </p>
                    </form>
                </div>
                
                <div id="sales-managers" class="tab-content" style="display:none;">
                    <?php
                    $sales_managers = get_option('ac_immersive_map_sales_managers', array());
                    if (!is_array($sales_managers)) {
                        $sales_managers = array();
                    }
                    $states_list = $this->get_us_states();
                    $state_data = array();
                    foreach ($states_list as $abbr => $label) {
                        $state_data[] = array(
                            'code' => $abbr,
                            'label' => $label
                        );
                    }
                    $country_options = $this->get_country_options();
                    ?>
                    <?php
                    $sample_sales_manager_json = wp_json_encode(array(
                        array(
                            'name' => 'Noah Cantara',
                            'title' => 'Area Sales Manager',
                            'email' => 'ncantara@star-su.com',
                            'phone' => '(248) 804-7257',
                            'photo' => 'https://example.com/images/noah.jpg',
                            'states' => array('AK','AZ','CA','HI','ID','MT','NV','NM','OR','UT','WA','WY'),
                            'countries' => array()
                        ),
                        array(
                            'name' => 'Chris Cella',
                            'title' => 'Application Engineer Mgr.',
                            'email' => 'ccella@star-su.com',
                            'phone' => '(847) 347-0208',
                            'photo' => 'https://example.com/images/chris.jpg',
                            'states' => array('IL','ME','MD','MA','NH','NJ','NY','PA','RI','VT'),
                            'countries' => array('Canada')
                        )
                    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                    ?>
                    <form method="post" action="" id="sales-managers-form">
                        <?php wp_nonce_field('save_sales_managers', 'ac_sales_managers_nonce'); ?>
                        <input type="hidden" name="sales_managers_payload" id="sales_managers_payload" value="">
                        
                        <div class="sales-manager-app card" id="sales-manager-app"
                            data-initial="<?php echo esc_attr(wp_json_encode($sales_managers)); ?>"
                            data-states="<?php echo esc_attr(wp_json_encode($state_data)); ?>"
                            data-countries="<?php echo esc_attr(wp_json_encode($country_options)); ?>">
                            <div class="sales-manager-app__intro">
                                <p class="description">Define each sales manager and assign the US states and/or entire countries they cover. Managers must have at least one state or country selected to be saved.</p>
                            </div>
                            
                            <div class="sales-manager-import card">
                                <h3>Import from JSON</h3>
                                <p class="description">Paste an array of manager objects and click <strong>Replace With JSON</strong>. Each object can include <code>name</code>, <code>title</code>, <code>email</code>, <code>phone</code>, <code>photo</code>, <code>states</code> (array of 2-letter codes), and <code>countries</code> (array of full names).</p>
                                <p class="description">Example format:</p>
                                <pre class="sales-manager-import__example"><?php echo esc_html($sample_sales_manager_json); ?></pre>
                                <textarea id="sales-manager-import-input" class="large-text code" rows="8" placeholder='[{"name":"Jane Doe","states":["MI"],"countries":["Canada"],"email":"..."}]'></textarea>
                                <div class="sales-manager-import__actions">
                                    <button type="button" class="button" id="import-sales-managers">Replace With JSON</button>
                                    <span class="description">Existing managers will be replaced. This action is not undoable.</span>
                                </div>
                                <div class="sales-manager-import__status" id="sales-manager-import-status" role="status"></div>
                            </div>
                            
                            <div class="sales-manager-toolbar">
                                <button type="button" class="button button-primary" id="add-sales-manager">Add Sales Manager</button>
                                <span class="sales-manager-count" id="sales-manager-count"></span>
                            </div>
                            
                            <div id="sales-manager-list" class="sales-manager-list"></div>
                            
                            <div class="sales-manager-actions">
                                <button type="submit" name="save_sales_managers" class="button button-primary button-large">Save Sales Managers</button>
                                <span class="description">Don’t forget to save after making changes.</span>
                            </div>
                        </div>
                    </form>
                </div>
                
                <!-- Reopen settings form for remaining tabs and submit button -->
                <form id="ac-immersive-map-settings-form-continued" method="post" style="display:none;">
                    <?php wp_nonce_field('ac_immersive_map_save_settings', 'ac_immersive_map_settings_nonce_continued'); ?>
                </form>
                
                <div id="custom-css" class="tab-content" style="display:none;">
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="ac_immersive_map_custom_css">Custom CSS</label>
                            </th>
                            <td>
                                <textarea 
                                    id="ac_immersive_map_custom_css" 
                                    name="ac_immersive_map_custom_css" 
                                    rows="20" 
                                    class="large-text code" 
                                    style="font-family: 'Courier New', monospace; font-size: 13px;"
                                    placeholder="/* Add your custom CSS here */
#map-wrap {
    /* Your styles */
}"><?php echo esc_textarea(get_option('ac_immersive_map_custom_css', '')); ?></textarea>
                                <p class="description">Add custom CSS to style the immersive map. This CSS will be loaded on all pages where the map is displayed.</p>
                                <p class="description"><strong>Note:</strong> You don't need to include <code>&lt;style&gt;</code> tags. Just enter your CSS rules directly.</p>
                                <p class="description"><strong>Example:</strong></p>
                                <pre style="background: #f5f5f5; padding: 10px; border-radius: 4px; font-size: 12px; overflow-x: auto;">#sidebar {
    padding: 1rem;
}

#list li {
    margin-bottom: 0.5rem;
}</pre>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <div id="documentation" class="tab-content" style="display:none;">
                    <div class="card" style="max-width: 800px;">
                        <h2>Shortcode Usage</h2>
                        <p>To display the immersive map on any page or post, use the following shortcode:</p>
                        <div style="background: #1e1e1e; color: #d4d4d4; padding: 15px; border-radius: 4px; font-family: 'Courier New', monospace; margin: 15px 0;">
                            <code>[immersive_map]</code>
                        </div>
                        
                        <h3 style="margin-top: 30px;">Basic Example</h3>
                        <p>Simply add the shortcode to any page or post:</p>
                        <div style="background: #f5f5f5; padding: 15px; border-left: 4px solid #2271b1; margin: 15px 0;">
                            <p><strong>In your editor:</strong></p>
                            <code>[immersive_map]</code>
                        </div>
                        
                        <h3 style="margin-top: 30px;">Managing Locations</h3>
                        <ol style="line-height: 1.8;">
                            <li>Go to the <strong>Locations</strong> tab above</li>
                            <li>Click <strong>"Add Location"</strong> to manually add a location, or</li>
                            <li>Use the <strong>JSON Import</strong> feature to bulk import locations</li>
                            <li>Fill in all required fields (Title, Address, Coordinates)</li>
                            <li>Optionally add links, videos, logos, and other details</li>
                            <li>Click <strong>"Save Locations"</strong> when done</li>
                        </ol>
                        
                        <h3 style="margin-top: 30px;">Finding Coordinates</h3>
                        <p>There are several ways to get coordinates for a location:</p>
                        <ul style="line-height: 1.8;">
                            <li><strong>Automatic:</strong> Enter the address and click "Find Coordinates from Address" - the plugin will automatically geocode the address</li>
                            <li><strong>Manual:</strong> Enter coordinates manually in the format <code>latitude, longitude</code> (e.g., <code>42.975923, -85.623271</code>)</li>
                            <li><strong>Google Maps:</strong> Right-click on a location in Google Maps and copy the coordinates</li>
                            <li><strong>JSON Import:</strong> When importing JSON, coordinates are automatically converted from Lat/Long fields</li>
                        </ul>
                        
                        <h3 style="margin-top: 30px;">Customization</h3>
                        <ul style="line-height: 1.8;">
                            <li><strong>Colors:</strong> Customize brand colors, accent colors, glass effects, borders, text, and background colors in the Colors tab</li>
                            <li><strong>Icons:</strong> Set default icons and category-specific icons in the Icons and Categories tabs</li>
                            <li><strong>Categories:</strong> Create custom business unit categories with associated FontAwesome icons</li>
                        </ul>
                        
                        <h3 style="margin-top: 30px;">Location Fields</h3>
                        <p>Each location can have the following fields:</p>
                        <ul style="line-height: 1.8;">
                            <li><strong>Title:</strong> Location name (required)</li>
                            <li><strong>Title Override:</strong> Optional display title override</li>
                            <li><strong>Address:</strong> Full address (required)</li>
                            <li><strong>Coordinates:</strong> Latitude, Longitude (required)</li>
                            <li><strong>Category:</strong> Business unit category</li>
                            <li><strong>Business Unit:</strong> BU abbreviation (e.g., TRP, A&I)</li>
                            <li><strong>Business Unit HQ:</strong> HQ label (e.g., TRP AMEA)</li>
                            <li><strong>Phone Number:</strong> Location-specific phone</li>
                            <li><strong>Featured Video URL:</strong> Video embed URL for location preview</li>
                            <li><strong>Logo URL:</strong> Partner logo image URL</li>
                            <li><strong>"What We Do Here" Header:</strong> Custom header text override</li>
                            <li><strong>What We Do Here Links:</strong> Array of links (label + URL pairs)</li>
                        </ul>
                        
                        <h3 style="margin-top: 30px;">JSON Import Format</h3>
                        <p>When importing locations via JSON, use this format:</p>
                        <p><strong>Note:</strong> Only <code>Name</code>, <code>Lat</code>, <code>Long</code>, and <code>Address</code> are required. The <code>URL</code> will be added as a link in the "What We Do Here" section.</p>
                        
                        <h3 style="margin-top: 30px;">Tips & Best Practices</h3>
                        <ul style="line-height: 1.8;">
                            <li>Always verify coordinates after geocoding - use the "Find Coordinates" button and check the returned address matches</li>
                            <li>Coordinates should be in decimal degrees format (not degrees/minutes/seconds)</li>
                            <li>The map will automatically skip locations with invalid or missing coordinates</li>
                            <li>Use categories to organize locations by business unit</li>
                            <li>The "What We Do Here" section only appears if links are added</li>
                            <li>Video URLs should be iframe-compatible (e.g., Cloudflare Stream)</li>
                        </ul>
                        
                        <h3 style="margin-top: 30px;">Troubleshooting</h3>
                        <ul style="line-height: 1.8;">
                            <li><strong>Map not showing:</strong> Ensure the Mapbox API key is set in the plugin settings</li>
                            <li><strong>Locations not appearing:</strong> Check that coordinates are valid and locations are saved</li>
                            <li><strong>Geocoding not working:</strong> Verify the address is complete and specific, or enter coordinates manually</li>
                            <li><strong>Icons not showing:</strong> Ensure FontAwesome CDN is loaded (check for warning in settings)</li>
                        </ul>
                    </div>
                </div>
                
                <?php 
                // Submit button is outside form since we closed it before locations tab
                // JavaScript will handle the click and collect data from all tabs
                submit_button('Save Settings', 'primary', 'submit', true, array('id' => 'save-settings-btn'));
                ?>
                <span id="save-status" style="margin-left: 10px;"></span>
            
            <div style="margin-top: 20px; padding: 15px; background: #f0f0f1; border-left: 4px solid #2271b1;">
                <h3>Debug Logging & Diagnostics</h3>
                <p>All settings save attempts are being logged to your WordPress debug.log file.</p>
                
                <h4>Quick Log Viewer</h4>
                <?php
                $debug_log_path = WP_CONTENT_DIR . '/debug.log';
                $recent_logs = '';
                if (file_exists($debug_log_path) && is_readable($debug_log_path)) {
                    // Use tail-like approach - read last 5000 lines max for performance
                    $file_size = filesize($debug_log_path);
                    $max_bytes = 500000; // Read last 500KB max
                    $start_pos = max(0, $file_size - $max_bytes);
                    
                    $handle = fopen($debug_log_path, 'r');
                    if ($handle) {
                        fseek($handle, $start_pos);
                        if ($start_pos > 0) {
                            // Skip partial first line
                            fgets($handle);
                        }
                        
                        $relevant_lines = array();
                        while (($line = fgets($handle)) !== false) {
                            if (stripos($line, 'AC IMMERSIVE MAP') !== false || 
                                stripos($line, 'ac_immersive_map') !== false ||
                                stripos($line, 'SANITIZE:') !== false ||
                                stripos($line, 'OPTION UPDATED') !== false ||
                                stripos($line, 'OPTION ADDED') !== false) {
                                $relevant_lines[] = $line;
                            }
                        }
                        fclose($handle);
                        
                        if (!empty($relevant_lines)) {
                            // Get last 150 lines
                            $recent_logs = implode('', array_slice($relevant_lines, -150));
                        } else {
                            $recent_logs = 'No AC Immersive Map logs found in recent entries. Try saving settings to generate logs.';
                        }
                    } else {
                        $recent_logs = 'Could not open debug log file for reading.';
                    }
                } else {
                    $recent_logs = 'Debug log file not found or not readable. Make sure WP_DEBUG_LOG is enabled in wp-config.php';
                }
                ?>
                <textarea readonly style="width: 100%; height: 400px; font-family: monospace; font-size: 11px; background: #1e1e1e; color: #d4d4d4; padding: 10px; border: 1px solid #444; overflow-x: auto;" onclick="this.select();"><?php echo esc_textarea($recent_logs); ?></textarea>
                <p style="margin-top: 5px;"><small>Click the textarea and press Ctrl+A (Cmd+A on Mac) to select all, then Ctrl+C to copy.</small></p>
                
                <h4>Current Setting Values (from database)</h4>
                <ul style="font-family: monospace; font-size: 12px; background: #fff; padding: 10px; border: 1px solid #ddd;">
                    <li>Brand Color: <?php echo esc_html(get_option('ac_immersive_map_brand_color', 'NOT SET')); ?></li>
                    <li>Accent Color: <?php echo esc_html(get_option('ac_immersive_map_accent_color', 'NOT SET')); ?></li>
                    <li>Glass Color: <?php echo esc_html(get_option('ac_immersive_map_glass_color', 'NOT SET')); ?></li>
                    <li>Border Color: <?php echo esc_html(get_option('ac_immersive_map_border_color', 'NOT SET')); ?></li>
                    <li>Text Color: <?php echo esc_html(get_option('ac_immersive_map_text_color', 'NOT SET')); ?></li>
                    <li>BG Color: <?php echo esc_html(get_option('ac_immersive_map_bg_color', 'NOT SET')); ?></li>
                    <li>Welcome Text: <?php echo esc_html(substr(get_option('ac_immersive_map_welcome_text', 'NOT SET'), 0, 50)); ?>...</li>
                    <li>Show Weather: <?php echo esc_html(get_option('ac_immersive_map_show_weather', 'NOT SET')); ?></li>
                    <li>Center Preset: <?php echo esc_html(get_option('ac_immersive_map_center_preset', 'NOT SET')); ?></li>
                    <li>Zoom Level: <?php echo esc_html(get_option('ac_immersive_map_zoom_level', 'NOT SET')); ?></li>
                    <li>Card Border Radius: <?php echo esc_html(get_option('ac_immersive_map_card_border_radius', 'NOT SET')); ?></li>
                </ul>
                
                <h4>Log File Location</h4>
                <p><code><?php echo esc_html($debug_log_path); ?></code></p>
                <p><small>Make sure <code>WP_DEBUG_LOG</code> is set to <code>true</code> in your wp-config.php file.</small></p>
            </div>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            var categoryIndex = <?php 
                $categories = get_option('ac_immersive_map_categories', array());
                echo count($categories); 
            ?>;
            
            // Debug: Check if form exists
            console.log('=== FORM SETUP DEBUG ===');
            var $form = $('#ac-immersive-map-settings-form');
            console.log('Form found:', $form.length > 0);
            console.log('Form ID:', $form.attr('id'));
            var $submitBtn = $('#save-settings-btn');
            console.log('Submit button found:', $submitBtn.length > 0);
            console.log('jQuery version:', $.fn.jquery);
            
            // ========================================
            // LOCATIONS FORM HANDLERS (SET UP FIRST)
            // ========================================
            
            // Locations form AJAX submission handler (completely separate from settings)
            function saveLocationsViaAjax() {
                var $form = $('#locations-form');
                var $submitBtn = $form.find('button[name="save_locations"]');
                var $status = $('#locations-save-status');
                
                if ($form.length === 0) {
                    console.error('Locations form not found!');
                    alert('Error: Locations form not found. Please refresh the page.');
                    return false;
                }
                
                // Disable submit button
                $submitBtn.prop('disabled', true).text('Saving...');
                
                // Create status element if it doesn't exist
                if ($status.length === 0) {
                    $status = $('<span id="locations-save-status" style="margin-left: 10px;"></span>');
                    $submitBtn.after($status);
                }
                $status.html('<span style="color: #666;">Saving locations...</span>');
                
                // Serialize form data - jQuery handles array fields automatically
                var formData = $form.serialize();
                
                // Get nonce and add action
                var nonceValue = $('#ac_locations_nonce').val();
                formData += '&nonce=' + encodeURIComponent(nonceValue);
                formData += '&action=ac_immersive_map_save_locations';
                
                console.log('=== AJAX SUBMIT LOCATIONS ===');
                console.log('Form data:', formData);
                
                $.ajax({
                    url: ajaxurl || '<?php echo admin_url("admin-ajax.php"); ?>',
                    type: 'POST',
                    data: formData,
                    dataType: 'json',
                    success: function(response) {
                        console.log('Locations AJAX Success:', response);
                        if (response.success) {
                            $status.html('<span style="color: #46b450; font-weight: bold;">✓ ' + response.data.message + '</span>');
                            // Show success notice
                            $('h1').after('<div class="notice notice-success is-dismissible"><p><strong>AC Immersive Map:</strong> ' + response.data.message + '</p></div>');
                            // Fade out status after 3 seconds
                            setTimeout(function() {
                                $status.fadeOut(function() {
                                    $(this).html('').show();
                                });
                            }, 3000);
                        } else {
                            $status.html('<span style="color: #dc3232; font-weight: bold;">✗ ' + response.data.message + '</span>');
                            // Show error notice
                            $('h1').after('<div class="notice notice-error is-dismissible"><p><strong>AC Immersive Map:</strong> ' + response.data.message + '</p></div>');
                        }
                        $submitBtn.prop('disabled', false).text('Save Locations');
                    },
                    error: function(xhr, status, error) {
                        console.error('Locations AJAX Error:', status, error);
                        console.error('Response:', xhr.responseText);
                        $status.html('<span style="color: #dc3232; font-weight: bold;">✗ Error saving locations. Check console for details.</span>');
                        $('h1').after('<div class="notice notice-error is-dismissible"><p><strong>AC Immersive Map:</strong> Error saving locations. Please check the debug log.</p></div>');
                        $submitBtn.prop('disabled', false).text('Save Locations');
                    }
                });
                
                return false;
            }
            
            // Attach locations handlers FIRST (before settings handlers)
            // Use direct binding with immediate stop
            $('#locations-form button[name="save_locations"]').on('click', function(e) {
                console.log('=== SAVE LOCATIONS BUTTON CLICKED (DIRECT) ===');
                e.preventDefault();
                e.stopImmediatePropagation();
                e.stopPropagation();
                saveLocationsViaAjax();
                return false;
            });
            
            $('#locations-form').on('submit', function(e) {
                console.log('=== LOCATIONS FORM SUBMIT (DIRECT) ===');
                e.preventDefault();
                e.stopImmediatePropagation();
                e.stopPropagation();
                saveLocationsViaAjax();
                return false;
            });
            
            // ========================================
            // SETTINGS FORM HANDLERS (SET UP AFTER)
            // ========================================
            
            // Function to save settings via AJAX
            function saveSettingsViaAjax() {
                // CRITICAL CHECK: Make sure we're NOT in the locations tab
                if ($('#locations').is(':visible')) {
                    console.log('Locations tab is visible - aborting settings save');
                    return false;
                }
                
                // Check if locations form is visible
                if ($('#locations-form').is(':visible')) {
                    console.log('Locations form is visible - aborting settings save');
                    return false;
                }
                
                // Collect form data from all visible tabs (they may be in different form elements)
                var $allForms = $('#ac-immersive-map-settings-form, #ac-immersive-map-settings-form-continued');
                var $submitBtn = $('#save-settings-btn');
                var $status = $('#save-status');
                
                // Only proceed if we have at least one settings form
                if ($allForms.length === 0) {
                    console.error('Settings form not found!');
                    alert('Error: Settings form not found. Please refresh the page.');
                    return false;
                }
                
                // Triple-check: Make sure the submit button clicked is NOT the save_locations button
                if ($('button[name="save_locations"]:focus').length > 0 || $('button[name="save_locations"]:active').length > 0) {
                    console.log('Save Locations button was clicked - aborting settings save');
                    return false;
                }
                
                // Disable submit button
                $submitBtn.prop('disabled', true).val('Saving...');
                if ($status.length > 0) {
                    $status.html('<span style="color: #666;">Saving settings...</span>');
                }
                
                // Collect all form data as object from all settings forms
                var formDataObj = {};
                $allForms.each(function() {
                    $(this).serializeArray().forEach(function(field) {
                        formDataObj[field.name] = field.value;
                    });
                });
                
                // Also collect data from visible tab content that might not be in a form
                // (like categories tab which is inside the main form but before locations)
                $('.tab-content:visible input, .tab-content:visible select, .tab-content:visible textarea').each(function() {
                    var $field = $(this);
                    var name = $field.attr('name');
                    // Skip if it's part of locations form
                    if (name && !$field.closest('#locations-form').length) {
                        if ($field.attr('type') === 'checkbox') {
                            formDataObj[name] = $field.is(':checked') ? $field.val() : '0';
                        } else {
                            formDataObj[name] = $field.val() || '';
                        }
                    }
                });
                
                // Get nonce (check both possible nonce fields)
                var nonceValue = $('#ac_immersive_map_settings_nonce').val() || $('#ac_immersive_map_settings_nonce_continued').val();
                if (nonceValue) {
                    formDataObj['nonce'] = nonceValue;
                }
                delete formDataObj['ac_immersive_map_settings_nonce']; // Remove old field name
                delete formDataObj['ac_immersive_map_settings_nonce_continued']; // Remove continued field name
                
                // Add action
                formDataObj['action'] = 'ac_immersive_map_save_settings';
                
                // Add categories if they exist
                var categories = [];
                $('.category-item').each(function() {
                    var $item = $(this);
                    var name = $item.find('input[name*="[name]"]').val();
                    var icon = $item.find('input[name*="[icon]"]').val();
                    if (name) {
                        categories.push({name: name, icon: icon || ''});
                    }
                });
                if (categories.length > 0) {
                    formDataObj['ac_immersive_map_categories'] = JSON.stringify(categories);
                }
                
                console.log('=== AJAX SUBMIT ===');
                console.log('Form data object:', formDataObj);
                console.log('Nonce value:', nonceValue);
                console.log('AJAX URL:', ajaxurl || '<?php echo admin_url("admin-ajax.php"); ?>');
                
                $.ajax({
                    url: ajaxurl || '<?php echo admin_url("admin-ajax.php"); ?>',
                    type: 'POST',
                    data: formDataObj,
                    dataType: 'json',
                    success: function(response) {
                        console.log('AJAX Success:', response);
                        if (response.success) {
                            if ($status.length > 0) {
                                $status.html('<span style="color: #46b450; font-weight: bold;">✓ ' + response.data.message + '</span>');
                            }
                            // Show success notice
                            $('h1').after('<div class="notice notice-success is-dismissible"><p><strong>AC Immersive Map:</strong> ' + response.data.message + '</p></div>');
                            // Fade out status after 3 seconds
                            if ($status.length > 0) {
                                setTimeout(function() {
                                    $status.fadeOut(function() {
                                        $(this).html('').show();
                                    });
                                }, 3000);
                            }
                        } else {
                            if ($status.length > 0) {
                                $status.html('<span style="color: #dc3232; font-weight: bold;">✗ ' + response.data.message + '</span>');
                            }
                            // Show error notice
                            $('h1').after('<div class="notice notice-error is-dismissible"><p><strong>AC Immersive Map:</strong> ' + response.data.message + '</p></div>');
                        }
                        $submitBtn.prop('disabled', false).val('Save Settings');
                    },
                    error: function(xhr, status, error) {
                        console.error('AJAX Error:', status, error);
                        console.error('Response:', xhr.responseText);
                        if ($status.length > 0) {
                            $status.html('<span style="color: #dc3232; font-weight: bold;">✗ Error saving settings. Check console for details.</span>');
                        }
                        $('h1').after('<div class="notice notice-error is-dismissible"><p><strong>AC Immersive Map:</strong> Error saving settings. Please check the debug log.</p></div>');
                        $submitBtn.prop('disabled', false).val('Save Settings');
                    }
                });
                
                return false;
            }
            
            // AJAX form submission - attach to form submit event (ONLY for settings form)
            // Use direct binding, NOT delegation, to ensure it only affects this specific form
            var $settingsForms = $('#ac-immersive-map-settings-form, #ac-immersive-map-settings-form-continued');
            if ($settingsForms.length > 0) {
                $settingsForms.off('submit').on('submit', function(e) {
                    // CRITICAL: Check if locations tab is visible - if so, don't handle this
                    if ($('#locations').is(':visible')) {
                        console.log('Locations tab is visible - ignoring settings form submit');
                        return true; // Let locations handler deal with it
                    }
                    
                    // Check if this submit was triggered by the locations button
                    if (e.originalEvent && e.originalEvent.submitter && $(e.originalEvent.submitter).attr('name') === 'save_locations') {
                        console.log('Settings form submit ignored - triggered by locations button');
                        return true; // Let locations handler deal with it
                    }
                    
                    console.log('Settings form submit event triggered');
                    // Verify this is actually a settings form
                    var formId = $(this).attr('id');
                    if (formId !== 'ac-immersive-map-settings-form' && formId !== 'ac-immersive-map-settings-form-continued') {
                        console.log('Not settings form - allowing normal submission');
                        return true;
                    }
                    e.preventDefault();
                    e.stopPropagation();
                    return saveSettingsViaAjax();
                });
            }
            
            // Also attach directly to button click as fallback (ONLY for settings button)
            var $settingsBtn = $('#save-settings-btn');
            if ($settingsBtn.length > 0) {
                $settingsBtn.off('click').on('click', function(e) {
                    // CRITICAL: Check if locations tab is visible - if so, don't handle this
                    if ($('#locations').is(':visible')) {
                        console.log('Locations tab is visible - ignoring settings button click');
                        return true; // Let locations handler deal with it
                    }
                    
                    // Ignore if this is the locations button
                    if ($(this).attr('name') === 'save_locations') {
                        console.log('Settings button handler ignoring locations button');
                        return true;
                    }
                    
                    console.log('Settings button click event triggered');
                    // Verify this is actually the settings button
                    if ($(this).attr('id') !== 'save-settings-btn') {
                        console.log('Not settings button - allowing normal submission');
                        return true;
                    }
                    e.preventDefault();
                    e.stopPropagation();
                    return saveSettingsViaAjax();
                });
            }
            
            
            // Sales managers UI
            (function() {
                const appEl = document.getElementById('sales-manager-app');
                const listEl = document.getElementById('sales-manager-list');
                const addBtn = document.getElementById('add-sales-manager');
                const countEl = document.getElementById('sales-manager-count');
                const formEl = document.getElementById('sales-managers-form');
                const payloadEl = document.getElementById('sales_managers_payload');
                const importTextarea = document.getElementById('sales-manager-import-input');
                const importBtn = document.getElementById('import-sales-managers');
                const importStatusEl = document.getElementById('sales-manager-import-status');
                
                if (!appEl || !listEl || !addBtn || !formEl || !payloadEl) {
                    return;
                }
                
                const parseJSON = (value, fallback) => {
                    if (!value) return fallback;
                    try {
                        return JSON.parse(value);
                    } catch (err) {
                        console.warn('Unable to parse JSON dataset value', err);
                        return fallback;
                    }
                };
                
                const statesList = parseJSON(appEl.dataset.states, []);
                const countryOptionsBase = parseJSON(appEl.dataset.countries, []);
                const initialManagers = parseJSON(appEl.dataset.initial, []);
                
                const stateCodes = new Set(statesList.map(item => item.code));
                
                let countryOptionsSet = new Set(countryOptionsBase);
                
                const normalizeCountry = (country) => {
                    if (!country) return '';
                    const trimmed = country.trim();
                    if (!trimmed) return '';
                    return trimmed.replace(/\s+/g, ' ').toLowerCase().replace(/\b\w/g, c => c.toUpperCase());
                };
                
                const normalizeManager = (manager = {}) => {
                    const base = {
                        name: '',
                        title: '',
                        email: '',
                        phone: '',
                        photo: '',
                        states: [],
                        countries: []
                    };
                    
                    const merged = Object.assign({}, base, manager);
                    
                    // Legacy support: convert regions string to states/countries
                    if ((!merged.states || merged.states.length === 0) && merged.regions) {
                        const tokens = Array.isArray(merged.regions) ? merged.regions : merged.regions.split(',');
                        const states = [];
                        const countries = [];
                        tokens.forEach(token => {
                            const value = String(token || '').trim();
                            if (!value) return;
                            const upper = value.toUpperCase();
                            if (stateCodes.has(upper)) {
                                states.push(upper);
                            } else {
                                countries.push(normalizeCountry(value));
                            }
                        });
                        merged.states = states;
                        merged.countries = countries;
                    }
                    
                    merged.states = Array.isArray(merged.states) ? merged.states.map(code => code ? String(code).toUpperCase() : '').filter(code => stateCodes.has(code)) : [];
                    merged.countries = Array.isArray(merged.countries) ? merged.countries.map(normalizeCountry).filter(Boolean) : [];
                    
                    merged.states = Array.from(new Set(merged.states));
                    merged.countries = Array.from(new Set(merged.countries));
                    
                    merged.countries.forEach(country => countryOptionsSet.add(country));
                    
                    return merged;
                };
                
                const emptyManager = () => ({
                    name: '',
                    title: '',
                    email: '',
                    phone: '',
                    photo: '',
                    states: [],
                    countries: []
                });
                
                let managers = initialManagers.length ? initialManagers.map(normalizeManager) : [emptyManager()];
                
                const updateCount = () => {
                    if (!countEl) return;
                    const total = managers.length;
                    const coveredStates = new Set();
                    const coveredCountries = new Set();
                    managers.forEach(mgr => {
                        (mgr.states || []).forEach(state => coveredStates.add(state));
                        (mgr.countries || []).forEach(country => coveredCountries.add(country));
                    });
                    countEl.textContent = `${total} manager${total === 1 ? '' : 's'} • ${coveredStates.size} states • ${coveredCountries.size} countries`;
                };
                
                const renderCountryOptions = (manager) => {
                    const combined = Array.from(new Set([...countryOptionsSet, ...(manager.countries || [])]));
                    combined.sort();
                    return combined.map(option => {
                        const selected = manager.countries.includes(option) ? 'selected' : '';
                        return `<option value="${option}" ${selected}>${option}</option>`;
                    }).join('');
                };
                
                const renderStateOptions = (manager) => {
                    return statesList.map(item => {
                        const selected = manager.states.includes(item.code) ? 'selected' : '';
                        return `<option value="${item.code}" ${selected}>${item.label} (${item.code})</option>`;
                    }).join('');
                };
                
                const renderManagerCard = (manager, index) => {
                    return `
                        <div class="sales-manager-card" data-index="${index}">
                            <div class="sales-manager-card__header">
                                <h3 class="sales-manager-card__title">Sales Manager ${index + 1}</h3>
                                <div>
                                    <button type="button" class="button button-link-delete" data-action="remove-manager" data-index="${index}">
                                        Remove
                                    </button>
                                </div>
                            </div>
                            <div class="sales-manager-card__body">
                                <div class="sales-manager-field">
                                    <label>Name *</label>
                                    <input type="text" class="regular-text" data-field="name" data-index="${index}" value="${manager.name || ''}" required>
                                </div>
                                <div class="sales-manager-field">
                                    <label>Title</label>
                                    <input type="text" class="regular-text" data-field="title" data-index="${index}" value="${manager.title || ''}">
                                </div>
                                <div class="sales-manager-field">
                                    <label>Email *</label>
                                    <input type="email" class="regular-text" data-field="email" data-index="${index}" value="${manager.email || ''}" required>
                                </div>
                                <div class="sales-manager-field">
                                    <label>Phone</label>
                                    <input type="text" class="regular-text" data-field="phone" data-index="${index}" value="${manager.phone || ''}">
                                </div>
                                <div class="sales-manager-field">
                                    <label>Photo URL</label>
                                    <input type="url" class="regular-text" data-field="photo" data-index="${index}" value="${manager.photo || ''}">
                                    <p class="description">Paste an absolute image URL (optional).</p>
                                </div>
                                <div class="sales-manager-field">
                                    <label>States (multi-select)</label>
                                    <select multiple class="widefat sales-manager-multiselect" data-field="states" data-index="${index}">
                                        ${renderStateOptions(manager)}
                                    </select>
                                </div>
                                <div class="sales-manager-field">
                                    <label>Countries</label>
                                    <div class="sales-manager-chips" data-role="country-chips" data-index="${index}">
                                        ${(manager.countries || []).map(country => `
                                            <span class="sales-manager-chip">
                                                ${country}
                                                <button type="button" title="Remove" data-action="remove-country" data-country="${country}" data-index="${index}">&times;</button>
                                            </span>
                                        `).join('')}
                                    </div>
                                    <div class="sales-manager-country-input">
                                        <input type="text" class="regular-text" placeholder="Add country" data-role="country-input" data-index="${index}">
                                        <button type="button" class="button" data-action="add-country" data-index="${index}">Add</button>
                                    </div>
                                    <p class="description">Type a country name (e.g., United States, Mexico, Brazil) and click Add. You can add multiple countries per manager.</p>
                                    <div class="sales-manager-field">
                                        <label>Country Suggestions</label>
                                        <select multiple class="widefat sales-manager-multiselect" data-field="countries" data-index="${index}">
                                            ${renderCountryOptions(manager)}
                                        </select>
                                        <p class="description">Hold Cmd/Ctrl to select multiple countries.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                };
                
                const render = () => {
                    listEl.innerHTML = managers.map((manager, idx) => renderManagerCard(manager, idx)).join('');
                    
                    // Update states selections
                    updateCount();
                };
                
                const ensureAtLeastOneManager = () => {
                    if (managers.length === 0) {
                        managers = [emptyManager()];
                    }
                };
                
                addBtn.addEventListener('click', () => {
                    managers.push(emptyManager());
                    render();
                });
                
                const setImportStatus = (message, type = 'success') => {
                    if (!importStatusEl) return;
                    importStatusEl.textContent = message;
                    importStatusEl.classList.remove('is-error', 'is-success');
                    importStatusEl.classList.add(type === 'error' ? 'is-error' : 'is-success');
                };
                
                if (importBtn && importTextarea) {
                    importBtn.addEventListener('click', () => {
                        const raw = importTextarea.value.trim();
                        if (!raw) {
                            setImportStatus('Paste JSON before importing.', 'error');
                            return;
                        }
                        try {
                            const parsed = JSON.parse(raw);
                            if (!Array.isArray(parsed)) {
                                throw new Error('JSON must be an array of manager objects.');
                            }
                            const normalized = parsed.map(normalizeManager).filter(mgr => {
                                return (mgr.name || '').trim() && (mgr.email || '').trim() && (mgr.states.length || mgr.countries.length);
                            });
                            if (!normalized.length) {
                                throw new Error('No valid managers found. Ensure each entry has name, email, and at least one state or country.');
                            }
                            managers = normalized;
                            render();
                            setImportStatus(`Imported ${normalized.length} manager${normalized.length === 1 ? '' : 's'} from JSON.`, 'success');
                        } catch (error) {
                            console.error('Sales manager import error', error);
                            setImportStatus(error.message || 'Invalid JSON. Please check the format and try again.', 'error');
                        }
                    });
                }
                
                const handleFieldChange = (event) => {
                    const target = event.target;
                    const field = target.dataset.field;
                    if (!field) return;
                    const cardEl = target.closest('.sales-manager-card');
                    if (!cardEl) return;
                    const index = parseInt(cardEl.dataset.index, 10);
                    if (!Number.isFinite(index) || !managers[index]) return;
                    
                    if (field === 'states') {
                        const values = Array.from(target.selectedOptions).map(opt => opt.value.toUpperCase()).filter(code => stateCodes.has(code));
                        managers[index].states = Array.from(new Set(values));
                    } else if (field === 'countries') {
                        const values = Array.from(target.selectedOptions).map(opt => normalizeCountry(opt.value)).filter(Boolean);
                        values.forEach(country => countryOptionsSet.add(country));
                        managers[index].countries = Array.from(new Set(values));
                    } else if (field === 'name' || field === 'title' || field === 'email' || field === 'phone' || field === 'photo') {
                        managers[index][field] = target.value.trim();
                    }
                };
                
                listEl.addEventListener('input', handleFieldChange);
                listEl.addEventListener('change', handleFieldChange);
                
                listEl.addEventListener('click', (event) => {
                    const removeManagerBtn = event.target.closest('[data-action="remove-manager"]');
                    if (removeManagerBtn) {
                        const index = parseInt(removeManagerBtn.dataset.index, 10);
                        if (Number.isFinite(index)) {
                            managers.splice(index, 1);
                            ensureAtLeastOneManager();
                            render();
                        }
                        return;
                    }
                    
                    const addCountryBtn = event.target.closest('[data-action="add-country"]');
                    if (addCountryBtn) {
                        const index = parseInt(addCountryBtn.dataset.index, 10);
                        const card = listEl.querySelector(`.sales-manager-card[data-index="${index}"]`);
                        if (!card) return;
                        const inputEl = card.querySelector('[data-role="country-input"]');
                        if (!inputEl) return;
                        const value = normalizeCountry(inputEl.value);
                        if (value) {
                            if (!managers[index].countries.includes(value)) {
                                managers[index].countries.push(value);
                            }
                            countryOptionsSet.add(value);
                            inputEl.value = '';
                            render();
                        }
                        return;
                    }
                    
                    const removeCountryBtn = event.target.closest('[data-action="remove-country"]');
                    if (removeCountryBtn) {
                        const index = parseInt(removeCountryBtn.dataset.index, 10);
                        const country = normalizeCountry(removeCountryBtn.dataset.country);
                        if (Number.isFinite(index) && country) {
                            managers[index].countries = managers[index].countries.filter(item => item !== country);
                            render();
                        }
                        return;
                    }
                });
                
                formEl.addEventListener('submit', (event) => {
                    const sanitized = managers
                        .map(manager => ({
                            name: (manager.name || '').trim(),
                            title: (manager.title || '').trim(),
                            email: (manager.email || '').trim(),
                            phone: (manager.phone || '').trim(),
                            photo: (manager.photo || '').trim(),
                            states: Array.from(new Set((manager.states || []).filter(code => stateCodes.has(code)))),
                            countries: Array.from(new Set((manager.countries || []).map(normalizeCountry).filter(Boolean)))
                        }))
                        .filter(manager => manager.name && manager.email && (manager.states.length || manager.countries.length));
                    
                    if (!sanitized.length) {
                        event.preventDefault();
                        alert('Please add at least one sales manager with a name, email, and coverage area.');
                        return;
                    }
                    
                    payloadEl.value = JSON.stringify(sanitized);
                });
                
                render();
            })();
            
            // Tab switching
            $('.nav-tab').on('click', function(e) {
                e.preventDefault();
                var target = $(this).attr('href');
                
                $('.nav-tab').removeClass('nav-tab-active');
                $(this).addClass('nav-tab-active');
                
                $('.tab-content').hide();
                $(target).show();
                
                // Reinitialize ACF when sales managers tab is shown
                if (target === '#sales-managers') {
                    // Wait for ACF to be available, then reinitialize
                    function initACF() {
                        if (typeof acf !== 'undefined') {
                            // Trigger ACF to reinitialize fields in the now-visible tab
                            setTimeout(function() {
                                var $tab = $(target);
                                
                                // First, make sure the tab is visible
                                $tab.show();
                                
                                // Check if ACF form exists
                                var $acfForm = $tab.find('form.acf-form');
                                if ($acfForm.length === 0) {
                                    console.warn('ACF form not found in sales managers tab');
                                    return;
                                }
                                
                                // Trigger ACF ready action - this is crucial for initialization
                                acf.do_action('ready');
                                
                                // Find and initialize all ACF fields
                                $tab.find('.acf-field').each(function() {
                                    var $field = $(this);
                                    var field = acf.getField($field);
                                    if (field) {
                                        field.initialize();
                                    }
                                });
                                
                                // Specifically handle repeater fields - this is the key part
                                var $repeater = $tab.find('.acf-repeater');
                                if ($repeater.length) {
                                    $repeater.each(function() {
                                        var $rep = $(this);
                                        var repeater = acf.getField($rep);
                                        if (repeater) {
                                            repeater.initialize();
                                            // Force render the repeater
                                            repeater.render();
                                        }
                                        // Also trigger refresh multiple times to ensure it works
                                        acf.do_action('refresh', $rep);
                                        setTimeout(function() {
                                            acf.do_action('refresh', $rep);
                                        }, 100);
                                    });
                                } else {
                                    console.warn('ACF repeater field not found');
                                }
                                
                                // Trigger append action to ensure all handlers are bound
                                acf.do_action('append', $tab);
                                
                                // Force a layout refresh for repeaters
                                $tab.find('.acf-repeater').each(function() {
                                    var $rep = $(this);
                                    acf.do_action('refresh', $rep);
                                });
                            }, 300);
                        } else {
                            // If ACF not ready yet, wait a bit and try again
                            setTimeout(initACF, 300);
                        }
                    }
                    // Start initialization
                    initACF();
                }
            });
            
            // Also initialize ACF if sales managers tab is already visible on page load
            if ($('#sales-managers').is(':visible')) {
                function initACFOnLoad() {
                    if (typeof acf !== 'undefined') {
                        setTimeout(function() {
                            acf.do_action('ready');
                            var $repeater = $('#sales-managers').find('.acf-repeater');
                            if ($repeater.length) {
                                acf.do_action('refresh', $repeater);
                            }
                        }, 100);
                    } else {
                        setTimeout(initACFOnLoad, 200);
                    }
                }
                initACFOnLoad();
            }
            
            // Fallback: Direct binding to ACF repeater add button as backup
            // This ensures the button works even if ACF initialization is delayed
            $(document).on('click', '#sales-managers .acf-button[data-name="add-row"]', function(e) {
                // Let ACF handle it first, but if it doesn't work, this ensures something happens
                var $button = $(this);
                setTimeout(function() {
                    // Check if a new row was added
                    var $repeater = $button.closest('.acf-repeater');
                    if ($repeater.length && typeof acf !== 'undefined') {
                        // Force ACF to refresh if button was clicked but nothing happened
                        acf.do_action('refresh', $repeater);
                    }
                }, 500);
            });
            
            // Show/hide custom coordinates field based on preset selection
            $('#ac_immersive_map_center_preset').on('change', function() {
                if ($(this).val() === 'custom') {
                    $('#custom-coords-row').show();
                } else {
                    $('#custom-coords-row').hide();
                }
            });
            
            // Color picker sync
            $('input[type="color"]').on('change', function() {
                var colorInput = $(this);
                var textInput = $('input.color-text[data-color-input="' + colorInput.attr('id') + '"]');
                if (textInput.length) {
                    textInput.val(colorInput.val());
                }
            });
            
            $('input.color-text').on('input', function() {
                var textInput = $(this);
                var colorInput = $('#' + textInput.data('color-input'));
                if (colorInput.length && textInput.val().match(/^#[0-9A-Fa-f]{6}$/)) {
                    colorInput.val(textInput.val());
                }
            });
            
            // Add category
            $('#add-category').on('click', function() {
                var html = '<div class="category-item" style="margin-bottom: 15px; padding: 15px; border: 1px solid #ddd; background: #f9f9f9;">' +
                    '<div style="display: flex; gap: 10px; align-items: center;">' +
                    '<input type="text" name="ac_immersive_map_categories[' + categoryIndex + '][name]" value="" class="regular-text category-name" style="flex: 1;" required />' +
                    '<input type="text" name="ac_immersive_map_categories[' + categoryIndex + '][icon]" value="" class="regular-text category-icon" style="width: 200px;" required />' +
                    '<button type="button" class="button remove-category" style="background: #dc3232; color: white; border-color: #dc3232;">Remove</button>' +
                    '</div>' +
                    '</div>';
                $('#categories-list').append(html);
                categoryIndex++;
            });
            
            // Remove category
            $(document).on('click', '.remove-category', function() {
                $(this).closest('.category-item').remove();
            });
            
            // Locations tab functionality
            var locationIndex = <?php 
                $locations_count = isset($locations) && is_array($locations) ? count($locations) : 0;
                echo $locations_count; 
            ?>;
            var linkIndexes = {};
            var lastImportedCount = 0; // Track how many locations were imported in last JSON import
            
            // Import JSON functionality
            $('#import-json').on('click', function() {
                var jsonText = $('#json-import').val().trim();
                var $status = $('#import-status');
                
                if (!jsonText) {
                    $status.html('<span style="color: #d63638;">Please paste JSON data first.</span>');
                    return;
                }
                
                try {
                    var jsonData = JSON.parse(jsonText);
                    
                    if (!Array.isArray(jsonData)) {
                        $status.html('<span style="color: #d63638;">JSON must be an array of location objects.</span>');
                        return;
                    }
                    
                    var imported = 0;
                    var needsGeocoding = 0;
                    var categories = <?php echo json_encode(array_column($categories, 'name')); ?>;
                    
                    jsonData.forEach(function(item) {
                        // Skip if missing required fields (Address is required, but Lat/Long can be missing)
                        if (!item.Name || !item.Address) {
                            return;
                        }
                        
                        // Build coordinates if available, otherwise mark for geocoding
                        var coords = '';
                        if (item.Lat && item.Long) {
                            coords = parseFloat(item.Lat).toFixed(6) + ', ' + parseFloat(item.Long).toFixed(6);
                        } else {
                            needsGeocoding++;
                        }
                        
                        // Build HTML for new location
                        var html = '<div class="location-item" style="margin-bottom: 30px; padding: 20px; border: 1px solid #ddd; background: #f9f9f9; border-radius: 4px;">' +
                            '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">' +
                            '<h3 style="margin: 0;">Location ' + (locationIndex + 1) + '</h3>' +
                            '<button type="button" class="button remove-location" style="background: #dc3232; color: white; border-color: #dc3232;">Remove Location</button>' +
                            '</div>' +
                            '<table class="form-table">' +
                            '<tr><th scope="row"><label>Title *</label></th><td><input type="text" name="locations[' + locationIndex + '][title]" value="' + escapeHtml(item.Name || '') + '" class="regular-text" required /></td></tr>' +
                            '<tr><th scope="row"><label>Title Override</label></th><td><input type="text" name="locations[' + locationIndex + '][title_override]" value="" class="regular-text" /></td></tr>' +
                            '<tr><th scope="row"><label>Address *</label></th><td><textarea name="locations[' + locationIndex + '][address]" rows="3" class="large-text" required>' + escapeHtml(item.Address || '') + '</textarea><button type="button" class="button button-secondary find-coords" style="margin-top: 5px;">Find Coordinates from Address</button><div class="coords-result" style="margin-top: 10px; padding: 10px; background: #f0f0f0; display: none;"></div></td></tr>' +
                            '<tr><th scope="row"><label>Coordinates *</label></th><td><input type="text" name="locations[' + locationIndex + '][coordinates]" value="' + escapeHtml(coords) + '" class="regular-text" required /></td></tr>' +
                            '<tr><th scope="row"><label>Category</label></th><td><select name="locations[' + locationIndex + '][category]" class="regular-text"><option value="">-- Select Category --</option>';
                        
                        // Add category options
                        categories.forEach(function(cat) {
                            html += '<option value="' + escapeHtml(cat) + '">' + escapeHtml(cat) + '</option>';
                        });
                        
                        html += '</select></td></tr>' +
                            '<tr><th scope="row"><label>Business Unit</label></th><td><input type="text" name="locations[' + locationIndex + '][business_unit]" value="" class="regular-text" /></td></tr>' +
                            '<tr><th scope="row"><label>Business Unit HQ</label></th><td><input type="text" name="locations[' + locationIndex + '][business_unit_hq]" value="" class="regular-text" /></td></tr>' +
                            '<tr><th scope="row"><label>Phone Number</label></th><td><input type="text" name="locations[' + locationIndex + '][phone]" value="' + escapeHtml(item.Phone || '') + '" class="regular-text" /></td></tr>' +
                            '<tr><th scope="row"><label>Featured Video URL</label></th><td><input type="text" name="locations[' + locationIndex + '][video]" value="" class="large-text" /></td></tr>' +
                            '<tr><th scope="row"><label>Logo URL</label></th><td><input type="text" name="locations[' + locationIndex + '][logo]" value="" class="large-text" /></td></tr>' +
                            '<tr><th scope="row"><label>"What We Do Here" Header</label></th><td><input type="text" name="locations[' + locationIndex + '][links_header]" value="" class="large-text" /></td></tr>' +
                            '<tr><th scope="row"><label>What We Do Here Links</label><td><div class="links-container">';
                        
                        // Add URL as a link if provided
                        if (item.URL) {
                            html += '<div class="link-item" style="margin-bottom: 10px; padding: 10px; border: 1px solid #ccc; background: white;">' +
                                '<div style="display: flex; gap: 10px; align-items: center;">' +
                                '<input type="text" name="locations[' + locationIndex + '][links][0][label]" value="' + escapeHtml(item.Name || '') + '" class="regular-text" style="flex: 1;" required />' +
                                '<input type="text" name="locations[' + locationIndex + '][links][0][url]" value="' + escapeHtml(item.URL) + '" class="regular-text" style="flex: 1;" required />' +
                                '<button type="button" class="button remove-link" style="background: #dc3232; color: white; border-color: #dc3232;">Remove</button>' +
                                '</div></div>';
                            linkIndexes[locationIndex] = 1;
                        } else {
                            linkIndexes[locationIndex] = 0;
                        }
                        
                        html += '</div><button type="button" class="button button-secondary add-link">Add Link</button></td></tr>' +
                            '</table></div>';
                        
                        $('#locations-repeater').append(html);
                        locationIndex++;
                        imported++;
                    });
                    
                    // Store imported count for geocoding button
                    lastImportedCount = imported;
                    
                    if (imported > 0) {
                        var statusMsg = '<span style="color: #00a32a;">Successfully imported ' + imported + ' location(s).</span>';
                        if (needsGeocoding > 0) {
                            statusMsg += ' <span style="color: #d63638;">' + needsGeocoding + ' location(s) need coordinates.</span>';
                            statusMsg += ' <button type="button" id="geocode-imported" class="button button-secondary" style="margin-left: 10px;">Get All Coordinates for Imported Locations</button>';
                        }
                        $status.html(statusMsg);
                        $('#json-import').val(''); // Clear the textarea
                        // Scroll to first imported location
                        $('html, body').animate({
                            scrollTop: $('#locations-repeater .location-item').last().offset().top - 100
                        }, 500);
                    } else {
                        $status.html('<span style="color: #d63638;">No valid locations found in JSON. Ensure each object has Name and Address fields.</span>');
                    }
                } catch (e) {
                    $status.html('<span style="color: #d63638;">Invalid JSON format: ' + e.message + '</span>');
                }
            });
            
            // Helper function to escape HTML
            function escapeHtml(text) {
                if (!text) return '';
                var map = {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                };
                return text.toString().replace(/[&<>"']/g, function(m) { return map[m]; });
            }
            
            // Add location
            $('#add-location').on('click', function() {
                var html = '<div class="location-item" style="margin-bottom: 30px; padding: 20px; border: 1px solid #ddd; background: #f9f9f9; border-radius: 4px;">' +
                    '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">' +
                    '<h3 style="margin: 0;">Location ' + (locationIndex + 1) + '</h3>' +
                    '<button type="button" class="button remove-location" style="background: #dc3232; color: white; border-color: #dc3232;">Remove Location</button>' +
                    '</div>' +
                    '<table class="form-table">' +
                    '<tr><th scope="row"><label>Title *</label></th><td><input type="text" name="locations[' + locationIndex + '][title]" value="" class="regular-text" required /></td></tr>' +
                    '<tr><th scope="row"><label>Title Override</label></th><td><input type="text" name="locations[' + locationIndex + '][title_override]" value="" class="regular-text" /></td></tr>' +
                    '<tr><th scope="row"><label>Address *</label></th><td><textarea name="locations[' + locationIndex + '][address]" rows="3" class="large-text" required></textarea><button type="button" class="button button-secondary find-coords" style="margin-top: 5px;">Find Coordinates from Address</button><div class="coords-result" style="margin-top: 10px; padding: 10px; background: #f0f0f0; display: none;"></div></td></tr>' +
                    '<tr><th scope="row"><label>Coordinates *</label></th><td><input type="text" name="locations[' + locationIndex + '][coordinates]" value="" class="regular-text" required /></td></tr>' +
                    '<tr><th scope="row"><label>Category</label></th><td><select name="locations[' + locationIndex + '][category]" class="regular-text"><option value="">-- Select Category --</option><?php foreach ($categories as $cat): $cat_name = isset($cat['name']) ? $cat['name'] : ''; if (!empty($cat_name)) { echo '<option value="' . esc_attr($cat_name) . '">' . esc_html($cat_name) . '</option>'; } endforeach; ?></select></td></tr>' +
                    '<tr><th scope="row"><label>Business Unit</label></th><td><input type="text" name="locations[' + locationIndex + '][business_unit]" value="" class="regular-text" /></td></tr>' +
                    '<tr><th scope="row"><label>Business Unit HQ</label></th><td><input type="text" name="locations[' + locationIndex + '][business_unit_hq]" value="" class="regular-text" /></td></tr>' +
                    '<tr><th scope="row"><label>Phone Number</label></th><td><input type="text" name="locations[' + locationIndex + '][phone]" value="" class="regular-text" /></td></tr>' +
                    '<tr><th scope="row"><label>Featured Video URL</label></th><td><input type="text" name="locations[' + locationIndex + '][video]" value="" class="large-text" /></td></tr>' +
                    '<tr><th scope="row"><label>Logo URL</label></th><td><input type="text" name="locations[' + locationIndex + '][logo]" value="" class="large-text" /></td></tr>' +
                    '<tr><th scope="row"><label>"What We Do Here" Header</label></th><td><input type="text" name="locations[' + locationIndex + '][links_header]" value="" class="large-text" /></td></tr>' +
                    '<tr><th scope="row"><label>What We Do Here Links</label></th><td><div class="links-container"></div><button type="button" class="button button-secondary add-link">Add Link</button></td></tr>' +
                    '</table></div>';
                $('#locations-repeater').append(html);
                linkIndexes[locationIndex] = 0;
                locationIndex++;
            });
            
            // Remove location
            $(document).on('click', '.remove-location', function() {
                $(this).closest('.location-item').remove();
            });
            
            // Add link
            $(document).on('click', '.add-link', function() {
                var $locationItem = $(this).closest('.location-item');
                var locationIndex = $locationItem.find('input[name*="[title]"]').attr('name').match(/\[(\d+)\]/)[1];
                if (!linkIndexes[locationIndex]) {
                    linkIndexes[locationIndex] = 0;
                }
                var linkIndex = linkIndexes[locationIndex];
                var html = '<div class="link-item" style="margin-bottom: 10px; padding: 10px; border: 1px solid #ccc; background: white;">' +
                    '<div style="display: flex; gap: 10px; align-items: center;">' +
                    '<input type="text" name="locations[' + locationIndex + '][links][' + linkIndex + '][label]" value="" class="regular-text" style="flex: 1;" required />' +
                    '<input type="text" name="locations[' + locationIndex + '][links][' + linkIndex + '][url]" value="" class="regular-text" style="flex: 1;" required />' +
                    '<button type="button" class="button remove-link" style="background: #dc3232; color: white; border-color: #dc3232;">Remove</button>' +
                    '</div></div>';
                $locationItem.find('.links-container').append(html);
                linkIndexes[locationIndex]++;
            });
            
            // Remove link
            $(document).on('click', '.remove-link', function() {
                $(this).closest('.link-item').remove();
            });
            
            // Find coordinates
            $(document).on('click', '.find-coords', function() {
                var $button = $(this);
                var $locationItem = $button.closest('.location-item');
                var address = $locationItem.find('textarea[name*="[address]"]').val();
                var $result = $locationItem.find('.coords-result');
                var $coordsInput = $locationItem.find('input[name*="[coordinates]"]');
                
                if (!address) {
                    alert('Please enter an address first');
                    return;
                }
                
                $button.prop('disabled', true).text('Finding...');
                $result.hide();
                
                var geocodeUrl = 'https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(address);
                
                $.ajax({
                    url: geocodeUrl,
                    type: 'GET',
                    dataType: 'json',
                    headers: {
                        'User-Agent': 'AC-Immersive-Map-WordPress-Plugin/1.0'
                    },
                    success: function(data) {
                        if (data && data.length > 0) {
                            var lat = parseFloat(data[0].lat);
                            var lon = parseFloat(data[0].lon);
                            
                            // Validate coordinates are valid numbers
                            if (isNaN(lat) || isNaN(lon)) {
                                $result.html('<strong>Error:</strong> Invalid coordinates returned from geocoding service.').show();
                                return;
                            }
                            
                            // Validate lat/lon ranges
                            if (lat < -90 || lat > 90 || lon < -180 || lon > 180) {
                                $result.html('<strong>Error:</strong> Coordinates out of valid range.').show();
                                return;
                            }
                            
                            // Format coordinates as "lat, lon" (latitude first, then longitude)
                            var coords = lat.toFixed(6) + ', ' + lon.toFixed(6);
                            $coordsInput.val(coords);
                            $result.html('<strong>✓ Coordinates found:</strong> ' + coords + '<br><small style="color: #666;">' + data[0].display_name + '</small>').css('color', '#00a32a').show();
                        } else {
                            $result.html('<strong>Error:</strong> Could not find coordinates for this address. Please try a more specific address or enter coordinates manually.').show();
                        }
                    },
                    error: function() {
                        $result.html('<strong>Error:</strong> Could not connect to geocoding service.').show();
                    },
                    complete: function() {
                        $button.prop('disabled', false).text('Find Coordinates from Address');
                    }
                });
            });
            
            // Geocode imported locations after JSON import
            $(document).on('click', '#geocode-imported', function() {
                var $button = $(this);
                var $status = $('#import-status');
                
                // Find all location items without coordinates that were just imported
                // We'll check the last N items where N = lastImportedCount
                var $allLocationItems = $('.location-item');
                var $locationItems = $allLocationItems.slice(-lastImportedCount).filter(function() {
                    var $item = $(this);
                    var coords = $item.find('input[name*="[coordinates]"]').val().trim();
                    var address = $item.find('textarea[name*="[address]"]').val().trim();
                    return (!coords || coords === '') && address !== '';
                });
                
                if ($locationItems.length === 0) {
                    $status.html('<span style="color: #666;">All imported locations already have coordinates or are missing addresses.</span>');
                    return;
                }
                
                $button.prop('disabled', true).text('Finding Coordinates...');
                $status.html('<span style="color: #666;">Finding coordinates for ' + $locationItems.length + ' location(s)...</span>');
                
                var total = $locationItems.length;
                var completed = 0;
                var failed = 0;
                var delay = 0;
                
                $locationItems.each(function(index) {
                    var $item = $(this);
                    var address = $item.find('textarea[name*="[address]"]').val().trim();
                    var $coordsInput = $item.find('input[name*="[coordinates]"]');
                    var $result = $item.find('.coords-result');
                    
                    setTimeout(function() {
                        var geocodeUrl = 'https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(address);
                        
                        $.ajax({
                            url: geocodeUrl,
                            type: 'GET',
                            dataType: 'json',
                            headers: {
                                'User-Agent': 'AC-Immersive-Map-WordPress-Plugin/1.0'
                            },
                            success: function(data) {
                                if (data && data.length > 0) {
                                    var lat = parseFloat(data[0].lat);
                                    var lon = parseFloat(data[0].lon);
                                    
                                    // Validate coordinates
                                    if (!isNaN(lat) && !isNaN(lon) && lat >= -90 && lat <= 90 && lon >= -180 && lon <= 180) {
                                        var coords = lat.toFixed(6) + ', ' + lon.toFixed(6);
                                        $coordsInput.val(coords);
                                        $result.html('<small style="color: #00a32a;">✓ Found: ' + coords + '</small>').show();
                                        completed++;
                                    } else {
                                        $result.html('<small style="color: #d63638;">✗ Invalid coordinates</small>').show();
                                        failed++;
                                    }
                                } else {
                                    $result.html('<small style="color: #d63638;">✗ Not found</small>').show();
                                    failed++;
                                }
                                
                                // Check if done
                                if (completed + failed === total) {
                                    $button.prop('disabled', false).text('Get All Coordinates for Imported Locations');
                                    if (completed > 0) {
                                        $status.html('<span style="color: #00a32a;">✓ Completed! Found coordinates for ' + completed + ' location(s). ' + (failed > 0 ? failed + ' failed.' : '') + '</span>');
                                    } else {
                                        $status.html('<span style="color: #d63638;">✗ Could not find coordinates for any locations. Please check addresses or enter coordinates manually.</span>');
                                    }
                                }
                            },
                            error: function() {
                                $result.html('<small style="color: #d63638;">✗ Error</small>').show();
                                failed++;
                                
                                // Check if done
                                if (completed + failed === total) {
                                    $button.prop('disabled', false).text('Get All Coordinates for Imported Locations');
                                    if (completed > 0) {
                                        $status.html('<span style="color: #00a32a;">✓ Completed! Found coordinates for ' + completed + ' location(s). ' + (failed > 0 ? failed + ' failed.' : '') + '</span>');
                                    } else {
                                        $status.html('<span style="color: #d63638;">✗ Could not find coordinates for any locations. Please check addresses or enter coordinates manually.</span>');
                                    }
                                }
                            }
                        });
                    }, delay);
                    
                    delay += 1000; // 1 second delay between requests to respect rate limits
                });
            });
            
            // Find all coordinates functionality
            $('#find-all-coords').on('click', function() {
                var $button = $(this);
                var $status = $('#find-all-status');
                var $progress = $('#find-all-progress');
                var $progressBar = $('#find-all-progress-bar');
                var $progressText = $('#find-all-progress-text');
                
                // Find all location items without coordinates
                var $locationItems = $('.location-item').filter(function() {
                    var $item = $(this);
                    var coords = $item.find('input[name*="[coordinates]"]').val().trim();
                    var address = $item.find('textarea[name*="[address]"]').val().trim();
                    return (!coords || coords === '') && address !== '';
                });
                
                if ($locationItems.length === 0) {
                    $status.html('<span style="color: #666;">All locations already have coordinates or are missing addresses.</span>');
                    return;
                }
                
                $button.prop('disabled', true).text('Finding Coordinates...');
                $status.html('<span style="color: #666;">Finding coordinates for ' + $locationItems.length + ' location(s)...</span>');
                $progress.show();
                
                var total = $locationItems.length;
                var completed = 0;
                var failed = 0;
                var delay = 0; // Delay between requests to respect rate limits
                
                $locationItems.each(function(index) {
                    var $item = $(this);
                    var address = $item.find('textarea[name*="[address]"]').val().trim();
                    var $coordsInput = $item.find('input[name*="[coordinates]"]');
                    var $result = $item.find('.coords-result');
                    
                    setTimeout(function() {
                        var geocodeUrl = 'https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(address);
                        
                        $.ajax({
                            url: geocodeUrl,
                            type: 'GET',
                            dataType: 'json',
                            headers: {
                                'User-Agent': 'AC-Immersive-Map-WordPress-Plugin/1.0'
                            },
                            success: function(data) {
                                if (data && data.length > 0) {
                                    var lat = parseFloat(data[0].lat);
                                    var lon = parseFloat(data[0].lon);
                                    
                                    // Validate coordinates
                                    if (!isNaN(lat) && !isNaN(lon) && lat >= -90 && lat <= 90 && lon >= -180 && lon <= 180) {
                                        var coords = lat.toFixed(6) + ', ' + lon.toFixed(6);
                                        $coordsInput.val(coords);
                                        $result.html('<small style="color: #00a32a;">✓ Found: ' + coords + '</small>').show();
                                        completed++;
                                    } else {
                                        $result.html('<small style="color: #d63638;">✗ Invalid coordinates</small>').show();
                                        failed++;
                                    }
                                } else {
                                    $result.html('<small style="color: #d63638;">✗ Not found</small>').show();
                                    failed++;
                                }
                                
                                // Update progress
                                var progress = ((completed + failed) / total) * 100;
                                $progressBar.css('width', progress + '%');
                                $progressText.text('Completed: ' + (completed + failed) + ' / ' + total + ' (Found: ' + completed + ', Failed: ' + failed + ')');
                                
                                // Check if done
                                if (completed + failed === total) {
                                    $button.prop('disabled', false).text('Find All Coordinates');
                                    if (completed > 0) {
                                        $status.html('<span style="color: #00a32a;">✓ Completed! Found coordinates for ' + completed + ' location(s). ' + (failed > 0 ? failed + ' failed.' : '') + '</span>');
                                    } else {
                                        $status.html('<span style="color: #d63638;">✗ Could not find coordinates for any locations. Please check addresses or enter coordinates manually.</span>');
                                    }
                                }
                            },
                            error: function() {
                                $result.html('<small style="color: #d63638;">✗ Error</small>').show();
                                failed++;
                                
                                // Update progress
                                var progress = ((completed + failed) / total) * 100;
                                $progressBar.css('width', progress + '%');
                                $progressText.text('Completed: ' + (completed + failed) + ' / ' + total + ' (Found: ' + completed + ', Failed: ' + failed + ')');
                                
                                // Check if done
                                if (completed + failed === total) {
                                    $button.prop('disabled', false).text('Find All Coordinates');
                                    if (completed > 0) {
                                        $status.html('<span style="color: #00a32a;">✓ Completed! Found coordinates for ' + completed + ' location(s). ' + (failed > 0 ? failed + ' failed.' : '') + '</span>');
                                    } else {
                                        $status.html('<span style="color: #d63638;">✗ Could not find coordinates for any locations. Please check addresses or enter coordinates manually.</span>');
                                    }
                                }
                            }
                        });
                    }, delay);
                    
                    delay += 1000; // 1 second delay between requests to respect rate limits
                });
            });
        });
        </script>
        
        <style>
        .tab-content {
            margin-top: 20px;
        }
        .color-text {
            margin-left: 10px;
            width: 100px;
        }
        .sales-manager-app {
            margin-top: 15px;
            padding: 20px;
        }
        .sales-manager-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 15px;
        }
        .sales-manager-count {
            color: #666;
            font-size: 13px;
        }
        .sales-manager-list {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .sales-manager-card {
            border: 1px solid #d2d2d7;
            border-radius: 8px;
            padding: 20px;
            background: #fff;
        }
        .sales-manager-card__header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
        }
        .sales-manager-card__title {
            margin: 0;
            font-size: 18px;
            font-weight: 600;
        }
        .sales-manager-card__body {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px 24px;
        }
        .sales-manager-import {
            margin-top: 20px;
            border: 1px dashed #ccd0d4;
            background: #f9fbff;
        }
        .sales-manager-import__example {
            background: #1e1e1e;
            color: #f5f5f5;
            padding: 12px;
            border-radius: 4px;
            font-size: 12px;
            overflow-x: auto;
            margin: 10px 0 15px;
        }
        .sales-manager-import__actions {
            margin-top: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .sales-manager-import__status {
            margin-top: 8px;
            font-size: 13px;
        }
        .sales-manager-import__status.is-error {
            color: #c00;
        }
        .sales-manager-import__status.is-success {
            color: #008000;
        }
        .sales-manager-field label {
            display: block;
            font-weight: 600;
            margin-bottom: 4px;
        }
        .sales-manager-multiselect {
            min-height: 120px;
        }
        .sales-manager-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 8px;
        }
        .sales-manager-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f1f1f1;
            border-radius: 999px;
            padding: 4px 10px;
            font-size: 12px;
        }
        .sales-manager-chip button {
            background: none;
            border: none;
            color: #6c6c6c;
            cursor: pointer;
            padding: 0;
            line-height: 1;
        }
        .sales-manager-actions {
            margin-top: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .sales-manager-country-input {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .sales-manager-country-input input {
            flex: 1;
        }
        @media (max-width: 640px) {
            .sales-manager-card__body {
                grid-template-columns: 1fr;
            }
        }
        </style>
        <?php
    }
}

// Initialize admin settings
new AC_Immersive_Map_Admin();
