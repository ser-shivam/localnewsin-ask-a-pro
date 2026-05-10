<?php
/**
 * Plugin activator class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plugin activator
 */
class AAP_Activator {
    
    /**
     * Activate plugin
     */
    public static function activate() {
        // Create database tables
        $database = AAP_Database::get_instance();
        $database->create_tables();
        
        // Add custom user role
        require_once AAP_PLUGIN_DIR . 'includes/class-user-roles.php';
        AAP_User_Roles::add_role();
        
        // Update existing role to ensure it has all capabilities
        $role = get_role(AAP_User_Roles::ROLE_NAME);
        if ($role) {
            $role->add_cap('upload_files');
        }
        
        // Set default options
        self::set_default_options();
        
        // Flush rewrite rules
        flush_rewrite_rules();
        
        // Update version to trigger migrations
        update_option('aap_db_version', AAP_VERSION);
    }
    
    /**
     * Check and run migrations on plugin load
     */
    public static function maybe_upgrade() {
        $db_version = get_option('aap_db_version', '0');
        
        // Force upgrade if version is less than current or if we detect missing columns
        if (version_compare($db_version, AAP_VERSION, '<') || self::needs_database_upgrade()) {
            // Run database migrations
            $database = AAP_Database::get_instance();
            $database->create_tables();
            
            update_option('aap_db_version', AAP_VERSION);
        }
    }
    
    /**
     * Check if database needs upgrade
     */
    private static function needs_database_upgrade() {
        global $wpdb;
        
        // Check if banners table has place_id column
        $banners_table = $wpdb->prefix . 'ask_a_pro_banners';
        $column_exists = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM INFORMATION_SCHEMA.COLUMNS 
            WHERE TABLE_SCHEMA = %s 
            AND TABLE_NAME = %s 
            AND COLUMN_NAME = 'place_id'",
            DB_NAME,
            $banners_table
        ));
        
        return empty($column_exists);
    }
    
    /**
     * Set default plugin options
     */
    private static function set_default_options() {
        $defaults = array(
            'aap_stripe_publishable_key' => '',
            'aap_stripe_secret_key' => '',
            'aap_stripe_webhook_secret' => '',
            'aap_local_dominator_api_key' => '',
            'aap_local_dominator_api_url' => 'https://app.localdominator.co/api',
            'aap_dashboard_page_id' => 0,
            'aap_dashboard_header_color' => '#dc3545',
            'aap_dashboard_button_color' => '#dc3545',
            'aap_dashboard_button_text_color' => '#ffffff',
            'aap_dashboard_selected_menu_color' => '#dc3545',
            'aap_auto_delete_user_data' => 0,
            'aap_enable_logging' => 0,
            'aap_available_cities' => array('Minneapolis', 'St. Paul', 'Duluth'),
            // Default plans
            'aap_plan_silver' => array(
                'name' => 'Ask A Pro - Basic FAQ Silver Plan',
                'price' => 100.00,
                'features' => array('faq'),
                'description' => 'Basic plan with FAQ option to respond to users online'
            ),
            'aap_plan_gold' => array(
                'name' => 'Ask A Pro + Automation Gold Plan',
                'price' => 200.00,
                'features' => array('faq', 'automation'),
                'description' => 'Upgraded plan with blog plugin built into profile to write blog posts automatically'
            ),
            'aap_plan_platinum' => array(
                'name' => 'Ask A Pro + Visibility + Automation Platinum Plan',
                'price' => 300.00,
                'features' => array('faq', 'automation', 'visibility'),
                'description' => 'Best plan with blog plugin and Local Visibility plugin built into profile'
            ),
        );
        
        foreach ($defaults as $key => $value) {
            if (get_option($key) === false) {
                add_option($key, $value);
            }
        }
    }
}
