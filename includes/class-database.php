<?php
/**
 * Database management class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Database operations
 */
class AAP_Database {
    
    /**
     * Single instance
     */
    private static $instance = null;
    
    /**
     * WordPress database instance
     */
    private $wpdb;
    
    /**
     * Table names
     */
    private $subscribers_table;
    private $subscriptions_table;
    private $faqs_table;
    private $banners_table;
    private $reports_table;
    private $business_info_table;
    private $advertisement_places_table;
    private $ad_place_pricing_table;
    private $transactions_table;
    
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
        global $wpdb;
        $this->wpdb = $wpdb;
        
        $this->subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        $this->subscriptions_table = $wpdb->prefix . 'ask_a_pro_subscriptions';
        $this->faqs_table = $wpdb->prefix . 'ask_a_pro_faqs';
        $this->banners_table = $wpdb->prefix . 'ask_a_pro_banners';
        $this->reports_table = $wpdb->prefix . 'ask_a_pro_reports';
        $this->business_info_table = $wpdb->prefix . 'ask_a_pro_business_info';
        $this->advertisement_places_table = $wpdb->prefix . 'ask_a_pro_advertisement_places';
        $this->ad_place_pricing_table = $wpdb->prefix . 'ask_a_pro_ad_place_pricing';
        $this->transactions_table = $wpdb->prefix . 'ask_a_pro_transactions';
    }
    
    /**
     * Create all database tables
     */
    public function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // Subscribers table
        $sql_subscribers = "CREATE TABLE IF NOT EXISTS {$this->subscribers_table} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            email varchar(255) NOT NULL,
            first_name varchar(100),
            last_name varchar(100),
            phone varchar(20),
            status varchar(20) DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_id (user_id),
            KEY email (email),
            KEY status (status)
        ) $charset_collate;";
        
        dbDelta($sql_subscribers);
        
        // Subscriptions table
        $sql_subscriptions = "CREATE TABLE IF NOT EXISTS {$this->subscriptions_table} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            subscriber_id bigint(20) UNSIGNED NOT NULL,
            plan_type varchar(50) NOT NULL,
            stripe_subscription_id varchar(255),
            stripe_customer_id varchar(255),
            status varchar(20) DEFAULT 'active',
            amount decimal(10,2) NOT NULL,
            billing_cycle varchar(20) DEFAULT 'monthly',
            started_at datetime DEFAULT CURRENT_TIMESTAMP,
            expires_at datetime,
            cancelled_at datetime NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY subscriber_id (subscriber_id),
            KEY stripe_subscription_id (stripe_subscription_id),
            KEY status (status)
        ) $charset_collate;";
        
        dbDelta($sql_subscriptions);
        
        // FAQs table
        $sql_faqs = "CREATE TABLE IF NOT EXISTS {$this->faqs_table} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            subscriber_id bigint(20) UNSIGNED NOT NULL,
            question text NOT NULL,
            answer longtext,
            order_index int(11) DEFAULT 0,
            status varchar(20) DEFAULT 'published',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY subscriber_id (subscriber_id),
            KEY status (status),
            KEY order_index (order_index)
        ) $charset_collate;";
        
        dbDelta($sql_faqs);
        
        // Banners table
        $sql_banners = "CREATE TABLE IF NOT EXISTS {$this->banners_table} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            subscriber_id bigint(20) UNSIGNED NOT NULL,
            place_id bigint(20) UNSIGNED NULL,
            banner_type varchar(50) NULL,
            banner_position varchar(50),
            city varchar(100),
            image_url text,
            image_id bigint(20) UNSIGNED,
            link_url text,
            title varchar(255),
            stripe_subscription_id varchar(255),
            payment_intent_id varchar(255),
            status varchar(20) DEFAULT 'active',
            amount decimal(10,2) DEFAULT 0,
            booking_start_date date,
            booking_end_date date,
            started_at datetime DEFAULT CURRENT_TIMESTAMP,
            expires_at datetime,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY subscriber_id (subscriber_id),
            KEY place_id (place_id),
            KEY banner_type (banner_type),
            KEY banner_position (banner_position),
            KEY city (city),
            KEY status (status),
            KEY booking_start_date (booking_start_date),
            KEY booking_end_date (booking_end_date)
        ) $charset_collate;";
        
        dbDelta($sql_banners);
        
        // Reports table
        $sql_reports = "CREATE TABLE IF NOT EXISTS {$this->reports_table} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            subscriber_id bigint(20) UNSIGNED NOT NULL,
            keyword varchar(255) NOT NULL,
            report_data longtext,
            report_date date NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY subscriber_id (subscriber_id),
            KEY keyword (keyword),
            KEY report_date (report_date)
        ) $charset_collate;";
        
        dbDelta($sql_reports);
        
        // Business info table
        $sql_business_info = "CREATE TABLE IF NOT EXISTS {$this->business_info_table} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            subscriber_id bigint(20) UNSIGNED NOT NULL,
            business_name varchar(255) NOT NULL,
            business_address text,
            business_city varchar(100),
            business_state varchar(50),
            business_zip varchar(20),
            business_phone varchar(20),
            website_url text,
            gmb_url text,
            keywords text,
            latitude decimal(10,8),
            longitude decimal(11,8),
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY subscriber_id (subscriber_id)
        ) $charset_collate;";
        
        dbDelta($sql_business_info);
        
        // Create advertisement places tables
        $this->create_ad_tables();
        
        // Add place_id column to banners table if it doesn't exist
        $this->migrate_banners_table();
    }
    
    /**
     * Create advertisement places tables
     */
    private function create_ad_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // Advertisement places table
        $sql_places = "CREATE TABLE IF NOT EXISTS {$this->advertisement_places_table} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            position varchar(100) NOT NULL,
            banner_type varchar(50) NOT NULL,
            default_price decimal(10,2) NOT NULL,
            description text,
            status varchar(20) DEFAULT 'active',
            display_order int(11) DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY banner_type (banner_type),
            KEY display_order (display_order)
        ) $charset_collate;";
        
        dbDelta($sql_places);
        
        // Advertisement place pricing table
        $sql_pricing = "CREATE TABLE IF NOT EXISTS {$this->ad_place_pricing_table} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            place_id bigint(20) UNSIGNED NOT NULL,
            city varchar(100) NOT NULL,
            price decimal(10,2) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY place_city (place_id, city),
            KEY city (city),
            KEY place_id (place_id)
        ) $charset_collate;";
        
        dbDelta($sql_pricing);
        
        // Transactions table
        $sql_transactions = "CREATE TABLE IF NOT EXISTS {$this->transactions_table} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            subscriber_id bigint(20) UNSIGNED NOT NULL,
            transaction_type varchar(50) NOT NULL,
            transaction_id varchar(255),
            stripe_payment_intent_id varchar(255),
            stripe_invoice_id varchar(255),
            subscription_id bigint(20) UNSIGNED NULL,
            banner_id bigint(20) UNSIGNED NULL,
            plan_type varchar(50) NULL,
            description text,
            amount decimal(10,2) NOT NULL,
            status varchar(20) DEFAULT 'completed',
            payment_method varchar(50) DEFAULT 'stripe',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY subscriber_id (subscriber_id),
            KEY transaction_type (transaction_type),
            KEY transaction_id (transaction_id),
            KEY stripe_payment_intent_id (stripe_payment_intent_id),
            KEY stripe_invoice_id (stripe_invoice_id),
            KEY subscription_id (subscription_id),
            KEY banner_id (banner_id),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        dbDelta($sql_transactions);
        
        // Create default places if none exist
        $existing_places = $wpdb->get_var("SELECT COUNT(*) FROM {$this->advertisement_places_table}");
        if ($existing_places == 0) {
            $this->create_default_places();
        }
    }
    
    /**
     * Create default advertisement places
     */
    private function create_default_places() {
        global $wpdb;
        
        $default_places = array(
            array(
                'name' => 'Top Banner',
                'position' => 'top',
                'banner_type' => 'top',
                'default_price' => 200.00,
                'description' => 'Top banner advertisement spot',
                'status' => 'active',
                'display_order' => 1
            ),
            array(
                'name' => 'Right Side Banner Spot 1',
                'position' => 'right',
                'banner_type' => 'right',
                'default_price' => 100.00,
                'description' => 'Right side banner spot 1',
                'status' => 'active',
                'display_order' => 2
            ),
            array(
                'name' => 'Right Side Banner Spot 2',
                'position' => 'right',
                'banner_type' => 'right',
                'default_price' => 100.00,
                'description' => 'Right side banner spot 2',
                'status' => 'active',
                'display_order' => 3
            ),
            array(
                'name' => 'Right Side Banner Spot 3',
                'position' => 'right',
                'banner_type' => 'right',
                'default_price' => 100.00,
                'description' => 'Right side banner spot 3',
                'status' => 'active',
                'display_order' => 4
            )
        );
        
        foreach ($default_places as $place) {
            $wpdb->insert(
                $this->advertisement_places_table,
                $place,
                array('%s', '%s', '%s', '%f', '%s', '%s', '%d')
            );
        }
    }
    
    /**
     * Migrate banners table to add place_id column and fix schema
     */
    private function migrate_banners_table() {
        global $wpdb;
        
        // Check if place_id column exists
        $column_exists = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM INFORMATION_SCHEMA.COLUMNS 
            WHERE TABLE_SCHEMA = %s 
            AND TABLE_NAME = %s 
            AND COLUMN_NAME = 'place_id'",
            DB_NAME,
            $this->banners_table
        ));
        
        if (empty($column_exists)) {
            // Add place_id column
            $wpdb->query("ALTER TABLE {$this->banners_table} 
                ADD COLUMN place_id bigint(20) UNSIGNED NULL AFTER subscriber_id,
                ADD KEY place_id (place_id)");
            
            // Migrate existing banners to default places
            $this->migrate_existing_banners();
        }
        
        // Make banner_type nullable (for place_id based banners)
        $wpdb->query("ALTER TABLE {$this->banners_table} MODIFY COLUMN banner_type varchar(50) NULL");
        
        // Make amount have default value
        $wpdb->query("ALTER TABLE {$this->banners_table} MODIFY COLUMN amount decimal(10,2) DEFAULT 0");
    }
    
    /**
     * Migrate existing banners to use place_id
     */
    private function migrate_existing_banners() {
        global $wpdb;
        
        // Get default places
        $places = $wpdb->get_results("SELECT * FROM {$this->advertisement_places_table} ORDER BY display_order");
        
        if (empty($places)) {
            return;
        }
        
        // Create mapping
        $place_map = array();
        foreach ($places as $place) {
            if ($place->banner_type === 'top') {
                $place_map['top'] = $place->id;
            } elseif ($place->banner_type === 'right') {
                // Map right banners by position
                if (strpos($place->name, 'Spot 1') !== false) {
                    $place_map['right_1'] = $place->id;
                } elseif (strpos($place->name, 'Spot 2') !== false) {
                    $place_map['right_2'] = $place->id;
                } elseif (strpos($place->name, 'Spot 3') !== false) {
                    $place_map['right_3'] = $place->id;
                }
            }
        }
        
        // Update existing banners
        $banners = $wpdb->get_results("SELECT id, banner_type, banner_position FROM {$this->banners_table} WHERE place_id IS NULL");
        
        foreach ($banners as $banner) {
            $place_id = null;
            
            if ($banner->banner_type === 'top') {
                $place_id = isset($place_map['top']) ? $place_map['top'] : null;
            } elseif ($banner->banner_type === 'right' && $banner->banner_position) {
                $key = 'right_' . $banner->banner_position;
                $place_id = isset($place_map[$key]) ? $place_map[$key] : null;
            }
            
            if ($place_id) {
                $wpdb->update(
                    $this->banners_table,
                    array('place_id' => $place_id),
                    array('id' => $banner->id),
                    array('%d'),
                    array('%d')
                );
            }
        }
    }
    
    /**
     * Get table names
     */
    public function get_table($table_name) {
        $tables = array(
            'subscribers' => $this->subscribers_table,
            'subscriptions' => $this->subscriptions_table,
            'faqs' => $this->faqs_table,
            'banners' => $this->banners_table,
            'reports' => $this->reports_table,
            'business_info' => $this->business_info_table,
            'advertisement_places' => $this->advertisement_places_table,
            'ad_place_pricing' => $this->ad_place_pricing_table,
            'transactions' => $this->transactions_table
        );
        
        return isset($tables[$table_name]) ? $tables[$table_name] : null;
    }
}
