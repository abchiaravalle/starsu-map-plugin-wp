<?php
/**
 * ACF Fields Registration for AC Immersive Map
 * 
 * @package AC_Immersive_Map
 * @version 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register ACF options page for locations
 */
function ac_immersive_map_register_options_page() {
    // Check if ACF is installed and active
    if (!function_exists('acf_add_options_page')) {
        return;
    }
    
    // Register ACF options page for locations
    acf_add_options_page(array(
        'page_title' => 'Map Locations',
        'menu_title' => 'Map Locations',
        'menu_slug' => 'ac-immersive-map-locations-acf',
        'capability' => 'manage_options',
        'parent_slug' => 'ac-immersive-map',
        'redirect' => false,
    ));
}

/**
 * Register ACF field groups for locations (repeater)
 */
function ac_immersive_map_register_acf_fields() {
    if (!function_exists('acf_add_local_field_group')) {
        return;
    }
    
    // Get categories for select field
    $category_choices = ac_immersive_map_get_category_choices();
    
    acf_add_local_field_group(array(
        'key' => 'group_ac_immersive_map_locations',
        'title' => 'Map Locations',
        'fields' => array(
            array(
                'key' => 'field_locations_repeater',
                'label' => 'Locations',
                'name' => 'ac_immersive_map_locations',
                'type' => 'repeater',
                'instructions' => 'Add and manage map locations',
                'required' => 0,
                'conditional_logic' => 0,
                'wrapper' => array(
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ),
                'collapsed' => 'field_location_title',
                'min' => 0,
                'max' => 0,
                'layout' => 'block',
                'button_label' => 'Add Location',
                'sub_fields' => array(
                    array(
                        'key' => 'field_location_title',
                        'label' => 'Title',
                        'name' => 'title',
                        'type' => 'text',
                        'instructions' => 'Location title or heading',
                        'required' => 1,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_title_override',
                        'label' => 'Title Override',
                        'name' => 'title_override',
                        'type' => 'text',
                        'instructions' => 'Override the display title (defaults to title above if empty)',
                        'required' => 0,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_address',
                        'label' => 'Address',
                        'name' => 'address',
                        'type' => 'textarea',
                        'instructions' => 'Full address for the location',
                        'required' => 1,
                        'rows' => 3,
                    ),
                    array(
                        'key' => 'field_location_coordinates',
                        'label' => 'Coordinates',
                        'name' => 'coordinates',
                        'type' => 'text',
                        'instructions' => 'Enter coordinates as "latitude, longitude"',
                        'required' => 1,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_category',
                        'label' => 'Category',
                        'name' => 'category',
                        'type' => 'select',
                        'instructions' => 'Select the business category for this location',
                        'choices' => $category_choices,
                        'default_value' => '',
                        'allow_null' => 1,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_business_unit',
                        'label' => 'Business Unit',
                        'name' => 'business_unit',
                        'type' => 'text',
                        'instructions' => 'Business unit abbreviation (e.g., TRP, A&I)',
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_business_unit_hq',
                        'label' => 'Business Unit HQ',
                        'name' => 'business_unit_hq',
                        'type' => 'text',
                        'instructions' => 'Business unit headquarters label (e.g., TRP AMEA, A&I EMEA)',
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_phone',
                        'label' => 'Phone Number',
                        'name' => 'phone',
                        'type' => 'text',
                        'instructions' => 'Phone number for this location',
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_email',
                        'label' => 'Email',
                        'name' => 'email',
                        'type' => 'email',
                        'instructions' => 'Email address for this facility',
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_capabilities',
                        'label' => 'Facility Capabilities',
                        'name' => 'capabilities',
                        'type' => 'textarea',
                        'instructions' => 'Enter one capability per line',
                        'rows' => 3,
                    ),
                    array(
                        'key' => 'field_location_video',
                        'label' => 'Featured Video URL',
                        'name' => 'video',
                        'type' => 'url',
                        'instructions' => 'Optional video URL for location preview (Cloudflare Stream or other iframe-compatible URL)',
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_logo',
                        'label' => 'Logo URL',
                        'name' => 'logo',
                        'type' => 'image',
                        'instructions' => 'Optional logo image for partner locations',
                        'return_format' => 'url',
                        'preview_size' => 'medium',
                        'library' => 'all',
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_links_header',
                        'label' => '"What We Do Here" Header',
                        'name' => 'links_header',
                        'type' => 'text',
                        'instructions' => 'Override the default header text',
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_location_links',
                        'label' => 'What We Do Here Links',
                        'name' => 'links',
                        'type' => 'repeater',
                        'instructions' => 'Add links that appear in the "What we do here" section',
                        'min' => 0,
                        'max' => 0,
                        'layout' => 'table',
                        'button_label' => 'Add Link',
                        'sub_fields' => array(
                            array(
                                'key' => 'field_link_label',
                                'label' => 'Label',
                                'name' => 'label',
                                'type' => 'text',
                                'required' => 1,
                            ),
                            array(
                                'key' => 'field_link_url',
                                'label' => 'URL',
                                'name' => 'url',
                                'type' => 'url',
                                'required' => 1,
                            ),
                        ),
                    ),
                ),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'options_page',
                    'operator' => '==',
                    'value' => 'ac-immersive-map-locations-acf',
                ),
            ),
        ),
        'menu_order' => 0,
        'position' => 'normal',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'hide_on_screen' => '',
        'active' => true,
        'description' => 'Manage map locations using ACF repeater fields',
    ));
}

