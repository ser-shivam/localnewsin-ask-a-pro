<?php
/**
 * Settings page view
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

// Handle form submission
if (isset($_POST['aap_save_settings']) && check_admin_referer('aap_settings_nonce')) {
    // Stripe settings
    update_option('aap_stripe_publishable_key', sanitize_text_field($_POST['stripe_publishable_key'] ?? ''));
    update_option('aap_stripe_secret_key', sanitize_text_field($_POST['stripe_secret_key'] ?? ''));
    update_option('aap_stripe_webhook_secret', sanitize_text_field($_POST['stripe_webhook_secret'] ?? ''));
    update_option('aap_local_dominator_api_key', sanitize_text_field($_POST['local_dominator_api_key'] ?? ''));
    update_option('aap_local_dominator_api_url', esc_url_raw($_POST['local_dominator_api_url'] ?? 'https://app.localdominator.co/api'));
    update_option('aap_google_maps_api_key', sanitize_text_field($_POST['google_maps_api_key'] ?? ''));
    
    update_option('aap_enable_logging', isset($_POST['aap_enable_logging']) ? 1 : 0);
    
            // Dashboard settings
            update_option('aap_dashboard_page_id', intval($_POST['dashboard_page_id'] ?? 0));
            update_option('aap_dashboard_header_color', sanitize_hex_color($_POST['dashboard_header_color'] ?? '#dc3545'));
            update_option('aap_dashboard_button_color', sanitize_hex_color($_POST['dashboard_button_color'] ?? '#dc3545'));
            update_option('aap_dashboard_button_text_color', sanitize_hex_color($_POST['dashboard_button_text_color'] ?? '#ffffff'));
            update_option('aap_dashboard_selected_menu_color', sanitize_hex_color($_POST['dashboard_selected_menu_color'] ?? '#dc3545'));
            
            // Data management settings
            update_option('aap_auto_delete_user_data', isset($_POST['auto_delete_user_data']) ? 1 : 0);
            
            // Plan settings
            $plan_keys = array('silver', 'gold', 'platinum');
            foreach ($plan_keys as $plan_key) {
                $plan_data = array(
                    'name' => sanitize_text_field($_POST['plan_' . $plan_key . '_name'] ?? ''),
                    'price' => floatval($_POST['plan_' . $plan_key . '_price'] ?? 0),
                    'description' => sanitize_textarea_field($_POST['plan_' . $plan_key . '_description'] ?? ''),
                    'features' => array()
                );
                
                // Get features (if no checkboxes checked, features will be empty array)
                if (isset($_POST['plan_' . $plan_key . '_features']) && is_array($_POST['plan_' . $plan_key . '_features'])) {
                    $plan_data['features'] = array_map('sanitize_text_field', $_POST['plan_' . $plan_key . '_features']);
                } else {
                    // If no features selected, set to empty array (admin can uncheck all)
                    $plan_data['features'] = array();
                }
                
                // Ensure FAQ is always included if at least one feature is selected
                // (This is a business rule - FAQ is base feature)
                if (!empty($plan_data['features']) && !in_array('faq', $plan_data['features'])) {
                    array_unshift($plan_data['features'], 'faq');
                }
                
                update_option('aap_plan_' . $plan_key, $plan_data);
            }
            
            // Cities management
            if (isset($_POST['available_cities']) && is_array($_POST['available_cities'])) {
                $cities = array_map('sanitize_text_field', $_POST['available_cities']);
                $cities = array_filter($cities); // Remove empty values
                $cities = array_values($cities); // Re-index array
                update_option('aap_available_cities', $cities);
            } elseif (isset($_POST['new_city']) && !empty($_POST['new_city'])) {
                // Add new city
                $new_city = sanitize_text_field($_POST['new_city']);
                $existing_cities = get_option('aap_available_cities', array());
                if (!in_array($new_city, $existing_cities)) {
                    $existing_cities[] = $new_city;
                    update_option('aap_available_cities', $existing_cities);
                }
            }
    
    echo '<div class="notice notice-success is-dismissible"><p><strong>' . __('Settings saved successfully!', 'localnewsin-ask-a-pro') . '</strong></p></div>';
}

// Get current values
$stripe_publishable_key = get_option('aap_stripe_publishable_key', '');
$stripe_secret_key = get_option('aap_stripe_secret_key', '');
$stripe_webhook_secret = get_option('aap_stripe_webhook_secret', '');
$local_dominator_api_key = get_option('aap_local_dominator_api_key', '');
$local_dominator_api_url = get_option('aap_local_dominator_api_url', 'https://app.localdominator.co/api');
$google_maps_api_key = get_option('aap_google_maps_api_key', '');

$dashboard_page_id = get_option('aap_dashboard_page_id', 0);
$dashboard_header_color = get_option('aap_dashboard_header_color', '#dc3545');
$dashboard_button_color = get_option('aap_dashboard_button_color', '#dc3545');
$dashboard_button_text_color = get_option('aap_dashboard_button_text_color', '#ffffff');
$dashboard_selected_menu_color = get_option('aap_dashboard_selected_menu_color', '#dc3545');

$auto_delete_user_data = get_option('aap_auto_delete_user_data', 0);
$aap_enable_logging = get_option('aap_enable_logging', 0);

require_once AAP_PLUGIN_DIR . 'includes/class-aap-logger.php';
$aap_logger_instance = AAP_Logger::get_instance();
$aap_logger_status = $aap_logger_instance->get_status();
$aap_logger_files = $aap_logger_instance->get_log_files();

// Get plan settings (with defaults)
$default_plans = array(
    'silver' => array(
        'name' => 'Ask A Pro - Basic FAQ Silver Plan',
        'price' => 100.00,
        'features' => array('faq'),
        'description' => 'Basic plan with FAQ option to respond to users online'
    ),
    'gold' => array(
        'name' => 'Ask A Pro + Automation Gold Plan',
        'price' => 200.00,
        'features' => array('faq', 'automation'),
        'description' => 'Upgraded plan with blog plugin built into profile to write blog posts automatically'
    ),
    'platinum' => array(
        'name' => 'Ask A Pro + Visibility + Automation Platinum Plan',
        'price' => 300.00,
        'features' => array('faq', 'automation', 'visibility'),
        'description' => 'Best plan with blog plugin and Local Visibility plugin built into profile'
    )
);

$plan_silver = get_option('aap_plan_silver', $default_plans['silver']);
$plan_gold = get_option('aap_plan_gold', $default_plans['gold']);
$plan_platinum = get_option('aap_plan_platinum', $default_plans['platinum']);

// Merge with defaults to ensure all fields exist
$plan_silver = wp_parse_args($plan_silver, $default_plans['silver']);
$plan_gold = wp_parse_args($plan_gold, $default_plans['gold']);
$plan_platinum = wp_parse_args($plan_platinum, $default_plans['platinum']);

// Get available cities
$available_cities = get_option('aap_available_cities', array());
if (empty($available_cities)) {
    // Default cities if none set
    $available_cities = array('Minneapolis', 'St. Paul', 'Duluth');
}

// Get banner counts per city for display
global $wpdb;
$banners_table = $wpdb->prefix . 'ask_a_pro_banners';
$city_banner_counts = array();
foreach ($available_cities as $city) {
    $count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $banners_table WHERE city = %s AND status = 'active'",
        $city
    ));
    $city_banner_counts[$city] = intval($count);
}
?>

<div class="wrap aap-admin-wrap">
    <h1 class="aap-page-title">
        <span class="dashicons dashicons-admin-settings"></span>
        <?php echo esc_html(get_admin_page_title()); ?>
    </h1>
    
    <form method="post" action="" class="aap-settings-form" id="aap-settings-form">
        <?php wp_nonce_field('aap_settings_nonce'); ?>
        
        <div class="aap-tabs-wrapper">
            <nav class="aap-tabs-nav" role="tablist">
                <button type="button" class="aap-tab-button active" data-tab="payment" role="tab" aria-selected="true">
                    <span class="dashicons dashicons-money-alt"></span>
                    <?php _e('Payment', 'localnewsin-ask-a-pro'); ?>
                </button>
                <button type="button" class="aap-tab-button" data-tab="dashboard" role="tab" aria-selected="false">
                    <span class="dashicons dashicons-dashboard"></span>
                    <?php _e('Dashboard', 'localnewsin-ask-a-pro'); ?>
                </button>
                <button type="button" class="aap-tab-button" data-tab="api" role="tab" aria-selected="false">
                    <span class="dashicons dashicons-admin-plugins"></span>
                    <?php _e('API Settings', 'localnewsin-ask-a-pro'); ?>
                </button>
                <button type="button" class="aap-tab-button" data-tab="plans" role="tab" aria-selected="false">
                    <span class="dashicons dashicons-products"></span>
                    <?php _e('Plans', 'localnewsin-ask-a-pro'); ?>
                </button>
                <button type="button" class="aap-tab-button" data-tab="general" role="tab" aria-selected="false">
                    <span class="dashicons dashicons-admin-generic"></span>
                    <?php _e('General', 'localnewsin-ask-a-pro'); ?>
                </button>
                <button type="button" class="aap-tab-button" data-tab="cities" role="tab" aria-selected="false">
                    <span class="dashicons dashicons-location"></span>
                    <?php _e('Cities', 'localnewsin-ask-a-pro'); ?>
                </button>
                <button type="button" class="aap-tab-button" data-tab="logging" role="tab" aria-selected="false">
                    <span class="dashicons dashicons-media-text"></span>
                    <?php _e('Logging', 'localnewsin-ask-a-pro'); ?>
                </button>
            </nav>
            
            <div class="aap-tabs-content">
                <!-- Payment Tab -->
                <div class="aap-tab-panel active" id="tab-payment" role="tabpanel">
                    <div class="aap-admin-section">
                        <h2 class="aap-section-title">
                            <span class="dashicons dashicons-money-alt"></span>
                            <?php _e('Stripe Payment Configuration', 'localnewsin-ask-a-pro'); ?>
                        </h2>
                        <p class="description" style="margin-bottom: 20px;">
                            <?php _e('Configure your Stripe payment gateway settings. Get your API keys from your', 'localnewsin-ask-a-pro'); ?>
                            <a href="https://dashboard.stripe.com/apikeys" target="_blank"><?php _e('Stripe Dashboard', 'localnewsin-ask-a-pro'); ?></a>.
                        </p>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="stripe_publishable_key"><?php _e('Stripe Publishable Key', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="stripe_publishable_key" name="stripe_publishable_key" value="<?php echo esc_attr($stripe_publishable_key); ?>" class="regular-text" />
                                    <p class="description">
                                        <?php _e('Your Stripe publishable key (starts with pk_test_ or pk_live_)', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="stripe_secret_key"><?php _e('Stripe Secret Key', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="password" id="stripe_secret_key" name="stripe_secret_key" value="<?php echo esc_attr($stripe_secret_key); ?>" class="regular-text" />
                                    <p class="description">
                                        <?php _e('Your Stripe secret key (starts with sk_test_ or sk_live_)', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="stripe_webhook_secret"><?php _e('Stripe Webhook Secret', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="password" id="stripe_webhook_secret" name="stripe_webhook_secret" value="<?php echo esc_attr($stripe_webhook_secret); ?>" class="regular-text" />
                                    <p class="description">
                                        <?php _e('Webhook signing secret from Stripe. Get this from', 'localnewsin-ask-a-pro'); ?>
                                        <a href="https://dashboard.stripe.com/webhooks" target="_blank"><?php _e('Stripe Webhooks', 'localnewsin-ask-a-pro'); ?></a>.
                                        <?php _e('Endpoint URL:', 'localnewsin-ask-a-pro'); ?> 
                                        <code><?php echo esc_url(home_url('/?aap_stripe_webhook=1')); ?></code>
                                    </p>
                                    <p class="description" style="margin-top:12px;">
                                        <strong><?php _e('Billing portal & webhooks:', 'localnewsin-ask-a-pro'); ?></strong>
                                        <?php _e('In Stripe, enable Customer portal (Settings → Billing → Customer portal) so users can update payment methods and view invoices. Point webhooks at the URL above and include:', 'localnewsin-ask-a-pro'); ?>
                                        <code>checkout.session.completed</code>,
                                        <code>customer.subscription.created</code>,
                                        <code>customer.subscription.updated</code>,
                                        <code>customer.subscription.deleted</code>,
                                        <code>invoice.payment_succeeded</code>,
                                        <code>invoice.payment_failed</code>.
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
                
                <!-- Dashboard Tab -->
                <div class="aap-tab-panel" id="tab-dashboard" role="tabpanel">
                    <div class="aap-admin-section">
                        <h2 class="aap-section-title">
                            <span class="dashicons dashicons-dashboard"></span>
                            <?php _e('Dashboard Configuration', 'localnewsin-ask-a-pro'); ?>
                        </h2>
                        <p class="description" style="margin-bottom: 20px;">
                            <?php _e('Customize the appearance of the user dashboard and configure the dashboard page.', 'localnewsin-ask-a-pro'); ?>
                        </p>
                        
                        <h3 style="margin-top: 20px; margin-bottom: 15px; font-size: 16px; font-weight: 600;"><?php _e('Dashboard Page', 'localnewsin-ask-a-pro'); ?></h3>
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="dashboard_page_id"><?php _e('Dashboard Page', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <?php
                                    wp_dropdown_pages(array(
                                        'name' => 'dashboard_page_id',
                                        'id' => 'dashboard_page_id',
                                        'selected' => $dashboard_page_id,
                                        'show_option_none' => __('Select a page...', 'localnewsin-ask-a-pro'),
                                        'option_none_value' => 0,
                                        'class' => 'regular-text'
                                    ));
                                    ?>
                                    <p class="description">
                                        <?php _e('Select the page where the dashboard shortcode [ask_a_pro_dashboard] is placed. Users will be redirected here after successful payment.', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                        
                        <h3 style="margin-top: 30px; margin-bottom: 15px; font-size: 16px; font-weight: 600;"><?php _e('Dashboard Colors', 'localnewsin-ask-a-pro'); ?></h3>
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="dashboard_header_color"><?php _e('Header Color', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="dashboard_header_color" name="dashboard_header_color" value="<?php echo esc_attr($dashboard_header_color); ?>" class="aap-color-picker" data-default-color="#dc3545" />
                                    <p class="description">
                                        <?php _e('Color for the dashboard header and status badge. This color will be used in the user info section.', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="dashboard_button_color"><?php _e('Button Background Color', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="dashboard_button_color" name="dashboard_button_color" value="<?php echo esc_attr($dashboard_button_color); ?>" class="aap-color-picker" data-default-color="#dc3545" />
                                    <p class="description">
                                        <?php _e('Background color for primary buttons in the dashboard (Save, Submit, etc.).', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="dashboard_button_text_color"><?php _e('Button Text Color', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="dashboard_button_text_color" name="dashboard_button_text_color" value="<?php echo esc_attr($dashboard_button_text_color); ?>" class="aap-color-picker" data-default-color="#ffffff" />
                                    <p class="description">
                                        <?php _e('Text color for primary buttons in the dashboard.', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="dashboard_selected_menu_color"><?php _e('Selected Menu Color', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="dashboard_selected_menu_color" name="dashboard_selected_menu_color" value="<?php echo esc_attr($dashboard_selected_menu_color); ?>" class="aap-color-picker" data-default-color="#dc3545" />
                                    <p class="description">
                                        <?php _e('Color for the active/selected menu item in the sidebar navigation. This will be used for text and border color.', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
                
                <!-- API Settings Tab -->
                <div class="aap-tab-panel" id="tab-api" role="tabpanel">
                    <div class="aap-admin-section">
                        <h2 class="aap-section-title">
                            <span class="dashicons dashicons-admin-plugins"></span>
                            <?php _e('API Configuration', 'localnewsin-ask-a-pro'); ?>
                        </h2>
                        <p class="description" style="margin-bottom: 20px;">
                            <?php _e('Configure API keys for external services used by the plugin.', 'localnewsin-ask-a-pro'); ?>
                        </p>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="local_dominator_api_key"><?php _e('Local Dominator API Key', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="password" id="local_dominator_api_key" name="local_dominator_api_key" value="<?php echo esc_attr($local_dominator_api_key); ?>" class="regular-text" />
                                    <p class="description">
                                        <?php _e('API key for Local Dominator service. Get your key from', 'localnewsin-ask-a-pro'); ?>
                                        <a href="https://app.localdominator.co/api-doc/" target="_blank"><?php _e('Local Dominator API Documentation', 'localnewsin-ask-a-pro'); ?></a>.
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="local_dominator_api_url"><?php _e('Local Dominator API URL', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="url" id="local_dominator_api_url" name="local_dominator_api_url" value="<?php echo esc_attr($local_dominator_api_url); ?>" class="regular-text" />
                                    <p class="description">
                                        <?php _e('Base URL for the Local Dominator API.', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="google_maps_api_key"><?php _e('Google Maps API Key', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="google_maps_api_key" name="google_maps_api_key" value="<?php echo esc_attr($google_maps_api_key); ?>" class="regular-text" />
                                    <p class="description">
                                        <?php _e('API key for Google Maps services. Get your key from the', 'localnewsin-ask-a-pro'); ?>
                                        <a href="https://console.cloud.google.com/google/maps-apis" target="_blank"><?php _e('Google Cloud Console', 'localnewsin-ask-a-pro'); ?></a>.
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
                
                <!-- Plans Tab -->
                <div class="aap-tab-panel" id="tab-plans" role="tabpanel">
                    <div class="aap-admin-section">
                        <h2 class="aap-section-title">
                            <span class="dashicons dashicons-products"></span>
                            <?php _e('Subscription Plans Management', 'localnewsin-ask-a-pro'); ?>
                        </h2>
                        <p class="description" style="margin-bottom: 20px;">
                            <?php _e('Manage your subscription plans. These plans will be displayed on the frontend signup form. Changes to pricing and details will be reflected immediately on the frontend.', 'localnewsin-ask-a-pro'); ?>
                        </p>
                        <div class="notice notice-info" style="margin: 15px 0;">
                            <p>
                                <strong><?php _e('Note:', 'localnewsin-ask-a-pro'); ?></strong>
                                <?php _e('Changing plan prices will affect new subscriptions only. Existing subscriptions will continue with their original pricing until renewal. Plan features can be updated and will apply to all subscribers on that plan.', 'localnewsin-ask-a-pro'); ?>
                            </p>
                        </div>
                        
                        <?php
                        $plans_config = array(
                            'silver' => array('label' => 'Silver Plan', 'data' => $plan_silver),
                            'gold' => array('label' => 'Gold Plan', 'data' => $plan_gold),
                            'platinum' => array('label' => 'Platinum Plan', 'data' => $plan_platinum)
                        );
                        
                        foreach ($plans_config as $plan_key => $plan_config):
                            $plan = $plan_config['data'];
                            $features = isset($plan['features']) && is_array($plan['features']) ? $plan['features'] : array();
                        ?>
                            <div style="border: 1px solid #ddd; padding: 20px; margin-bottom: 30px; border-radius: 8px; background: #f9f9f9;">
                                <h3 style="margin-top: 0; color: #1d2327; border-bottom: 2px solid #e0e0e0; padding-bottom: 10px;">
                                    <?php echo esc_html($plan_config['label']); ?>
                                </h3>
                                
                                <table class="form-table">
                                    <tr>
                                        <th scope="row">
                                            <label for="plan_<?php echo esc_attr($plan_key); ?>_name"><?php _e('Plan Name', 'localnewsin-ask-a-pro'); ?></label>
                                        </th>
                                        <td>
                                            <input type="text" id="plan_<?php echo esc_attr($plan_key); ?>_name" name="plan_<?php echo esc_attr($plan_key); ?>_name" value="<?php echo esc_attr($plan['name']); ?>" class="regular-text" />
                                            <p class="description">
                                                <?php _e('Display name for this plan (shown on frontend).', 'localnewsin-ask-a-pro'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="plan_<?php echo esc_attr($plan_key); ?>_price"><?php _e('Price (USD)', 'localnewsin-ask-a-pro'); ?></label>
                                        </th>
                                        <td>
                                            <input type="number" id="plan_<?php echo esc_attr($plan_key); ?>_price" name="plan_<?php echo esc_attr($plan_key); ?>_price" value="<?php echo esc_attr($plan['price']); ?>" step="0.01" min="0" class="small-text" />
                                            <p class="description">
                                                <?php _e('Monthly subscription price in USD.', 'localnewsin-ask-a-pro'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="plan_<?php echo esc_attr($plan_key); ?>_description"><?php _e('Description', 'localnewsin-ask-a-pro'); ?></label>
                                        </th>
                                        <td>
                                            <textarea id="plan_<?php echo esc_attr($plan_key); ?>_description" name="plan_<?php echo esc_attr($plan_key); ?>_description" rows="3" class="large-text"><?php echo esc_textarea($plan['description']); ?></textarea>
                                            <p class="description">
                                                <?php _e('Short description of what this plan includes (shown on frontend).', 'localnewsin-ask-a-pro'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label><?php _e('Features', 'localnewsin-ask-a-pro'); ?></label>
                                        </th>
                                        <td>
                                            <fieldset>
                                                <label>
                                                    <input type="checkbox" name="plan_<?php echo esc_attr($plan_key); ?>_features[]" value="faq" <?php checked(in_array('faq', $features)); ?> />
                                                    <?php _e('FAQ Management', 'localnewsin-ask-a-pro'); ?>
                                                </label><br>
                                                <label>
                                                    <input type="checkbox" name="plan_<?php echo esc_attr($plan_key); ?>_features[]" value="automation" <?php checked(in_array('automation', $features)); ?> />
                                                    <?php _e('Automation (Blog Plugin)', 'localnewsin-ask-a-pro'); ?>
                                                </label><br>
                                                <label>
                                                    <input type="checkbox" name="plan_<?php echo esc_attr($plan_key); ?>_features[]" value="visibility" <?php checked(in_array('visibility', $features)); ?> />
                                                    <?php _e('Visibility (Local Visibility Plugin)', 'localnewsin-ask-a-pro'); ?>
                                                </label>
                                            </fieldset>
                                            <p class="description">
                                                <?php _e('Select which features are included in this plan.', 'localnewsin-ask-a-pro'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- General Settings Tab -->
                <div class="aap-tab-panel" id="tab-general" role="tabpanel">
                    <div class="aap-admin-section">
                        <h2 class="aap-section-title">
                            <span class="dashicons dashicons-admin-generic"></span>
                            <?php _e('Data Management', 'localnewsin-ask-a-pro'); ?>
                        </h2>
                        <p class="description" style="margin-bottom: 20px;">
                            <?php _e('Configure how the plugin handles user data when WordPress users are deleted.', 'localnewsin-ask-a-pro'); ?>
                        </p>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="auto_delete_user_data"><?php _e('Auto-Delete User Data', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <label>
                                        <input type="checkbox" id="auto_delete_user_data" name="auto_delete_user_data" value="1" <?php checked($auto_delete_user_data, 1); ?> />
                                        <?php _e('Automatically delete plugin data when a WordPress user is deleted', 'localnewsin-ask-a-pro'); ?>
                                    </label>
                                    <p class="description">
                                        <?php _e('When enabled, all plugin data (subscriptions, FAQs, business info, reports, banners) will be automatically deleted when a WordPress user is deleted. When disabled, data will be preserved and you can manually delete it using the delete button in admin views.', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
                
                <!-- Cities Management Tab -->
                <div class="aap-tab-panel" id="tab-cities" role="tabpanel">
                    <div class="aap-admin-section">
                        <h2 class="aap-section-title">
                            <span class="dashicons dashicons-location"></span>
                            <?php _e('Available Cities for Banner Rentals', 'localnewsin-ask-a-pro'); ?>
                        </h2>
                        <p class="description" style="margin-bottom: 20px;">
                            <?php _e('Manage the list of cities where banner advertisements can be booked. Users will only be able to select from these cities when booking banners.', 'localnewsin-ask-a-pro'); ?>
                        </p>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label><?php _e('Add New City', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="new_city" name="new_city" class="regular-text" placeholder="<?php esc_attr_e('Enter city name', 'localnewsin-ask-a-pro'); ?>" />
                                    <button type="button" id="aap-add-city" class="button button-secondary" style="margin-left: 10px;">
                                        <span class="dashicons dashicons-plus-alt"></span>
                                        <?php _e('Add City', 'localnewsin-ask-a-pro'); ?>
                                    </button>
                                    <p class="description">
                                        <?php _e('Enter a city name and click "Add City" to add it to the available cities list.', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label><?php _e('Available Cities', 'localnewsin-ask-a-pro'); ?></label>
                                </th>
                                <td>
                                    <div id="aap-cities-list" style="max-height: 400px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #fff;">
                                        <?php if (empty($available_cities)): ?>
                                            <p style="color: #666; font-style: italic;"><?php _e('No cities added yet. Add your first city above.', 'localnewsin-ask-a-pro'); ?></p>
                                        <?php else: ?>
                                            <ul id="aap-cities-ul" style="list-style: none; margin: 0; padding: 0;">
                                                <?php foreach ($available_cities as $index => $city): ?>
                                                    <li style="padding: 8px; border-bottom: 1px solid #eee; display: flex; align-items: center; justify-content: space-between;">
                                                        <span style="flex: 1;">
                                                            <strong><?php echo esc_html($city); ?></strong>
                                                            <span style="color: #666; margin-left: 10px; font-size: 12px;">
                                                                (<?php printf(_n('%d active banner', '%d active banners', $city_banner_counts[$city] ?? 0, 'localnewsin-ask-a-pro'), $city_banner_counts[$city] ?? 0); ?>)
                                                            </span>
                                                        </span>
                                                        <input type="hidden" name="available_cities[]" value="<?php echo esc_attr($city); ?>" />
                                                        <button type="button" class="button button-small aap-remove-city" data-city-index="<?php echo $index; ?>" style="color: #dc3232;">
                                                            <span class="dashicons dashicons-trash"></span>
                                                            <?php _e('Remove', 'localnewsin-ask-a-pro'); ?>
                                                        </button>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </div>
                                    <p class="description">
                                        <?php _e('Cities listed here will be available for users to select when booking banner advertisements. The number in parentheses shows how many active banners are currently booked for each city.', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
                
                <!-- Logging Tab -->
                <div class="aap-tab-panel" id="tab-logging" role="tabpanel">
                    <div class="aap-admin-section" id="aap-log-panel">
                        <h2 class="aap-section-title">
                            <span class="dashicons dashicons-media-text"></span>
                            <?php _e('Diagnostic logging', 'localnewsin-ask-a-pro'); ?>
                        </h2>
                        <p class="description" style="margin-bottom: 16px;">
                        <?php _e('When enabled, the plugin writes diagnostic events to daily files under wp-content/uploads (channels: checkout-, webhook-, stripe-, signup-). You should see a checkout entry as soon as a Checkout session is created; after payment, webhook lines appear if Stripe can reach your site.', 'localnewsin-ask-a-pro'); ?>
                        </p>
                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php _e('Enable logging', 'localnewsin-ask-a-pro'); ?></th>
                                <td>
                                    <label>
                                        <input type="checkbox" name="aap_enable_logging" id="aap_enable_logging" value="1" <?php checked($aap_enable_logging, 1); ?> />
                                        <?php _e('Write plugin diagnostic logs to disk', 'localnewsin-ask-a-pro'); ?>
                                    </label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php _e('Log directory', 'localnewsin-ask-a-pro'); ?></th>
                                <td>
                                    <code><?php echo esc_html($aap_logger_status['log_dir']); ?></code>
                                    <?php if (!empty($aap_logger_status['directory_exists']) && !empty($aap_logger_status['directory_writable'])) : ?>
                                        <p class="description" style="color: #008a20;"><?php _e('Directory exists and is writable.', 'localnewsin-ask-a-pro'); ?></p>
                                    <?php elseif (empty($aap_logger_status['directory_exists'])) : ?>
                                        <p class="description" style="color: #d63638;"><?php _e('Directory does not exist yet — it will be created when logging runs.', 'localnewsin-ask-a-pro'); ?></p>
                                    <?php else : ?>
                                        <p class="description" style="color: #d63638;"><?php _e('Directory exists but is not writable. Fix filesystem permissions.', 'localnewsin-ask-a-pro'); ?></p>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </table>
                        
                        <h3 style="margin-top: 24px;"><?php _e('Log files', 'localnewsin-ask-a-pro'); ?></h3>
                        <?php if (empty($aap_logger_files)) : ?>
                            <p class="description"><?php _e('No log files yet. Enable logging above, save settings, then trigger a Stripe action.', 'localnewsin-ask-a-pro'); ?></p>
                        <?php else : ?>
                            <table class="widefat striped" style="max-width: 920px;">
                                <thead>
                                    <tr>
                                        <th><?php _e('File', 'localnewsin-ask-a-pro'); ?></th>
                                        <th><?php _e('Size', 'localnewsin-ask-a-pro'); ?></th>
                                        <th><?php _e('Actions', 'localnewsin-ask-a-pro'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($aap_logger_files as $fname => $fsize) : ?>
                                        <tr>
                                            <td><code><?php echo esc_html($fname); ?></code></td>
                                            <td><?php echo esc_html(size_format((int) $fsize, 1)); ?></td>
                                            <td>
                                                <button type="button" class="button aap-log-view-btn" data-file="<?php echo esc_attr($fname); ?>"><?php esc_html_e('View', 'localnewsin-ask-a-pro'); ?></button>
                                                <button type="button" class="button aap-log-delete-btn" data-file="<?php echo esc_attr($fname); ?>"><?php esc_html_e('Delete', 'localnewsin-ask-a-pro'); ?></button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p style="margin-top: 12px;">
                                <button type="button" class="button button-secondary" id="aap-log-delete-all-btn"><?php esc_html_e('Delete all log files', 'localnewsin-ask-a-pro'); ?></button>
                            </p>
                        <?php endif; ?>
                        
                        <div id="aap-log-view-wrap" style="display: none; margin-top: 20px; max-width: 920px;">
                            <h4 id="aap-log-view-title"></h4>
                            <pre id="aap-log-view-content" style="background: #1e1e1e; color: #d4d4d4; padding: 14px; max-height: 480px; overflow: auto; white-space: pre-wrap; word-break: break-word; font-size: 12px; border-radius: 4px;"></pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="aap-settings-footer">
            <p class="submit">
                <?php submit_button(__('Save All Settings', 'localnewsin-ask-a-pro'), 'primary button-large', 'aap_save_settings', false); ?>
            </p>
        </div>
    </form>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    'use strict';
    
    // Tab functionality
    $('.aap-tab-button').on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var targetTab = $(this).data('tab');
        
        if (!targetTab) {
            return false;
        }
        
        // Remove active class from all tabs and panels
        $('.aap-tab-button').removeClass('active').attr('aria-selected', 'false');
        $('.aap-tab-panel').removeClass('active');
        
        // Add active class to clicked tab and corresponding panel
        $(this).addClass('active').attr('aria-selected', 'true');
        var targetPanel = $('#tab-' + targetTab);
        
        if (targetPanel.length) {
            targetPanel.addClass('active');
        }
        
        // Save active tab to localStorage
        try {
            localStorage.setItem('aap_active_tab', targetTab);
        } catch(e) {
            // localStorage might not be available
        }
        
        return false;
    });
    
    // Restore active tab from localStorage
    try {
        var activeTab = localStorage.getItem('aap_active_tab');
        if (activeTab) {
            var tabButton = $('.aap-tab-button[data-tab="' + activeTab + '"]');
            if (tabButton.length) {
                tabButton.trigger('click');
            }
        }
    } catch(e) {
        // localStorage might not be available
    }
    
    // Initialize color pickers
    if (typeof $.fn.wpColorPicker !== 'undefined') {
        $('.aap-color-picker').wpColorPicker();
    }
    
    // City management
    $('#aap-add-city').on('click', function() {
        var cityName = $('#new_city').val().trim();
        if (!cityName) {
            alert('<?php echo esc_js(__('Please enter a city name', 'localnewsin-ask-a-pro')); ?>');
            return;
        }
        
        // Check if city already exists
        var exists = false;
        $('input[name="available_cities[]"]').each(function() {
            if ($(this).val().toLowerCase() === cityName.toLowerCase()) {
                exists = true;
                return false;
            }
        });
        
        if (exists) {
            alert('<?php echo esc_js(__('This city is already in the list', 'localnewsin-ask-a-pro')); ?>');
            return;
        }
        
        // Add to list
        var list = $('#aap-cities-ul');
        if (list.length === 0) {
            $('#aap-cities-list').html('<ul id="aap-cities-ul" style="list-style: none; margin: 0; padding: 0;"></ul>');
            list = $('#aap-cities-ul');
        }
        
        var index = $('input[name="available_cities[]"]').length;
        var li = $('<li style="padding: 8px; border-bottom: 1px solid #eee; display: flex; align-items: center; justify-content: space-between;">' +
            '<span style="flex: 1;"><strong>' + cityName + '</strong> <span style="color: #666; margin-left: 10px; font-size: 12px;">(0 active banners)</span></span>' +
            '<input type="hidden" name="available_cities[]" value="' + cityName + '" />' +
            '<button type="button" class="button button-small aap-remove-city" data-city-index="' + index + '" style="color: #dc3232;">' +
            '<span class="dashicons dashicons-trash"></span> <?php echo esc_js(__('Remove', 'localnewsin-ask-a-pro')); ?>' +
            '</button></li>');
        
        list.append(li);
        $('#new_city').val('');
    });
    
    // Remove city
    $(document).on('click', '.aap-remove-city', function() {
        if (!confirm('<?php echo esc_js(__('Are you sure you want to remove this city?', 'localnewsin-ask-a-pro')); ?>')) {
            return;
        }
        $(this).closest('li').remove();
        
        // If no cities left, show message
        if ($('#aap-cities-ul li').length === 0) {
            $('#aap-cities-list').html('<p style="color: #666; font-style: italic;"><?php echo esc_js(__('No cities added yet. Add your first city above.', 'localnewsin-ask-a-pro')); ?></p>');
        }
    });
    
    // Allow Enter key to add city
    $('#new_city').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            $('#aap-add-city').trigger('click');
        }
    });
});
</script>
