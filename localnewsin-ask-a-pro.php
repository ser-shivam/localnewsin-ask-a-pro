<?php
/**
 * Plugin Name: LocalNewsIn Ask A Pro
 * Plugin URI: https://ipsittechnologies.com/
 * Description: LocalNewsIn Custom functionality
 * Version: 1.0.0
 * Author: Shivam Sharma
 * Author URI: https://ipsittechnologies.com/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: localnewsin-ask-a-pro
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.4
 * Requires PHP: 7.4
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('AAP_VERSION', '1.0.0');
define('AAP_PLUGIN_FILE', __FILE__);
define('AAP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('AAP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('AAP_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class
 */
class LocalNewsIn_Ask_A_Pro {
    
    /**
     * Single instance of the class
     */
    private static $instance = null;
    
    /**
     * Get instance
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
        $this->init();
    }
    
    /**
     * Initialize plugin
     */
    private function init() {
        // Load dependencies
        $this->load_dependencies();
        
        // Initialize components
        $this->init_components();
        
        // Register hooks
        $this->register_hooks();
    }
    
    /**
     * Load plugin dependencies
     */
    private function load_dependencies() {
        // Core classes
        require_once AAP_PLUGIN_DIR . 'includes/class-database.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-aap-logger.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-activator.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-deactivator.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-user-roles.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-subscription-manager.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-stripe-handler.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-transaction-manager.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-faq-manager.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-banner-manager.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-business-info-handler.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-local-dominator-api.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-automation-trigger.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-stripe-webhook.php';
        require_once AAP_PLUGIN_DIR . 'includes/class-user-cleanup.php';
        
        // Integration classes
        require_once AAP_PLUGIN_DIR . 'includes/integrations/class-visibility-integration.php';
        require_once AAP_PLUGIN_DIR . 'includes/integrations/class-automation-integration.php';
        
        // Banner admin class is needed on public side for banner management
        require_once AAP_PLUGIN_DIR . 'includes/admin/class-banner-admin.php';
        
        // Admin classes
        if (is_admin()) {
            require_once AAP_PLUGIN_DIR . 'includes/admin/class-admin.php';
            require_once AAP_PLUGIN_DIR . 'includes/admin/class-dashboard.php';
            require_once AAP_PLUGIN_DIR . 'includes/admin/class-subscription-admin.php';
            require_once AAP_PLUGIN_DIR . 'includes/admin/class-faq-admin.php';
            require_once AAP_PLUGIN_DIR . 'includes/admin/class-reports-admin.php';
            require_once AAP_PLUGIN_DIR . 'includes/admin/class-business-info-admin.php';
        }
        
        // Public classes
        require_once AAP_PLUGIN_DIR . 'public/class-signup-handler.php';
        require_once AAP_PLUGIN_DIR . 'public/class-user-dashboard.php';
        require_once AAP_PLUGIN_DIR . 'public/shortcodes/class-signup-shortcode.php';
        require_once AAP_PLUGIN_DIR . 'public/shortcodes/class-faq-display-shortcode.php';
        require_once AAP_PLUGIN_DIR . 'public/shortcodes/class-banner-shortcode.php';
        require_once AAP_PLUGIN_DIR . 'public/shortcodes/class-banner-rental-shortcode.php';
    }
    
    /**
     * Initialize components
     */
    private function init_components() {
        // Initialize database
        AAP_Database::get_instance();
        
        // Initialize user roles
        AAP_User_Roles::init();
        
        // Initialize user cleanup handler
        AAP_User_Cleanup::init();
        
        // Initialize admin
        if (is_admin()) {
            AAP_Admin::get_instance();
        }
        
        // Initialize public handlers
        new AAP_Signup_Handler();
        new AAP_User_Dashboard();
        
        // Initialize shortcodes
        new AAP_Signup_Shortcode();
        new AAP_FAQ_Display_Shortcode();
        new AAP_Banner_Shortcode();
        new AAP_Banner_Rental_Shortcode();
        
        // Initialize automation trigger
        new AAP_Automation_Trigger();
        
        // Initialize Stripe webhook
        new AAP_Stripe_Webhook();
    }
    
    /**
     * Register WordPress hooks
     */
    private function register_hooks() {
        // Activation hook
        register_activation_hook(__FILE__, array('AAP_Activator', 'activate'));
        
        // Deactivation hook
        register_deactivation_hook(__FILE__, array('AAP_Deactivator', 'deactivate'));
        
        // Load textdomain
        add_action('plugins_loaded', array($this, 'load_textdomain'));
        
        // Check for database upgrades
        add_action('plugins_loaded', array('AAP_Activator', 'maybe_upgrade'));
    }
    
    /**
     * Load plugin textdomain
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'localnewsin-ask-a-pro',
            false,
            dirname(plugin_basename(__FILE__)) . '/languages'
        );
    }
}

/**
 * Initialize the plugin
 */
function aap_init() {
    return LocalNewsIn_Ask_A_Pro::get_instance();
}

// Start the plugin
aap_init();