/**
 * Get category choices for ACF field
 */
function ac_immersive_map_get_category_choices() {
    $categories = get_option('ac_immersive_map_categories', array());
    
    $choices = array();
    foreach ($categories as $category) {
        if (isset($category['name']) && !empty($category['name'])) {
            $name = $category['name'];
            $choices[$name] = $name;
        }
    }
    
    return $choices;
}

/**
 * Register ACF field groups for sales managers (repeater)
 */
function ac_immersive_map_register_sales_manager_fields() {
    if (!function_exists('acf_add_local_field_group')) {
        return;
    }
    
    acf_add_local_field_group(array(
        'key' => 'group_ac_immersive_map_sales_managers',
        'title' => 'Sales Managers',
        'fields' => array(
            array(
                'key' => 'field_sales_managers_repeater',
                'label' => 'Sales Managers',
                'name' => 'ac_immersive_map_sales_managers',
                'type' => 'repeater',
                'instructions' => 'Add and manage sales managers for regions',
                'required' => 0,
                'conditional_logic' => 0,
                'wrapper' => array(
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ),
                'collapsed' => 'field_sales_manager_name',
                'min' => 0,
                'max' => 0,
                'layout' => 'block',
                'button_label' => 'Add Sales Manager',
                'sub_fields' => array(
                    array(
                        'key' => 'field_sales_manager_name',
                        'label' => 'Name',
                        'name' => 'name',
                        'type' => 'text',
                        'instructions' => 'Full name of the sales manager',
                        'required' => 1,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_sales_manager_title',
                        'label' => 'Title',
                        'name' => 'title',
                        'type' => 'text',
                        'instructions' => 'Job title (e.g., Area Sales Manager, Application Engineer Mgr.)',
                        'required' => 0,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_sales_manager_email',
                        'label' => 'Email',
                        'name' => 'email',
                        'type' => 'email',
                        'instructions' => 'Email address',
                        'required' => 1,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_sales_manager_phone',
                        'label' => 'Phone',
                        'name' => 'phone',
                        'type' => 'text',
                        'instructions' => 'Phone number (e.g., (248) 804-7257)',
                        'required' => 0,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_sales_manager_photo',
                        'label' => 'Photo',
                        'name' => 'photo',
                        'type' => 'image',
                        'instructions' => 'Headshot photo of the sales manager',
                        'required' => 0,
                        'return_format' => 'url',
                        'preview_size' => 'medium',
                        'library' => 'all',
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                    array(
                        'key' => 'field_sales_manager_regions',
                        'label' => 'Regions Covered',
                        'name' => 'regions',
                        'type' => 'textarea',
                        'instructions' => 'Enter regions covered (states, countries, etc.). Use comma-separated format. Examples: "AK, AZ, CA, HI" or "MI" or "USA, Canada"',
                        'required' => 1,
                        'rows' => 3,
                        'wrapper' => array(
                            'width' => '50',
                        ),
                    ),
                ),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'options_page',
                    'operator' => '==',
                    'value' => 'ac-immersive-map',
                ),
            ),
        ),
        'menu_order' => 0,
        'position' => 'normal',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'hide_on_screen' => '',
        'active' => true,
        'description' => 'Manage sales managers and their regional coverage',
    ));
}

// Register ACF options page and fields on acf/init
// ACF will handle the menu registration automatically
add_action('acf/init', 'ac_immersive_map_register_options_page');
add_action('acf/init', 'ac_immersive_map_register_acf_fields');
add_action('acf/init', 'ac_immersive_map_register_sales_manager_fields');
