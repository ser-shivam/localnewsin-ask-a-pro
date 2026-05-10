<?php
/**
 * User dashboard class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Frontend user dashboard
 */
class AAP_User_Dashboard {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_shortcode('ask_a_pro_dashboard', array($this, 'render_dashboard'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_aap_dashboard_action', array($this, 'handle_ajax'));
        add_action('wp_ajax_aap_login', array($this, 'handle_login'));
        add_action('wp_ajax_nopriv_aap_login', array($this, 'handle_login'));
        add_action('wp_ajax_aap_resume_subscription', array($this, 'ajax_resume_subscription'));
        add_action('wp_ajax_aap_stripe_billing_portal', array($this, 'ajax_stripe_billing_portal'));
    }
    
    /**
     * Render dashboard
     */
    public function render_dashboard($atts) {
        // Check if user is logged in
        if (!is_user_logged_in()) {
            return $this->render_login_register_forms();
        }
        
        $current_user_id = get_current_user_id();
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($current_user_id);
        
        if (!$subscriber) {
            return '<div class="aap-dashboard-error"><p>' . __('Unable to load your account. Please contact support.', 'localnewsin-ask-a-pro') . '</p></div>';
        }
        
        // Get subscription info
        $subscription_manager = new AAP_Subscription_Manager();
        $subscription = $subscription_manager->get_active_subscription($subscriber->id);
        
        // Get current page/tab
        $current_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'dashboard';
        
        // Get user info
        $user = wp_get_current_user();
        $business_handler = new AAP_Business_Info_Handler();
        $business_info = $business_handler->get_business_info($subscriber->id);
        
        ob_start();
        ?>
        <div class="aap-user-dashboard">
            <div class="aap-dashboard-sidebar">
                <div class="aap-dashboard-profile">
                    <div class="aap-profile-picture">
                        <?php
                        $custom_avatar_id = get_user_meta($user->ID, 'aap_profile_picture_id', true);
                        if ($custom_avatar_id) {
                            $avatar_url = wp_get_attachment_image_url($custom_avatar_id, 'thumbnail');
                            if ($avatar_url) {
                                echo '<img src="' . esc_url($avatar_url) . '" alt="' . esc_attr($user->display_name) . '" width="100" height="100" style="border-radius: 50%;">';
                            } else {
                                echo get_avatar($user->ID, 100);
                            }
                        } else {
                            echo get_avatar($user->ID, 100);
                        }
                        ?>
                    </div>
                    <h3><?php echo esc_html($user->display_name); ?></h3>
                    <p class="aap-user-email"><?php echo esc_html($user->user_email); ?></p>
                    <?php if ($subscription): ?>
                        <?php
                        $plan = AAP_Subscription_Manager::get_plan_details($subscription->plan_type);
                        $sidebar_access_ok = $subscription_manager->is_subscription_valid($subscription);
                        $sidebar_scheduled_end = ($subscription->status === 'cancelled' && $sidebar_access_ok);
                        if ($sidebar_scheduled_end) {
                            $sidebar_status_class = 'approved';
                            $sidebar_status_main = __('ACTIVE', 'localnewsin-ask-a-pro');
                            $sidebar_status_detail = $subscription->expires_at
                                ? sprintf(
                                    /* translators: %s: formatted date when paid access ends */
                                    __('Auto-renew off — full access until %s', 'localnewsin-ask-a-pro'),
                                    date_i18n(get_option('date_format'), strtotime($subscription->expires_at))
                                )
                                : __('Auto-renew off — full access until the end of your billing period', 'localnewsin-ask-a-pro');
                        } elseif ($sidebar_access_ok && $subscription->status === 'active') {
                            $sidebar_status_class = 'approved';
                            $sidebar_status_main = __('ACTIVE', 'localnewsin-ask-a-pro');
                            $sidebar_status_detail = '';
                        } elseif ($sidebar_access_ok && $subscription->status === 'past_due') {
                            $sidebar_status_class = 'pending';
                            $sidebar_status_main = __('PAST DUE', 'localnewsin-ask-a-pro');
                            $sidebar_status_detail = __('Update payment in Billing to stay subscribed.', 'localnewsin-ask-a-pro');
                        } else {
                            $sidebar_status_class = 'pending';
                            $sidebar_status_main = strtoupper((string) $subscription->status);
                            $sidebar_status_detail = '';
                        }
                        ?>
                        <span class="aap-status-badge <?php echo esc_attr($sidebar_status_class); ?>">
                            <?php echo esc_html($sidebar_status_main); ?>
                        </span>
                        <?php if ($sidebar_status_detail !== ''): ?>
                            <p class="aap-sidebar-sub-status" style="font-size: 11px; color: #646970; margin: 8px 0 0; line-height: 1.35; max-width: 220px;">
                                <?php echo esc_html($sidebar_status_detail); ?>
                            </p>
                        <?php endif; ?>
                        <?php if ($plan): ?>
                            <p class="aap-plan-name"><?php echo esc_html($plan['name']); ?></p>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="aap-status-badge pending">NO SUBSCRIPTION</span>
                    <?php endif; ?>
                </div>
                
                <nav class="aap-dashboard-nav">
                    <ul>
                        <li class="<?php echo $current_tab === 'dashboard' ? 'active' : ''; ?>">
                            <a href="?tab=dashboard">
                                <span class="dashicons dashicons-dashboard"></span>
                                <?php _e('Dashboard', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_tab === 'plans' ? 'active' : ''; ?>">
                            <a href="?tab=plans">
                                <span class="dashicons dashicons-cart"></span>
                                <?php _e('Plans', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        </li>
                        <?php
                        // Check if user has valid subscription (for Ask A Pro features)
                        // Valid means active OR cancelled but not expired
                        $has_subscription = $subscription_manager->is_subscription_valid($subscription);
                        
                        // Check if user has banners
                        $banner_manager = new AAP_Banner_Manager();
                        $user_banners = $banner_manager->get_user_banners($subscriber->id);
                        $has_banners = !empty($user_banners);
                        ?>
                        
                        <li class="<?php echo $current_tab === 'business-info' ? 'active' : ''; ?>">
                            <a href="?tab=business-info">
                                <span class="dashicons dashicons-building"></span>
                                <?php _e('Business Info', 'localnewsin-ask-a-pro'); ?>
                                <?php if (!$has_subscription): ?>
                                    <span class="aap-lock-icon" style="color: #999; font-size: 12px; margin-left: 5px;">🔒</span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_tab === 'faqs' ? 'active' : ''; ?>">
                            <a href="?tab=faqs">
                                <span class="dashicons dashicons-format-chat"></span>
                                <?php _e('My FAQs', 'localnewsin-ask-a-pro'); ?>
                                <?php
                                $faq_manager = new AAP_FAQ_Manager();
                                $faqs = $faq_manager->get_faqs($subscriber->id);
                                $faq_count = count($faqs);
                                if ($faq_count > 0) {
                                    echo '<span class="aap-nav-badge">' . $faq_count . '</span>';
                                }
                                ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_tab === 'reports' ? 'active' : ''; ?>">
                            <a href="?tab=reports">
                                <span class="dashicons dashicons-chart-line"></span>
                                <?php _e('My Reports', 'localnewsin-ask-a-pro'); ?>
                                <?php if (!$has_subscription): ?>
                                    <span class="aap-lock-icon" style="color: #999; font-size: 12px; margin-left: 5px;">🔒</span>
                                <?php endif; ?>
                            </a>
                        </li>
                        
                        <li class="<?php echo $current_tab === 'rent-banner' ? 'active' : ''; ?>">
                            <a href="?tab=rent-banner">
                                <span class="dashicons dashicons-megaphone"></span>
                                <?php _e('Rent Banner', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_tab === 'banners' ? 'active' : ''; ?>">
                            <a href="?tab=banners">
                                <span class="dashicons dashicons-format-image"></span>
                                <?php _e('My Banners', 'localnewsin-ask-a-pro'); ?>
                                <?php if ($has_banners): ?>
                                    <span class="aap-nav-badge"><?php echo count($user_banners); ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_tab === 'billing' ? 'active' : ''; ?>">
                            <a href="?tab=billing">
                                <span class="dashicons dashicons-money-alt"></span>
                                <?php _e('Billing & Invoices', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        </li>
                        <li class="<?php echo $current_tab === 'profile' ? 'active' : ''; ?>">
                            <a href="?tab=profile">
                                <span class="dashicons dashicons-admin-users"></span>
                                <?php _e('Profile', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        </li>
                        <li>
                            <a href="<?php echo wp_logout_url(home_url()); ?>">
                                <span class="dashicons dashicons-migrate"></span>
                                <?php _e('Logout', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
            
            <div class="aap-dashboard-content">
                <?php
                switch ($current_tab) {
                    case 'plans':
                        $this->render_plans($subscriber, $subscription);
                        break;
                    case 'business-info':
                        if ($subscription_manager->is_subscription_valid($subscription)) {
                            $this->render_business_info($subscriber, $business_info);
                        } else {
                            $this->render_locked_feature('business-info', $subscription);
                        }
                        break;
                    case 'faqs':
                        $this->render_faqs($subscriber, $subscription);
                        break;
                    case 'reports':
                        if ($subscription_manager->is_subscription_valid($subscription)) {
                            $plan = AAP_Subscription_Manager::get_plan_details($subscription->plan_type);
                            if ($plan && in_array('visibility', $plan['features'])) {
                                $this->render_reports($subscriber, $subscription);
                            } else {
                                $this->render_locked_feature('reports', $subscription);
                            }
                        } else {
                            $this->render_locked_feature('reports', $subscription);
                        }
                        break;
                    case 'rent-banner':
                        $this->render_banner_rental();
                        break;
                    case 'banners':
                        $this->render_banners($subscriber);
                        break;
                    case 'billing':
                        $this->render_billing($subscriber, $subscription);
                        break;
                    case 'profile':
                        $this->render_profile($subscriber, $user);
                        break;
                    default:
                        $this->render_dashboard_overview($subscriber, $subscription, $business_info);
                        break;
                }
                ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Render dashboard overview
     */
    private function render_dashboard_overview($subscriber, $subscription, $business_info) {
        // Get user banners
        $banner_manager = new AAP_Banner_Manager();
        $user_banners = $banner_manager->get_user_banners($subscriber->id);
        $active_banners = array_filter($user_banners, function($banner) {
            return $banner->status === 'active' && (!$banner->expires_at || strtotime($banner->expires_at) > time());
        });
        ?>
        <div class="aap-dashboard-tab">
            <h2><?php _e('Dashboard', 'localnewsin-ask-a-pro'); ?></h2>
            
            <?php if (!$subscription): ?>
                <?php
                $faq_manager = new AAP_FAQ_Manager();
                $faq_count = $faq_manager->get_faq_count($subscriber->id);
                ?>
                <div class="aap-alert aap-alert-info">
                    <p><strong><?php _e('Welcome to your dashboard!', 'localnewsin-ask-a-pro'); ?></strong></p>
                    <p><?php _e('You\'re currently on a free account. Upgrade to unlock premium features like unlimited FAQs, business information management, and visibility reports.', 'localnewsin-ask-a-pro'); ?></p>
                    <p style="margin-top: 15px;">
                        <a href="?tab=plans" class="aap-button aap-button-primary" style="display: inline-block; padding: 12px 24px; text-decoration: none;">
                            <?php _e('View Plans & Upgrade', 'localnewsin-ask-a-pro'); ?>
                        </a>
                    </p>
                </div>
                
                <div class="aap-dashboard-stats">
                    <!-- FAQs Card for Free Users -->
                    <div class="aap-stat-card aap-card-with-action">
                        <div class="aap-stat-card-header">
                            <span class="aap-stat-card-icon dashicons dashicons-format-chat"></span>
                            <h3><?php _e('FAQs', 'localnewsin-ask-a-pro'); ?></h3>
                        </div>
                        <div class="aap-stat-card-body">
                            <p class="aap-stat-value"><?php echo $faq_count; ?> / 2</p>
                            <p class="aap-stat-card-description"><?php _e('Free limit', 'localnewsin-ask-a-pro'); ?></p>
                        </div>
                        <div class="aap-stat-card-footer">
                            <a href="?tab=faqs" class="aap-card-action-button">
                                <?php _e('Manage FAQs', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        </div>
                    </div>
                    
                    <!-- Active Banners Card for Free Users -->
                    <?php if (!empty($active_banners)): ?>
                        <div class="aap-stat-card aap-card-with-action">
                            <div class="aap-stat-card-header">
                                <span class="aap-stat-card-icon dashicons dashicons-megaphone"></span>
                                <h3><?php _e('Active Banners', 'localnewsin-ask-a-pro'); ?></h3>
                            </div>
                            <div class="aap-stat-card-body">
                                <p class="aap-stat-value"><?php echo count($active_banners); ?></p>
                                <p class="aap-stat-card-description"><?php echo count($active_banners) == 1 ? __('Currently active banner', 'localnewsin-ask-a-pro') : __('Currently active banners', 'localnewsin-ask-a-pro'); ?></p>
                            </div>
                            <div class="aap-stat-card-footer">
                                <a href="?tab=banners" class="aap-card-action-button">
                                    <?php _e('Manage Banners', 'localnewsin-ask-a-pro'); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Quick Actions for Free Users -->
                <div class="aap-dashboard-actions" style="margin-top: 30px;">
                    <a href="?tab=rent-banner" class="aap-action-button" style="background: #17a2b8; border-color: #17a2b8;">
                        <?php _e('Rent Banner', 'localnewsin-ask-a-pro'); ?>
                    </a>
                    <a href="?tab=plans" class="aap-action-button" style="background: #28a745; border-color: #28a745;">
                        <?php _e('Upgrade Now', 'localnewsin-ask-a-pro'); ?>
                    </a>
                </div>
            <?php elseif ($subscription): ?>
                <?php
                $plan = AAP_Subscription_Manager::get_plan_details($subscription->plan_type);
                $faq_manager = new AAP_FAQ_Manager();
                $faqs = $faq_manager->get_faqs($subscriber->id);
                ?>
                
                <div class="aap-dashboard-stats">
                    <!-- Current Plan Card -->
                    <div class="aap-stat-card aap-card-with-action">
                        <div class="aap-stat-card-header">
                            <span class="aap-stat-card-icon dashicons dashicons-money-alt"></span>
                            <h3><?php _e('Current Plan', 'localnewsin-ask-a-pro'); ?></h3>
                        </div>
                        <div class="aap-stat-card-body">
                            <p class="aap-stat-card-description"><?php echo esc_html($plan['name']); ?></p>
                            <p class="aap-stat-value">$<?php echo number_format($plan['price'], 0); ?>/month</p>
                        </div>
                        <div class="aap-stat-card-footer">
                            <a href="?tab=plans" class="aap-card-action-button">
                                <?php _e('Upgrade or Manage Plan', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        </div>
                    </div>
                    
                    <!-- FAQs Card -->
                    <div class="aap-stat-card aap-card-with-action">
                        <div class="aap-stat-card-header">
                            <span class="aap-stat-card-icon dashicons dashicons-format-chat"></span>
                            <h3><?php _e('FAQs', 'localnewsin-ask-a-pro'); ?></h3>
                        </div>
                        <div class="aap-stat-card-body">
                            <p class="aap-stat-value"><?php echo count($faqs); ?></p>
                            <p class="aap-stat-card-description"><?php _e('View and manage your FAQs', 'localnewsin-ask-a-pro'); ?></p>
                        </div>
                        <div class="aap-stat-card-footer">
                            <a href="?tab=faqs" class="aap-card-action-button">
                                <?php _e('Manage FAQs', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        </div>
                    </div>
                    
                    <!-- Active Banners Card -->
                    <?php if (!empty($active_banners)): ?>
                        <div class="aap-stat-card aap-card-with-action">
                            <div class="aap-stat-card-header">
                                <span class="aap-stat-card-icon dashicons dashicons-megaphone"></span>
                                <h3><?php _e('Active Banners', 'localnewsin-ask-a-pro'); ?></h3>
                            </div>
                            <div class="aap-stat-card-body">
                                <p class="aap-stat-value"><?php echo count($active_banners); ?></p>
                                <p class="aap-stat-card-description"><?php echo count($active_banners) == 1 ? __('Currently active banner', 'localnewsin-ask-a-pro') : __('Currently active banners', 'localnewsin-ask-a-pro'); ?></p>
                            </div>
                            <div class="aap-stat-card-footer">
                                <a href="?tab=banners" class="aap-card-action-button">
                                    <?php _e('Manage Banners', 'localnewsin-ask-a-pro'); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Business Info Card -->
                    <?php if ($business_info): ?>
                        <div class="aap-stat-card aap-card-with-action">
                            <div class="aap-stat-card-header">
                                <span class="aap-stat-card-icon dashicons dashicons-building"></span>
                                <h3><?php _e('Business Info', 'localnewsin-ask-a-pro'); ?></h3>
                            </div>
                            <div class="aap-stat-card-body">
                                <p class="aap-stat-value"><?php echo esc_html($business_info->business_name ?: 'Not Set'); ?></p>
                                <p class="aap-stat-card-description"><?php _e('View and manage your business info', 'localnewsin-ask-a-pro'); ?></p>
                            </div>
                            <div class="aap-stat-card-footer">
                                <a href="?tab=business-info" class="aap-card-action-button">
                                    <?php _e('Update Business Info', 'localnewsin-ask-a-pro'); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Quick Actions (Optional - only show if needed) -->
                <div class="aap-dashboard-actions" style="margin-top: 30px;">
                    <?php if ($plan && in_array('visibility', $plan['features'])): ?>
                        <a href="?tab=reports" class="aap-action-button">
                            <?php _e('View Reports', 'localnewsin-ask-a-pro'); ?>
                        </a>
                    <?php endif; ?>
                    <a href="?tab=rent-banner" class="aap-action-button" style="background: #17a2b8; border-color: #17a2b8;">
                        <?php _e('Rent Banner', 'localnewsin-ask-a-pro'); ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Render business info tab
     */
    private function render_business_info($subscriber, $business_info) {
        $keywords = !empty($business_info->keywords) ? (is_array($business_info->keywords) ? $business_info->keywords : json_decode($business_info->keywords, true)) : array();
        ?>
        <div class="aap-dashboard-tab">
            <h2><?php _e('Business Information', 'localnewsin-ask-a-pro'); ?></h2>
            
            <form id="aap-business-info-form" class="aap-form">
                <input type="hidden" name="action" value="aap_dashboard_action">
                <input type="hidden" name="dashboard_action" value="save_business_info">
                <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('aap_dashboard_nonce'); ?>">
                
                <div class="aap-form-group">
                    <label for="business_name">
                        <?php _e('Business Name', 'localnewsin-ask-a-pro'); ?> *
                        <span class="dashicons dashicons-info" style="font-size: 16px; color: #666; margin-left: 5px; cursor: help;" title="<?php esc_attr_e('Start typing to search for your business using Google Places', 'localnewsin-ask-a-pro'); ?>"></span>
                    </label>
                    <div id="aap-business-autocomplete-container" style="position: relative;">
                        <input type="text" id="business_name" name="business_name" placeholder="Enter Your Business Name" value="<?php echo esc_attr($business_info->business_name ?? ''); ?>" class="aap-form-control" required autocomplete="off">
                    </div>
                </div>
                
                <div class="aap-form-group">
                    <label for="business_address"><?php _e('Business Address', 'localnewsin-ask-a-pro'); ?></label>
                    <textarea id="business_address" name="business_address" rows="3" class="aap-form-control"><?php echo esc_textarea($business_info->business_address ?? ''); ?></textarea>
                </div>
                
                <div class="aap-form-row">
                    <div class="aap-form-group">
                        <label for="business_city"><?php _e('City', 'localnewsin-ask-a-pro'); ?></label>
                        <input type="text" id="business_city" name="business_city" value="<?php echo esc_attr($business_info->business_city ?? ''); ?>" class="aap-form-control">
                    </div>
                    
                    <div class="aap-form-group">
                        <label for="business_state"><?php _e('State', 'localnewsin-ask-a-pro'); ?></label>
                        <input type="text" id="business_state" name="business_state" value="<?php echo esc_attr($business_info->business_state ?? ''); ?>" class="aap-form-control">
                    </div>
                    
                    <div class="aap-form-group">
                        <label for="business_zip"><?php _e('ZIP Code', 'localnewsin-ask-a-pro'); ?></label>
                        <input type="text" id="business_zip" name="business_zip" value="<?php echo esc_attr($business_info->business_zip ?? ''); ?>" class="aap-form-control">
                    </div>
                </div>
                
                <div class="aap-form-group">
                    <label for="business_phone"><?php _e('Phone', 'localnewsin-ask-a-pro'); ?></label>
                    <input type="tel" id="business_phone" name="business_phone" value="<?php echo esc_attr($business_info->business_phone ?? ''); ?>" class="aap-form-control">
                </div>
                
                <div class="aap-form-group">
                    <label for="website_url"><?php _e('Website URL', 'localnewsin-ask-a-pro'); ?></label>
                    <input type="url" id="website_url" name="website_url" value="<?php echo esc_url($business_info->website_url ?? ''); ?>" class="aap-form-control">
                </div>
                
                <div class="aap-form-group">
                    <label for="gmb_url"><?php _e('Google My Business URL', 'localnewsin-ask-a-pro'); ?></label>
                    <input type="url" id="gmb_url" name="gmb_url" value="<?php echo esc_url($business_info->gmb_url ?? ''); ?>" class="aap-form-control">
                </div>
                
                <div class="aap-form-group">
                    <label><?php _e('Keywords (up to 20)', 'localnewsin-ask-a-pro'); ?></label>
                    <div id="aap-keywords-list">
                        <?php for ($i = 0; $i < 20; $i++): ?>
                            <div class="aap-keyword-input">
                                <input type="text" name="keywords[]" value="<?php echo esc_attr($keywords[$i] ?? ''); ?>" class="aap-form-control" placeholder="<?php printf(__('Keyword %d', 'localnewsin-ask-a-pro'), $i + 1); ?>">
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
                
                <div class="aap-form-actions">
                    <button type="submit" class="aap-button aap-button-primary"><?php _e('Save Business Information', 'localnewsin-ask-a-pro'); ?></button>
                </div>
            </form>
        </div>
        <?php
    }
    
    /**
     * Render FAQs tab
     */
    private function render_faqs($subscriber, $subscription) {
        $faq_manager = new AAP_FAQ_Manager();
        $faqs = $faq_manager->get_faqs($subscriber->id);
        $faq_count = $faq_manager->get_faq_count($subscriber->id);
        $can_create = $faq_manager->can_create_faq($subscriber->id);
        $subscription_manager = new AAP_Subscription_Manager();
        $has_subscription = $subscription_manager->is_subscription_valid($subscription);
        
        // Show limit message for free users
        if (!$has_subscription) {
            $max_faqs = 2;
            $remaining = max(0, $max_faqs - $faq_count);
            ?>
            <div class="aap-alert aap-alert-info">
                <p>
                    <strong><?php _e('Free Account FAQ Limit:', 'localnewsin-ask-a-pro'); ?></strong>
                    <?php printf(__('You have created %d of %d FAQs. %d remaining.', 'localnewsin-ask-a-pro'), $faq_count, $max_faqs, $remaining); ?>
                    <?php if (!$can_create): ?>
                        <br><strong><?php _e('Upgrade to a subscription plan to create unlimited FAQs!', 'localnewsin-ask-a-pro'); ?></strong>
                        <a href="?tab=plans" class="aap-button aap-button-primary" style="margin-left: 10px; display: inline-block; padding: 8px 16px; text-decoration: none;">
                            <?php _e('View Plans', 'localnewsin-ask-a-pro'); ?>
                        </a>
                    <?php endif; ?>
                </p>
            </div>
            <?php
        }
        
        include AAP_PLUGIN_DIR . 'public/views/faqs.php';
    }
    
    /**
     * Render reports tab
     */
    private function render_reports($subscriber, $subscription) {
        if (!$subscription) {
            echo '<div class="aap-alert aap-alert-warning"><p>' . __('You need an active subscription to view reports.', 'localnewsin-ask-a-pro') . '</p></div>';
            return;
        }
        
        $plan = AAP_Subscription_Manager::get_plan_details($subscription->plan_type);
        if (!$plan || !in_array('visibility', $plan['features'])) {
            echo '<div class="aap-alert aap-alert-warning"><p>' . __('Reports are only available for Platinum plan subscribers.', 'localnewsin-ask-a-pro') . '</p></div>';
            return;
        }
        
        $api = new AAP_Local_Dominator_API();
        $reports = $api->get_cached_reports($subscriber->id);
        
        include AAP_PLUGIN_DIR . 'public/views/reports.php';
    }
    
    /**
     * Render banner rental tab
     */
    private function render_banner_rental() {
        // Enqueue banner rental scripts and styles - using Flatpickr instead of FullCalendar
        wp_enqueue_style('flatpickr', 'https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css', array(), '4.6.13');
        wp_enqueue_script('flatpickr', 'https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.js', array(), '4.6.13', true);
        wp_enqueue_style('aap-banner-rental-style', AAP_PLUGIN_URL . 'assets/css/banner-rental.css', array(), AAP_VERSION);
        wp_enqueue_script('aap-banner-rental-script', AAP_PLUGIN_URL . 'assets/js/banner-rental.js', array('jquery', 'flatpickr'), AAP_VERSION, true);
        
        wp_localize_script('aap-banner-rental-script', 'aapBannerRental', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aap_signup_nonce')
        ));
        
        // Use the banner rental shortcode to render the form
        $banner_rental_shortcode = new AAP_Banner_Rental_Shortcode();
        echo $banner_rental_shortcode->render_rental_form(array());
    }
    
    /**
     * Render banners tab
     */
    private function render_banners($subscriber) {
        $banner_manager = new AAP_Banner_Manager();
        $banners = $banner_manager->get_user_banners($subscriber->id);
        
        include AAP_PLUGIN_DIR . 'public/views/banners.php';
    }
    
    /**
     * Handle AJAX requests
     */
    public function handle_ajax() {
        check_ajax_referer('aap_dashboard_nonce', 'nonce');
        
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('You must be logged in.', 'localnewsin-ask-a-pro')));
        }
        
        $action = sanitize_text_field($_POST['dashboard_action'] ?? '');
        $current_user_id = get_current_user_id();
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($current_user_id);
        
        if (!$subscriber) {
            wp_send_json_error(array('message' => __('Unable to access subscriber record.', 'localnewsin-ask-a-pro')));
        }
        
        switch ($action) {
            case 'save_business_info':
                $this->ajax_save_business_info($subscriber);
                break;
            case 'save_faq':
                $this->ajax_save_faq($subscriber);
                break;
            case 'delete_faq':
                $this->ajax_delete_faq($subscriber);
                break;
            case 'refresh_reports':
                $this->ajax_refresh_reports($subscriber);
                break;
            case 'update_profile':
                $this->ajax_update_profile($subscriber);
                break;
            case 'upload_profile_picture':
                $this->ajax_upload_profile_picture($subscriber);
                break;
            case 'update_banner':
                $this->ajax_update_banner($subscriber);
                break;
            case 'cancel_subscription':
                $this->ajax_cancel_subscription($subscriber);
                break;
            default:
                wp_send_json_error(array('message' => __('Invalid action.', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * AJAX: Save business info
     */
    private function ajax_save_business_info($subscriber) {
        $business_data = array(
            'business_name' => sanitize_text_field($_POST['business_name'] ?? ''),
            'business_address' => sanitize_textarea_field($_POST['business_address'] ?? ''),
            'business_city' => sanitize_text_field($_POST['business_city'] ?? ''),
            'business_state' => sanitize_text_field($_POST['business_state'] ?? ''),
            'business_zip' => sanitize_text_field($_POST['business_zip'] ?? ''),
            'business_phone' => sanitize_text_field($_POST['business_phone'] ?? ''),
            'website_url' => esc_url_raw($_POST['website_url'] ?? ''),
            'gmb_url' => esc_url_raw($_POST['gmb_url'] ?? ''),
            'keywords' => isset($_POST['keywords']) && is_array($_POST['keywords']) ? array_filter(array_map('sanitize_text_field', $_POST['keywords'])) : array()
        );
        
        $business_data['keywords'] = array_slice($business_data['keywords'], 0, 20);
        
        $business_handler = new AAP_Business_Info_Handler();
        $result = $business_handler->save_business_info($subscriber->id, $business_data);
        
        if ($result) {
            do_action('aap_business_info_saved', $subscriber->id);
            wp_send_json_success(array('message' => __('Business information saved successfully', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to save business information', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * AJAX: Save FAQ
     */
    private function ajax_save_faq($subscriber) {
        $faq_id = intval($_POST['faq_id'] ?? 0);
        $question = sanitize_textarea_field($_POST['question'] ?? '');
        $answer = wp_kses_post($_POST['answer'] ?? '');
        $order_index = intval($_POST['order_index'] ?? 0);
        
        if (empty($question)) {
            wp_send_json_error(array('message' => __('Question is required', 'localnewsin-ask-a-pro')));
        }
        
        $faq_manager = new AAP_FAQ_Manager();
        
        if ($faq_id > 0) {
            $result = $faq_manager->update_faq($faq_id, array(
                'question' => $question,
                'answer' => $answer,
                'order_index' => $order_index
            ));
            
            if ($result) {
                wp_send_json_success(array('message' => __('FAQ updated successfully', 'localnewsin-ask-a-pro')));
            } else {
                wp_send_json_error(array('message' => __('Failed to update FAQ', 'localnewsin-ask-a-pro')));
            }
        } else {
            $result = $faq_manager->create_faq($subscriber->id, $question, $answer, $order_index);
            
            if (is_wp_error($result)) {
                wp_send_json_error(array('message' => $result->get_error_message()));
            } elseif ($result) {
                wp_send_json_success(array('message' => __('FAQ created successfully', 'localnewsin-ask-a-pro')));
            } else {
                wp_send_json_error(array('message' => __('Failed to create FAQ', 'localnewsin-ask-a-pro')));
            }
        }
    }
    
    /**
     * AJAX: Delete FAQ
     */
    private function ajax_delete_faq($subscriber) {
        $faq_id = intval($_POST['faq_id'] ?? 0);
        
        if (!$faq_id) {
            wp_send_json_error(array('message' => __('Invalid FAQ ID', 'localnewsin-ask-a-pro')));
        }
        
        $faq_manager = new AAP_FAQ_Manager();
        $faq = $faq_manager->get_faq($faq_id);
        
        if (!$faq || $faq->subscriber_id != $subscriber->id) {
            wp_send_json_error(array('message' => __('Unauthorized', 'localnewsin-ask-a-pro')));
        }
        
        $result = $faq_manager->delete_faq($faq_id);
        
        if ($result) {
            wp_send_json_success(array('message' => __('FAQ deleted successfully', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to delete FAQ', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * AJAX: Refresh reports
     */
    private function ajax_refresh_reports($subscriber) {
        $business_handler = new AAP_Business_Info_Handler();
        $business_info = $business_handler->get_business_info($subscriber->id);
        
        if (!$business_info || empty($business_info->keywords)) {
            wp_send_json_error(array('message' => __('Business information or keywords not found', 'localnewsin-ask-a-pro')));
        }
        
        $keywords = is_array($business_info->keywords) ? $business_info->keywords : json_decode($business_info->keywords, true);
        
        if (empty($keywords)) {
            wp_send_json_error(array('message' => __('No keywords found', 'localnewsin-ask-a-pro')));
        }
        
        $keywords = array_slice($keywords, 0, 20);
        
        $api = new AAP_Local_Dominator_API();
        $result = $api->pull_keyword_report($subscriber->id, $keywords);
        
        if ($result) {
            wp_send_json_success(array('message' => __('Reports refreshed successfully', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to refresh reports', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * AJAX: Update profile
     */
    private function ajax_update_profile($subscriber) {
        global $wpdb;
        
        $first_name = sanitize_text_field($_POST['first_name'] ?? '');
        $last_name = sanitize_text_field($_POST['last_name'] ?? '');
        $profile_picture_id = intval($_POST['profile_picture_id'] ?? 0);
        
        if (empty($first_name) || empty($last_name)) {
            wp_send_json_error(array('message' => __('First name and last name are required.', 'localnewsin-ask-a-pro')));
        }
        
        $user_id = get_current_user_id();
        
        // Update subscriber record
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        $result = $wpdb->update(
            $subscribers_table,
            array(
                'first_name' => $first_name,
                'last_name' => $last_name,
                'updated_at' => current_time('mysql')
            ),
            array('id' => $subscriber->id),
            array('%s', '%s', '%s'),
            array('%d')
        );
        
        // Update WordPress user meta
        update_user_meta($user_id, 'first_name', $first_name);
        update_user_meta($user_id, 'last_name', $last_name);
        
        // Update display name
        $display_name = trim($first_name . ' ' . $last_name);
        wp_update_user(array(
            'ID' => $user_id,
            'display_name' => $display_name
        ));
        
        // Handle profile picture removal if cleared
        if ($profile_picture_id == 0) {
            // Remove profile picture if cleared
            $old_avatar_id = get_user_meta($user_id, 'aap_profile_picture_id', true);
            if ($old_avatar_id) {
                wp_delete_attachment($old_avatar_id, true);
                delete_user_meta($user_id, 'aap_profile_picture_id');
            }
        }
        
        // Get current avatar URL
        $custom_avatar_id = get_user_meta($user_id, 'aap_profile_picture_id', true);
        if ($custom_avatar_id) {
            $avatar_url = wp_get_attachment_image_url($custom_avatar_id, 'medium');
        } else {
            $avatar_url = get_avatar_url($user_id, array('size' => 150));
        }
        
        if ($result !== false) {
            wp_send_json_success(array(
                'message' => __('Profile updated successfully', 'localnewsin-ask-a-pro'),
                'avatar_url' => $avatar_url
            ));
        } else {
            wp_send_json_error(array('message' => __('Failed to update profile', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * AJAX: Upload profile picture
     */
    private function ajax_upload_profile_picture($subscriber) {
        $user_id = get_current_user_id();
        
        // Check if file was uploaded
        if (!isset($_FILES['profile_picture_file']) || $_FILES['profile_picture_file']['error'] !== UPLOAD_ERR_OK) {
            wp_send_json_error(array('message' => __('No file uploaded or upload error occurred.', 'localnewsin-ask-a-pro')));
        }
        
        $file = $_FILES['profile_picture_file'];
        
        // Security checks
        $allowed_types = array('image/jpeg', 'image/jpg', 'image/png', 'image/gif');
        $max_size = 2 * 1024 * 1024; // 2MB
        
        // Check file type
        $file_type = wp_check_filetype($file['name']);
        $mime_type = $file['type'];
        
        if (!in_array($mime_type, $allowed_types) && !in_array($file_type['type'], $allowed_types)) {
            wp_send_json_error(array('message' => __('Invalid file type. Only JPG, PNG, and GIF images are allowed.', 'localnewsin-ask-a-pro')));
        }
        
        // Check file size
        if ($file['size'] > $max_size) {
            wp_send_json_error(array('message' => __('File is too large. Maximum size is 2MB.', 'localnewsin-ask-a-pro')));
        }
        
        // Verify it's actually an image
        $image_info = @getimagesize($file['tmp_name']);
        if ($image_info === false) {
            wp_send_json_error(array('message' => __('Invalid image file.', 'localnewsin-ask-a-pro')));
        }
        
        // Use WordPress upload handler with user-specific directory
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        
        // Set upload directory to user-specific folder
        add_filter('upload_dir', function($dirs) use ($user_id) {
            $dirs['subdir'] = '/ask-a-pro-profiles/' . $user_id;
            $dirs['path'] = $dirs['basedir'] . $dirs['subdir'];
            $dirs['url'] = $dirs['baseurl'] . $dirs['subdir'];
            return $dirs;
        });
        
        // Handle upload
        $upload = wp_handle_upload($file, array('test_form' => false));
        
        // Remove the filter
        remove_all_filters('upload_dir');
        
        if (isset($upload['error'])) {
            wp_send_json_error(array('message' => $upload['error']));
        }
        
        // Create attachment
        $attachment = array(
            'post_mime_type' => $upload['type'],
            'post_title' => sanitize_file_name(pathinfo($file['name'], PATHINFO_FILENAME)),
            'post_content' => '',
            'post_status' => 'inherit',
            'post_author' => $user_id
        );
        
        $attach_id = wp_insert_attachment($attachment, $upload['file']);
        
        if (is_wp_error($attach_id)) {
            wp_send_json_error(array('message' => __('Failed to create attachment.', 'localnewsin-ask-a-pro')));
        }
        
        // Generate attachment metadata
        $attach_data = wp_generate_attachment_metadata($attach_id, $upload['file']);
        wp_update_attachment_metadata($attach_id, $attach_data);
        
        // Delete old profile picture if exists
        $old_avatar_id = get_user_meta($user_id, 'aap_profile_picture_id', true);
        if ($old_avatar_id && $old_avatar_id != $attach_id) {
            wp_delete_attachment($old_avatar_id, true);
        }
        
        // Save new profile picture ID
        update_user_meta($user_id, 'aap_profile_picture_id', $attach_id);
        
        // Get image URL
        $image_url = wp_get_attachment_image_url($attach_id, 'medium');
        
        wp_send_json_success(array(
            'message' => __('Profile picture uploaded successfully.', 'localnewsin-ask-a-pro'),
            'image_url' => $image_url,
            'attachment_id' => $attach_id
        ));
    }
    
    /**
     * AJAX: Update banner
     */
    private function ajax_update_banner($subscriber) {
        $banner_id = intval($_POST['banner_id'] ?? 0);
        $image_url = esc_url_raw($_POST['image_url'] ?? '');
        $link_url = esc_url_raw($_POST['link_url'] ?? '');
        $title = sanitize_text_field($_POST['title'] ?? '');
        
        if (!$banner_id) {
            wp_send_json_error(array('message' => __('Invalid banner ID.', 'localnewsin-ask-a-pro')));
        }
        
        // Image URL is optional - no validation needed
        
        // Verify banner belongs to this subscriber
        $banner_manager = new AAP_Banner_Manager();
        $banners = $banner_manager->get_user_banners($subscriber->id);
        $banner_found = false;
        
        foreach ($banners as $banner) {
            if ($banner->id == $banner_id) {
                $banner_found = true;
                break;
            }
        }
        
        if (!$banner_found) {
            wp_send_json_error(array('message' => __('Banner not found or unauthorized.', 'localnewsin-ask-a-pro')));
        }
        
        // Update banner
        $result = $banner_manager->update_banner($banner_id, array(
            'image_url' => $image_url,
            'link_url' => $link_url,
            'title' => $title
        ));
        
        if ($result !== false) {
            wp_send_json_success(array('message' => __('Banner updated successfully.', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to update banner.', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * Render billing tab
     */
    private function render_billing($subscriber, $subscription) {
        $subscription_manager = new AAP_Subscription_Manager();
        $transaction_manager = new AAP_Transaction_Manager();
        $transactions = $transaction_manager->get_subscriber_transactions($subscriber->id, 100);
        
        $plan = $subscription ? AAP_Subscription_Manager::get_plan_details($subscription->plan_type) : null;
        ?>
        <div class="aap-dashboard-tab">
            <h2><?php _e('Billing & Invoices', 'localnewsin-ask-a-pro'); ?></h2>
            
            <?php if ($subscription && $subscription_manager->is_subscription_valid($subscription)): ?>
            <div class="aap-billing-section" style="background: #fff; padding: 25px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <h3 style="margin-top: 0;"><?php _e('Current Subscription', 'localnewsin-ask-a-pro'); ?></h3>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin: 20px 0;">
                    <div>
                        <strong style="color: #666; display: block; margin-bottom: 5px;"><?php _e('Plan Name', 'localnewsin-ask-a-pro'); ?></strong>
                        <span style="font-size: 18px;"><?php echo esc_html($plan['name']); ?></span>
                    </div>
                    <div>
                        <strong style="color: #666; display: block; margin-bottom: 5px;"><?php _e('Monthly Price', 'localnewsin-ask-a-pro'); ?></strong>
                        <span style="font-size: 18px; color: #dc3545; font-weight: bold;">$<?php echo number_format($plan['price'], 2); ?></span>
                    </div>
                    <div>
                        <strong style="color: #666; display: block; margin-bottom: 5px;"><?php _e('Status', 'localnewsin-ask-a-pro'); ?></strong>
                        <?php
                        $status = $subscription->status ?? 'none';
                        $billing_access_ok = $subscription_manager->is_subscription_valid($subscription);
                        $status_class = '';
                        $status_style = '';
                        $status_display = ucfirst((string) $status);
                        if ($status === 'active') {
                            $status_class = 'aap-status-active';
                            $status_style = 'background: #d4edda; color: #155724; border: 1px solid #c3e6cb;';
                        } elseif ($status === 'cancelled' && $billing_access_ok) {
                            $status_class = 'aap-status-scheduled-end';
                            $status_style = 'background: #fff3cd; color: #856404; border: 1px solid #ffeaa7;';
                            $status_display = __('Auto-renew off (access active)', 'localnewsin-ask-a-pro');
                        } elseif ($status === 'cancelled') {
                            $status_class = 'aap-status-cancelled';
                            $status_style = 'background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb;';
                        } elseif ($status === 'past_due') {
                            $status_class = 'aap-status-past-due';
                            $status_style = 'background: #fff3cd; color: #856404; border: 1px solid #ffeaa7;';
                        } else {
                            $status_style = 'background: #e9ecef; color: #495057; border: 1px solid #dee2e6;';
                        }
                        ?>
                        <span class="aap-status-badge <?php echo esc_attr($status_class); ?>" style="padding: 6px 14px; border-radius: 4px; font-weight: 600; font-size: 12px; display: inline-block; <?php echo esc_attr($status_style); ?>">
                            <?php
                            if ($status === 'cancelled' && $billing_access_ok) {
                                echo esc_html($status_display);
                            } elseif ($status === 'past_due') {
                                echo esc_html(__('Past due', 'localnewsin-ask-a-pro'));
                            } elseif ($status === 'active') {
                                echo esc_html(__('Active', 'localnewsin-ask-a-pro'));
                            } else {
                                echo esc_html(strtoupper(str_replace('_', ' ', (string) $status)));
                            }
                            ?>
                        </span>
                    </div>
                    <?php if ($subscription->expires_at): ?>
                        <div>
                            <strong style="color: #666; display: block; margin-bottom: 5px;">
                                <?php echo $subscription->status === 'cancelled' ? __('Access Until', 'localnewsin-ask-a-pro') : __('Next Billing Date', 'localnewsin-ask-a-pro'); ?>
                            </strong>
                            <span style="font-size: 18px;"><?php echo date_i18n(get_option('date_format'), strtotime($subscription->expires_at)); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                
                <?php if ($subscription->started_at): ?>
                    <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">
                        <strong style="color: #666;"><?php _e('Subscription Started:', 'localnewsin-ask-a-pro'); ?></strong>
                        <span><?php echo date_i18n(get_option('date_format'), strtotime($subscription->started_at)); ?></span>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="aap-billing-actions" style="background: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <h3 style="margin-top: 0;"><?php _e('Manage Subscription', 'localnewsin-ask-a-pro'); ?></h3>
                
                <?php if ($subscription->status === 'cancelled' && $subscription_manager->is_subscription_valid($subscription)): ?>
                    <div class="aap-alert aap-alert-info" style="margin-bottom: 20px; background: #d1ecf1; border-left: 4px solid #0c5460; color: #0c5460;">
                        <p><strong><?php _e('Auto-renew is turned off', 'localnewsin-ask-a-pro'); ?></strong></p>
                        <p><?php _e('Premium features stay available until ', 'localnewsin-ask-a-pro'); ?>
                        <?php echo $subscription->expires_at ? date_i18n(get_option('date_format'), strtotime($subscription->expires_at)) : __('the end of your billing period', 'localnewsin-ask-a-pro'); ?>.
                        <?php _e('Use the button below to turn auto-renew back on with Stripe (same subscription — no new signup). After that date, you can subscribe again from Plans.', 'localnewsin-ask-a-pro'); ?></p>
                    </div>
                    
                    <button type="button" class="aap-reactivate-subscription-btn aap-button aap-button-primary" 
                            data-plan="<?php echo esc_attr($subscription->plan_type); ?>"
                            style="background: #28a745; color: white; padding: 12px 24px; border: none; border-radius: 4px; cursor: pointer; font-weight: 600; width: 100%;">
                        <?php _e('Resume auto-renew', 'localnewsin-ask-a-pro'); ?>
                    </button>
                <?php else: ?>
                    <div class="aap-alert aap-alert-warning" style="margin-bottom: 20px;">
                        <p><strong><?php _e('Cancel Subscription', 'localnewsin-ask-a-pro'); ?></strong></p>
                        <p><?php _e('Turn off auto-renew: your membership stays active until the date shown below (no immediate cut-off). After that date you will need to subscribe again.', 'localnewsin-ask-a-pro'); ?></p>
                    </div>
                    
                    <button type="button" id="aap-cancel-subscription-btn" class="aap-button" style="background: #dc3545; color: white; padding: 12px 24px; border: none; border-radius: 4px; cursor: pointer; font-weight: 600; width: 100%;">
                        <?php _e('Cancel Subscription', 'localnewsin-ask-a-pro'); ?>
                    </button>
                <?php endif; ?>
            </div>
            
            <?php if ($subscription && $subscription->stripe_customer_id): ?>
                <div class="aap-billing-info" style="background: #fff; padding: 25px; border-radius: 8px; margin-top: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                    <h3 style="margin-top: 0;"><?php _e('Payment method & invoices', 'localnewsin-ask-a-pro'); ?></h3>
                    <p style="color: #666;">
                        <?php _e('Update your card, download receipts, and manage billing securely through Stripe (same flow used by major subscription services).', 'localnewsin-ask-a-pro'); ?>
                    </p>
                    <button type="button" id="aap-open-billing-portal-btn" class="aap-button aap-button-primary" style="margin-top: 12px;">
                        <?php _e('Open billing portal', 'localnewsin-ask-a-pro'); ?>
                    </button>
                </div>
            <?php endif; ?>
            <?php endif; ?>
            
            <!-- Transaction History -->
            <div class="aap-transaction-history" style="background: #fff; padding: 25px; border-radius: 8px; margin-top: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <h3 style="margin-top: 0;"><?php _e('Transaction History', 'localnewsin-ask-a-pro'); ?></h3>
                
                <?php if (!empty($transactions)): ?>
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse; margin-top: 20px;">
                            <thead>
                                <tr style="background: #f8f9fa; border-bottom: 2px solid #dee2e6;">
                                    <th style="padding: 12px; text-align: left; font-weight: 600; color: #495057;"><?php _e('Date', 'localnewsin-ask-a-pro'); ?></th>
                                    <th style="padding: 12px; text-align: left; font-weight: 600; color: #495057;"><?php _e('Description', 'localnewsin-ask-a-pro'); ?></th>
                                    <th style="padding: 12px; text-align: left; font-weight: 600; color: #495057;"><?php _e('Type', 'localnewsin-ask-a-pro'); ?></th>
                                    <th style="padding: 12px; text-align: right; font-weight: 600; color: #495057;"><?php _e('Amount', 'localnewsin-ask-a-pro'); ?></th>
                                    <th style="padding: 12px; text-align: center; font-weight: 600; color: #495057;"><?php _e('Status', 'localnewsin-ask-a-pro'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($transactions as $transaction): ?>
                                    <tr style="border-bottom: 1px solid #dee2e6;">
                                        <td style="padding: 12px; color: #666;">
                                            <?php echo date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($transaction->created_at)); ?>
                                        </td>
                                        <td style="padding: 12px; color: #333;">
                                            <?php echo esc_html($transaction_manager->format_transaction_description($transaction)); ?>
                                        </td>
                                        <td style="padding: 12px; color: #666;">
                                            <?php 
                                            $type_labels = array(
                                                'subscription' => __('Subscription', 'localnewsin-ask-a-pro'),
                                                'subscription_renewal' => __('Renewal', 'localnewsin-ask-a-pro'),
                                                'banner' => __('Banner', 'localnewsin-ask-a-pro'),
                                                'upgrade' => __('Upgrade', 'localnewsin-ask-a-pro'),
                                                'downgrade' => __('Downgrade', 'localnewsin-ask-a-pro')
                                            );
                                            echo isset($type_labels[$transaction->transaction_type]) 
                                                ? esc_html($type_labels[$transaction->transaction_type]) 
                                                : esc_html(ucfirst(str_replace('_', ' ', $transaction->transaction_type)));
                                            ?>
                                        </td>
                                        <td style="padding: 12px; text-align: right; font-weight: 600; color: #28a745;">
                                            $<?php echo number_format($transaction->amount, 2); ?>
                                        </td>
                                        <td style="padding: 12px; text-align: center;">
                                            <span style="padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 600; text-transform: uppercase; 
                                                <?php 
                                                if ($transaction->status === 'completed') {
                                                    echo 'background: #d4edda; color: #155724;';
                                                } elseif ($transaction->status === 'pending') {
                                                    echo 'background: #fff3cd; color: #856404;';
                                                } else {
                                                    echo 'background: #f8d7da; color: #721c24;';
                                                }
                                                ?>">
                                                <?php echo esc_html(ucfirst($transaction->status)); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="color: #666; margin-top: 20px; text-align: center; padding: 40px;">
                        <?php _e('No transactions found.', 'localnewsin-ask-a-pro'); ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render profile tab
     */
    private function render_profile($subscriber, $user) {
        $custom_avatar_id = get_user_meta($user->ID, 'aap_profile_picture_id', true);
        $current_avatar_id = $custom_avatar_id ? $custom_avatar_id : '';
        if ($custom_avatar_id) {
            $current_avatar = wp_get_attachment_image_url($custom_avatar_id, 'medium');
        } else {
            $current_avatar = get_avatar_url($user->ID, array('size' => 150));
        }
        ?>
        <div class="aap-dashboard-tab">
            <h2><?php _e('Profile Settings', 'localnewsin-ask-a-pro'); ?></h2>
            
            <form id="aap-profile-form" class="aap-form">
                <input type="hidden" name="action" value="aap_dashboard_action">
                <input type="hidden" name="dashboard_action" value="update_profile">
                <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('aap_dashboard_nonce'); ?>">
                
                <div class="aap-profile-picture-section">
                    <label><?php _e('Profile Picture', 'localnewsin-ask-a-pro'); ?></label>
                    <div class="aap-profile-picture-upload">
                        <div class="aap-profile-picture-preview">
                            <img id="aap-profile-picture-preview" src="<?php echo esc_url($current_avatar); ?>" alt="<?php esc_attr_e('Profile Picture', 'localnewsin-ask-a-pro'); ?>" data-default-avatar="<?php echo esc_url(get_avatar_url($user->ID, array('size' => 150))); ?>">
                            <div id="aap-upload-progress" class="aap-upload-progress" style="display: none;">
                                <div class="aap-upload-progress-bar"></div>
                                <span class="aap-upload-progress-text"><?php _e('Uploading...', 'localnewsin-ask-a-pro'); ?></span>
                            </div>
                        </div>
                        <div class="aap-profile-picture-controls">
                            <label for="aap-profile-picture-file" class="aap-button aap-button-secondary" style="cursor: pointer; display: inline-block;">
                                <span class="dashicons dashicons-upload"></span>
                                <?php _e('Choose File', 'localnewsin-ask-a-pro'); ?>
                            </label>
                            <input type="file" id="aap-profile-picture-file" name="profile_picture_file" accept="image/*" style="display: none;">
                            <button type="button" id="aap-remove-profile-picture" class="aap-button aap-button-secondary" style="display: <?php echo $current_avatar_id ? 'inline-block' : 'none'; ?>;">
                                <span class="dashicons dashicons-trash"></span>
                                <?php _e('Remove Picture', 'localnewsin-ask-a-pro'); ?>
                            </button>
                            <input type="hidden" id="aap-profile-picture-id" name="profile_picture_id" value="<?php echo esc_attr($current_avatar_id); ?>">
                        </div>
                        <p class="description"><?php _e('Upload a profile picture (JPG, PNG, GIF). Max size: 2MB. Recommended: 150x150 pixels.', 'localnewsin-ask-a-pro'); ?></p>
                    </div>
                </div>
                
                <div class="aap-form-row">
                    <div class="aap-form-group">
                        <label for="profile_first_name"><?php _e('First Name', 'localnewsin-ask-a-pro'); ?> *</label>
                        <input type="text" id="profile_first_name" name="first_name" value="<?php echo esc_attr($subscriber->first_name ?? ''); ?>" class="aap-form-control" required>
                    </div>
                    
                    <div class="aap-form-group">
                        <label for="profile_last_name"><?php _e('Last Name', 'localnewsin-ask-a-pro'); ?> *</label>
                        <input type="text" id="profile_last_name" name="last_name" value="<?php echo esc_attr($subscriber->last_name ?? ''); ?>" class="aap-form-control" required>
                    </div>
                </div>
                
                <div class="aap-form-group">
                    <label for="profile_email"><?php _e('Email', 'localnewsin-ask-a-pro'); ?></label>
                    <input type="email" id="profile_email" name="email" value="<?php echo esc_attr($user->user_email); ?>" class="aap-form-control" disabled>
                    <p class="description"><?php _e('Email cannot be changed from here. Contact support if you need to change your email.', 'localnewsin-ask-a-pro'); ?></p>
                </div>
                
                <div class="aap-form-actions">
                    <button type="submit" class="aap-button aap-button-primary">
                        <span class="dashicons dashicons-yes-alt"></span>
                        <?php _e('Save Profile', 'localnewsin-ask-a-pro'); ?>
                    </button>
                </div>
            </form>
        </div>
        <?php
    }
    
    /**
     * Enqueue scripts and styles
     */
    public function enqueue_scripts() {
        if (!is_user_logged_in()) {
            return;
        }
        
        // Enqueue dashicons for card icons
        wp_enqueue_style('dashicons');
        
        wp_enqueue_style('aap-dashboard-style', AAP_PLUGIN_URL . 'assets/css/dashboard.css', array('dashicons'), AAP_VERSION);
        
        wp_enqueue_script('aap-dashboard-script', AAP_PLUGIN_URL . 'assets/js/dashboard.js', array('jquery'), AAP_VERSION, true);
        
        // Add dynamic CSS for dashboard colors (exactly like reference plugin)
        $dashboard_color = get_option('aap_dashboard_header_color', '#dc3545');
        $button_color = get_option('aap_dashboard_button_color', '#dc3545');
        $button_text_color = get_option('aap_dashboard_button_text_color', '#ffffff');
        $selected_menu_color = get_option('aap_dashboard_selected_menu_color', '#dc3545');
        
        // Generate darker shade for gradient (reduce brightness by 15%)
        $color_rgb = $this->hex_to_rgb($dashboard_color);
        $darker_rgb = array(
            'r' => max(0, $color_rgb['r'] - 15),
            'g' => max(0, $color_rgb['g'] - 15),
            'b' => max(0, $color_rgb['b'] - 15),
        );
        $darker_color = sprintf('#%02x%02x%02x', $darker_rgb['r'], $darker_rgb['g'], $darker_rgb['b']);
        
        // Generate darker shade for button hover (reduce brightness by 15%)
        $button_rgb = $this->hex_to_rgb($button_color);
        $button_darker_rgb = array(
            'r' => max(0, $button_rgb['r'] - 15),
            'g' => max(0, $button_rgb['g'] - 15),
            'b' => max(0, $button_rgb['b'] - 15),
        );
        $button_darker_color = sprintf('#%02x%02x%02x', $button_darker_rgb['r'], $button_darker_rgb['g'], $button_darker_rgb['b']);
        
        $custom_css = "
            .aap-dashboard-profile {
                background: linear-gradient(135deg, {$dashboard_color} 0%, {$darker_color} 100%) !important;
                color: #fff !important;
            }
            .aap-dashboard-profile h3,
            .aap-dashboard-profile .aap-user-email {
                color: #fff !important;
            }
            .aap-status-badge.approved {
                background: rgba(255, 255, 255, 0.2) !important;
                backdrop-filter: blur(10px) !important;
                border: 1px solid rgba(255, 255, 255, 0.3) !important;
                color: #fff !important;
            }
            .aap-dashboard-nav li.active a,
            .aap-dashboard-nav li a:hover {
                background: #f8f9fa !important;
                color: {$selected_menu_color} !important;
                border-left-color: {$selected_menu_color} !important;
            }
            .aap-dashboard-nav li.active a {
                font-weight: 600 !important;
            }
            .aap-nav-badge {
                background: {$selected_menu_color} !important;
                color: #fff !important;
            }
            .aap-button-primary,
            .aap-action-button,
            button.aap-button-primary,
            .aap-submit-button {
                background: {$button_color} !important;
                color: {$button_text_color} !important;
                border-color: {$button_color} !important;
            }
            .aap-button-primary:hover,
            .aap-action-button:hover,
            button.aap-button-primary:hover,
            .aap-submit-button:hover {
                background: {$button_darker_color} !important;
                color: {$button_text_color} !important;
                border-color: {$button_darker_color} !important;
            }
        ";
        wp_add_inline_style('aap-dashboard-style', $custom_css);
        
        // Stripe.js v3 — required for Embedded Checkout. `null` version forces no `?ver=` query
        // arg (Stripe pins their own URL versioning).
        wp_register_script('aap-stripe-js', 'https://js.stripe.com/v3/', array(), null, true);
        wp_enqueue_script('aap-stripe-js');
        
        wp_enqueue_script('aap-dashboard-script', AAP_PLUGIN_URL . 'assets/js/dashboard.js', array('jquery', 'aap-stripe-js'), AAP_VERSION, true);
        
        wp_localize_script('aap-dashboard-script', 'aapDashboard', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aap_dashboard_nonce')
        ));
        
        // Plan purchase (uses same nonce as signup) and Embedded Checkout. The publishable key is
        // also localized to a dedicated `aapStripe` global so other plugin shortcodes that
        // separately localize `aapData` (e.g. AAP_Signup_Shortcode) cannot accidentally clobber
        // it — the inline script with the latest assignment wins, and that ordering is fragile.
        $stripe_publishable_key = (string) get_option('aap_stripe_publishable_key', '');
        wp_localize_script('aap-dashboard-script', 'aapData', array(
            'ajaxUrl'                 => admin_url('admin-ajax.php'),
            'nonce'                   => wp_create_nonce('aap_signup_nonce'),
            'stripePublishableKey'    => $stripe_publishable_key,
            'embeddedCheckoutEnabled' => $stripe_publishable_key !== '',
        ));
        wp_localize_script('aap-dashboard-script', 'aapStripe', array(
            'publishableKey'          => $stripe_publishable_key,
            'embeddedCheckoutEnabled' => $stripe_publishable_key !== '',
        ));
        
        // Enqueue Google Maps API for business info autocomplete
        $current_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'dashboard';
        if ($current_tab === 'business-info') {
            $google_maps_api_key = get_option('aap_google_maps_api_key', '');
            if (!empty($google_maps_api_key)) {
                // Define callback function inline before Google Maps loads
                // This ensures it's available when Google Maps API calls it
                $callback_script = "
                window.initAAPBusinessAutocomplete = function() {
                    if (typeof google === 'undefined' || typeof google.maps === 'undefined' || typeof google.maps.places === 'undefined') {
                        console.error('Google Maps Places API is not available');
                        return;
                    }

                    var input = document.getElementById('business_name');
                    if (!input) {
                        // Retry after a short delay if element not found
                        setTimeout(window.initAAPBusinessAutocomplete, 100);
                        return;
                    }

                    var autocomplete = new google.maps.places.Autocomplete(input, {
                        types: ['establishment'],
                        fields: ['name', 'formatted_address', 'address_components', 'formatted_phone_number', 'website', 'url', 'place_id', 'geometry']
                    });

                    autocomplete.addListener('place_changed', function() {
                        var place = autocomplete.getPlace();

                        if (!place || !place.geometry) {
                            console.error('No details available for the selected place');
                            return;
                        }

                        // Fill business name
                        if (place.name) {
                            jQuery('#business_name').val(place.name);
                        }

                        // Fill address
                        if (place.formatted_address) {
                            jQuery('#business_address').val(place.formatted_address);
                        }

                        // Parse address components
                        var addressComponents = place.address_components || [];
                        var city = '';
                        var state = '';
                        var zip = '';

                        for (var i = 0; i < addressComponents.length; i++) {
                            var component = addressComponents[i];
                            var types = component.types || [];

                            if (types.indexOf('locality') !== -1) {
                                city = component.long_name || '';
                            }
                            if (types.indexOf('administrative_area_level_1') !== -1) {
                                state = component.short_name || '';
                            }
                            if (types.indexOf('postal_code') !== -1) {
                                zip = component.long_name || '';
                            }
                        }

                        // Fill city, state, zip
                        if (city) {
                            jQuery('#business_city').val(city);
                        }
                        if (state) {
                            jQuery('#business_state').val(state);
                        }
                        if (zip) {
                            jQuery('#business_zip').val(zip);
                        }

                        // Fill phone
                        if (place.formatted_phone_number) {
                            jQuery('#business_phone').val(place.formatted_phone_number);
                        }

                        // Fill website
                        if (place.website) {
                            jQuery('#website_url').val(place.website);
                        }

                        // Fill Google My Business URL
                        if (place.url) {
                            jQuery('#gmb_url').val(place.url);
                        } else if (place.place_id) {
                            var gmbUrl = 'https://www.google.com/maps/place/?q=place_id:' + place.place_id;
                            jQuery('#gmb_url').val(gmbUrl);
                        }
                    });
                };
                ";
                
                // Add the callback function inline before Google Maps loads
                wp_add_inline_script('aap-dashboard-script', $callback_script, 'before');
                
                // Enqueue Google Maps API with callback
                // Use loading=async parameter for best practice
                // Note: For PlaceAutocompleteElement, you may need to enable "Places API (new)" in Google Cloud Console
                wp_enqueue_script(
                    'google-maps-api',
                    'https://maps.googleapis.com/maps/api/js?key=' . esc_attr($google_maps_api_key) . '&libraries=places&loading=async&callback=initAAPBusinessAutocomplete',
                    array('aap-dashboard-script'),
                    null,
                    true
                );
            }
        }
    }
    
    /**
     * Render plans tab
     */
    private function render_plans($subscriber, $subscription) {
        $plans = AAP_Subscription_Manager::get_all_plans();
        $current_plan_type = $subscription ? $subscription->plan_type : null;
        $subscription_manager = new AAP_Subscription_Manager();
        $has_valid = $subscription_manager->is_subscription_valid($subscription);
        $display_current_plan_type = ($has_valid && $current_plan_type) ? $current_plan_type : null;
        $current_tier_rank = AAP_Subscription_Manager::get_plan_tier_rank($display_current_plan_type);
        ?>
        <div class="aap-dashboard-tab">
            <h2><?php _e('Subscription Plans', 'localnewsin-ask-a-pro'); ?></h2>
            
            <?php 
            if ($has_valid):
                $current_plan = AAP_Subscription_Manager::get_plan_details($display_current_plan_type);
            ?>
                <!-- Current Plan Card -->
                <div class="aap-current-plan-card" style="margin-bottom: 30px;">
                    <div class="aap-stat-card aap-card-with-action" style="max-width: 100%;">
                        <div class="aap-stat-card-header">
                            <span class="aap-stat-card-icon dashicons dashicons-money-alt"></span>
                            <h3><?php _e('Current Plan', 'localnewsin-ask-a-pro'); ?></h3>
                        </div>
                        <div class="aap-stat-card-body">
                            <p class="aap-stat-card-description" style="font-size: 16px; font-weight: 600; color: #1d2327; margin-bottom: 10px;">
                                <?php echo esc_html($current_plan['name']); ?>
                            </p>
                            <p class="aap-stat-value" style="font-size: 36px; margin: 10px 0;">
                                $<?php echo number_format($current_plan['price'], 0); ?><span style="font-size: 18px; color: #6b7280; font-weight: normal;">/month</span>
                            </p>
                            
                            <?php if ($subscription->status === 'cancelled'): ?>
                                <div style="background: #fff3cd; border-left: 4px solid #ffc107; padding: 12px; border-radius: 4px; margin-top: 15px;">
                                    <p style="margin: 0; font-size: 14px; color: #856404;">
                                        <strong><?php _e('Auto-renew is turned off', 'localnewsin-ask-a-pro'); ?></strong><br>
                                        <?php _e('You still have full plan access until ', 'localnewsin-ask-a-pro'); ?>
                                        <?php echo $subscription->expires_at ? date_i18n(get_option('date_format'), strtotime($subscription->expires_at)) : __('the end of your billing period', 'localnewsin-ask-a-pro'); ?>.
                                        <?php _e('Use Billing & Invoices → Resume auto-renew if you want membership to continue.', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </div>
                            <?php else: ?>
                                <div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #e5e7eb;">
                                    <p style="margin: 0 0 8px 0; font-size: 14px; color: #6b7280;">
                                        <strong style="color: #1d2327;"><?php _e('Billing:', 'localnewsin-ask-a-pro'); ?></strong>
                                        <?php _e('Recurring monthly subscription', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                    <?php if ($subscription->expires_at): ?>
                                        <p style="margin: 0; font-size: 14px; color: #6b7280;">
                                            <strong style="color: #1d2327;"><?php _e('Next Billing Date:', 'localnewsin-ask-a-pro'); ?></strong>
                                            <?php echo date_i18n(get_option('date_format'), strtotime($subscription->expires_at)); ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Plan Features -->
                            <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #e5e7eb;">
                                <p style="margin: 0 0 12px 0; font-size: 13px; font-weight: 600; color: #1d2327; text-transform: uppercase; letter-spacing: 0.5px;">
                                    <?php _e('Plan Features', 'localnewsin-ask-a-pro'); ?>
                                </p>
                                <ul style="list-style: none; padding: 0; margin: 0;">
                                    <?php foreach ($current_plan['features'] as $feature): ?>
                                        <li style="padding: 8px 0; display: flex; align-items: center; font-size: 14px; color: #4b5563;">
                                            <span style="color: #4CAF50; margin-right: 10px; font-size: 18px; font-weight: bold;">✓</span>
                                            <?php echo esc_html(ucfirst($feature)); ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                            <?php if ($current_tier_rank >= 3): ?>
                                <div style="margin-top: 16px; padding: 12px; background: #ecfdf5; border-radius: 6px; border: 1px solid #a7f3d0;">
                                    <p style="margin: 0; font-size: 14px; color: #065f46;">
                                        <?php _e('You are on our highest tier. All premium features are included.', 'localnewsin-ask-a-pro'); ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="aap-stat-card-footer">
                            <a href="?tab=billing" class="aap-card-action-button">
                                <?php _e('Manage Billing', 'localnewsin-ask-a-pro'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="aap-alert aap-alert-warning">
                    <p><?php _e('You don\'t have an active subscription. Choose a plan below to unlock premium features.', 'localnewsin-ask-a-pro'); ?></p>
                </div>
            <?php endif; ?>
            
            <?php if ($has_valid && $current_tier_rank > 0 && $current_tier_rank < 3): ?>
                <div class="aap-upgrade-callout" style="margin-top: 24px; padding: 18px 22px; background: linear-gradient(135deg, #fef3c7 0%, #fff7ed 100%); border: 1px solid #fcd34d; border-radius: 10px;">
                    <p style="margin: 0 0 8px 0; font-size: 15px; font-weight: 600; color: #92400e;">
                        <?php _e('Upgrade for more features', 'localnewsin-ask-a-pro'); ?>
                    </p>
                    <p style="margin: 0; font-size: 14px; color: #78350f; line-height: 1.5;">
                        <?php _e('Higher plans build on what you already have. Upgrades apply to your current subscription in Stripe with proration—you are charged only the fair difference for the rest of this billing period (not a second full subscription via Checkout).', 'localnewsin-ask-a-pro'); ?>
                    </p>
                </div>
            <?php endif; ?>
            
            <div class="aap-plans-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 25px; margin-top: 30px;">
                <?php foreach ($plans as $plan_type => $plan): ?>
                    <?php
                    $is_current_card = ($display_current_plan_type === $plan_type);
                    $is_upgrade_target = AAP_Subscription_Manager::is_upgrade_plan_target($display_current_plan_type, $plan_type);
                    $is_downgrade_target = AAP_Subscription_Manager::is_downgrade_plan_target($display_current_plan_type, $plan_type);
                    
                    $card_border = '#e5e7eb';
                    $card_shadow = '0 2px 8px rgba(0, 0, 0, 0.08)';
                    $header_bg = '#f9fafb';
                    $header_border = '#e5e7eb';
                    if ($is_current_card) {
                        $card_border = '#dc3545';
                        $card_shadow = '0 4px 12px rgba(220, 53, 69, 0.15)';
                        $header_bg = '#fef2f2';
                        $header_border = '#fee2e2';
                    } elseif ($is_upgrade_target) {
                        $card_border = '#059669';
                        $card_shadow = '0 4px 14px rgba(5, 150, 105, 0.18)';
                        $header_bg = '#ecfdf5';
                        $header_border = '#a7f3d0';
                    }
                    ?>
                    <div class="aap-plan-card <?php echo $is_upgrade_target ? 'aap-plan-card-upgrade' : ''; ?>" style="border: 2px solid <?php echo esc_attr($card_border); ?>; border-radius: 12px; padding: 0; background: #fff; position: relative; box-shadow: <?php echo esc_attr($card_shadow); ?>; overflow: hidden; transition: all 0.3s ease;">
                        <?php if ($is_current_card): ?>
                            <div style="position: absolute; top: 15px; right: 15px; background: #dc3545; color: white; padding: 6px 16px; border-radius: 20px; font-size: 11px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; z-index: 10; box-shadow: 0 2px 6px rgba(220, 53, 69, 0.3);">
                                <?php _e('Current', 'localnewsin-ask-a-pro'); ?>
                            </div>
                        <?php elseif ($is_upgrade_target): ?>
                            <div style="position: absolute; top: 15px; right: 15px; background: #059669; color: white; padding: 6px 16px; border-radius: 20px; font-size: 11px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; z-index: 10; box-shadow: 0 2px 6px rgba(5, 150, 105, 0.35);">
                                <?php _e('Upgrade', 'localnewsin-ask-a-pro'); ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Plan Header -->
                        <div style="background: <?php echo esc_attr($header_bg); ?>; padding: 25px; border-bottom: 1px solid <?php echo esc_attr($header_border); ?>;">
                            <h3 style="margin: 0 0 12px 0; font-size: 22px; font-weight: 600; color: #1d2327;"><?php echo esc_html($plan['name']); ?></h3>
                            <div style="font-size: 42px; font-weight: bold; color: #dc3545; margin: 10px 0; line-height: 1;">
                                $<?php echo number_format($plan['price'], 0); ?> <span style="font-size: 18px; color: #6b7280; font-weight: normal;">/month</span>
                            </div>
                            <p style="color: #6b7280; margin: 15px 0 0 0; font-size: 14px; line-height: 1.5;"><?php echo esc_html($plan['description']); ?></p>
                        </div>
                        
                        <!-- Plan Features -->
                        <div style="padding: 25px;">
                            <ul style="list-style: none; padding: 0; margin: 0;">
                                <?php foreach ($plan['features'] as $feature): ?>
                                    <li style="padding: 12px 0; border-bottom: 1px solid #f3f4f6; display: flex; align-items: center; font-size: 14px; color: #374151;">
                                        <span style="color: #4CAF50; margin-right: 12px; font-size: 20px; font-weight: bold; flex-shrink: 0;">✓</span>
                                        <span><?php echo esc_html(ucfirst($feature)); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        
                        <!-- Plan Footer -->
                        <div style="padding: 0 25px 25px 25px;">
                            <?php if ($is_current_card): ?>
                                <button disabled style="width: 100%; padding: 14px; background: #e5e7eb; color: #6b7280; border: none; border-radius: 6px; cursor: not-allowed; font-size: 15px; font-weight: 600; margin-top: 10px;">
                                    <?php _e('Current Plan', 'localnewsin-ask-a-pro'); ?>
                                </button>
                            <?php elseif ($is_downgrade_target): ?>
                                <button type="button" disabled title="<?php esc_attr_e('This tier is below your current membership.', 'localnewsin-ask-a-pro'); ?>" style="width: 100%; padding: 14px; background: #f3f4f6; color: #9ca3af; border: 1px dashed #d1d5db; border-radius: 6px; cursor: not-allowed; font-size: 15px; font-weight: 600; margin-top: 10px;">
                                    <?php _e('Lower tier — use Billing Portal to change down', 'localnewsin-ask-a-pro'); ?>
                                </button>
                                <p style="margin: 10px 0 0 0; font-size: 12px; color: #6b7280; text-align: center;">
                                    <?php _e('Upgrades use Checkout below; downgrades are safest via Stripe Customer Portal.', 'localnewsin-ask-a-pro'); ?>
                                </p>
                            <?php elseif ($is_upgrade_target): ?>
                                <button class="aap-purchase-plan-button aap-button aap-button-primary aap-upgrade-plan-button" 
                                        data-plan="<?php echo esc_attr($plan_type); ?>"
                                        data-upgrade="1"
                                        style="width: 100%; padding: 14px; margin-top: 10px; cursor: pointer; font-size: 15px; font-weight: 600; border-radius: 6px; transition: all 0.3s ease; background: #059669; border-color: #059669;">
                                    <?php
                                    printf(
                                        /* translators: %s: plan name */
                                        esc_html__('Upgrade to %s', 'localnewsin-ask-a-pro'),
                                        esc_html($plan['name'])
                                    );
                                    ?>
                                </button>
                            <?php else: ?>
                                <button class="aap-purchase-plan-button aap-button aap-button-primary" 
                                        data-plan="<?php echo esc_attr($plan_type); ?>" 
                                        style="width: 100%; padding: 14px; margin-top: 10px; cursor: pointer; font-size: 15px; font-weight: 600; border-radius: 6px; transition: all 0.3s ease;">
                                    <?php _e('Purchase Plan', 'localnewsin-ask-a-pro'); ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render locked feature message
     */
    private function render_locked_feature($feature_name, $subscription) {
        $feature_labels = array(
            'business-info' => __('Business Information', 'localnewsin-ask-a-pro'),
            'reports' => __('Reports', 'localnewsin-ask-a-pro')
        );
        $label = isset($feature_labels[$feature_name]) ? $feature_labels[$feature_name] : ucfirst($feature_name);
        ?>
        <div class="aap-dashboard-tab">
            <div class="aap-alert aap-alert-warning" style="text-align: center; padding: 40px;">
                <div style="font-size: 64px; margin-bottom: 20px;">🔒</div>
                <h2 style="margin: 0 0 15px 0;"><?php printf(__('%s is Locked', 'localnewsin-ask-a-pro'), $label); ?></h2>
                <p style="font-size: 18px; margin-bottom: 30px;">
                    <?php _e('Purchase a subscription plan to unlock this feature.', 'localnewsin-ask-a-pro'); ?>
                </p>
                <a href="?tab=plans" class="aap-button aap-button-primary" style="display: inline-block; padding: 15px 30px; font-size: 16px; text-decoration: none;">
                    <?php _e('View Plans', 'localnewsin-ask-a-pro'); ?>
                </a>
            </div>
        </div>
        <?php
    }
    
    /**
     * Billing tab URL (Stripe portal return / reload target).
     *
     * @return string
     */
    private function get_dashboard_billing_tab_url() {
        $dashboard_page_id = absint(get_option('aap_dashboard_page_id', 0));
        if ($dashboard_page_id > 0) {
            return add_query_arg('tab', 'billing', get_permalink($dashboard_page_id));
        }
        $pages = get_pages(array('post_status' => 'publish'));
        foreach ($pages as $page) {
            if (has_shortcode($page->post_content, 'ask_a_pro_dashboard')) {
                return add_query_arg('tab', 'billing', get_permalink($page->ID));
            }
        }
        return add_query_arg(array('tab' => 'billing'), home_url('/'));
    }
    
    /**
     * AJAX: Cancel subscription (end-of-period; Stripe cancel_at_period_end)
     */
    private function ajax_cancel_subscription($subscriber) {
        $subscription_manager = new AAP_Subscription_Manager();
        $subscription = $subscription_manager->get_active_subscription($subscriber->id);
        
        if (!$subscription) {
            wp_send_json_error(array('message' => __('No active subscription found.', 'localnewsin-ask-a-pro')));
        }
        
        if (!in_array($subscription->status, array('active', 'past_due'), true)) {
            wp_send_json_error(array(
                'message' => __('This subscription is already set to end or cannot be cancelled here. Use billing plans if you need a new subscription.', 'localnewsin-ask-a-pro'),
            ));
        }
        
        $stripe_handler = new AAP_Stripe_Handler();
        
        if (!empty($subscription->stripe_subscription_id)) {
            $updated = $stripe_handler->cancel_subscription_at_period_end($subscription->stripe_subscription_id);
            if (!$updated) {
                wp_send_json_error(array(
                    'message' => __('We could not reach Stripe to cancel your renewal. Please try again or use the billing portal.', 'localnewsin-ask-a-pro'),
                ));
            }
            
            $stripe_handler->sync_wp_subscription_row_from_stripe($updated);
            
            global $wpdb;
            $table = $wpdb->prefix . 'ask_a_pro_subscriptions';
            $wpdb->update(
                $table,
                array(
                    'cancelled_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ),
                array('id' => $subscription->id),
                array('%s', '%s'),
                array('%d')
            );
            
            $expires_ts = isset($updated['current_period_end']) ? (int) $updated['current_period_end'] : 0;
            $expires_date = $expires_ts
                ? date_i18n(get_option('date_format'), $expires_ts)
                : __('the end of your billing period', 'localnewsin-ask-a-pro');
            
            wp_send_json_success(array(
                'message' => sprintf(
                    __('Your plan will not renew. You keep full access until %s.', 'localnewsin-ask-a-pro'),
                    $expires_date
                ),
            ));
            return;
        }
        
        // Admin-created subscription without Stripe: local cancel only
        $subscription_manager->cancel_subscription($subscription->id);
        
        $expires_date = $subscription->expires_at
            ? date_i18n(get_option('date_format'), strtotime($subscription->expires_at))
            : __('the end of your billing period', 'localnewsin-ask-a-pro');
        
        wp_send_json_success(array(
            'message' => sprintf(__('Your subscription has been cancelled. Access continues until %s.', 'localnewsin-ask-a-pro'), $expires_date),
        ));
    }
    
    /**
     * AJAX: Resume auto-renew (undo cancel-at-period-end) without running Checkout again when possible.
     */
    public function ajax_resume_subscription() {
        check_ajax_referer('aap_dashboard_nonce', 'nonce');
        
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('You must be logged in.', 'localnewsin-ask-a-pro')));
        }
        
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user(get_current_user_id());
        if (!$subscriber) {
            wp_send_json_error(array('message' => __('Unable to load your account.', 'localnewsin-ask-a-pro')));
        }
        
        $subscription_manager = new AAP_Subscription_Manager();
        $subscription = $subscription_manager->get_active_subscription($subscriber->id);
        
        if (!$subscription || empty($subscription->stripe_subscription_id)) {
            wp_send_json_error(array(
                'message' => __('Your account has no Stripe subscription ID on file. Use Billing & Invoices → Open billing portal, or contact support so we can link your subscription.', 'localnewsin-ask-a-pro'),
                'error_code' => 'missing_stripe_subscription',
            ));
            return;
        }
        
        $stripe_handler = new AAP_Stripe_Handler();
        $resolution = $stripe_handler->resolve_subscription_resume_or_restart($subscription->stripe_subscription_id);
        
        switch ($resolution['outcome']) {
            case 'resumed':
                $sub = isset($resolution['subscription']) && is_array($resolution['subscription'])
                    ? $resolution['subscription']
                    : array();
                wp_send_json_success(array(
                    'resumed' => true,
                    'message' => $stripe_handler->get_resume_restored_message($sub),
                ));
                return;
                
            case 'already_renewing':
                $sub = isset($resolution['subscription']) && is_array($resolution['subscription'])
                    ? $resolution['subscription']
                    : array();
                wp_send_json_success(array(
                    'already_active' => true,
                    'message' => $stripe_handler->get_already_renewing_message($sub),
                ));
                return;
                
            case 'needs_new_subscription':
                $reason = isset($resolution['checkout_reason']) ? $resolution['checkout_reason'] : 'subscription_ended';
                $msg = ($reason === 'subscription_not_resumable')
                    ? __('This subscription cannot be resumed automatically. Subscribe again via Checkout, or try Open billing portal.', 'localnewsin-ask-a-pro')
                    : __('Your previous Stripe subscription has ended. The next step opens Checkout for a new subscription; Stripe may charge you for the new billing period.', 'localnewsin-ask-a-pro');
                wp_send_json_success(array(
                    'needs_checkout' => true,
                    'checkout_reason' => $reason,
                    'message' => $msg,
                ));
                return;
                
            case 'retrieve_failed':
                wp_send_json_error(array(
                    'message' => __('We could not reach Stripe. Retry shortly or use Billing & Invoices → Open billing portal.', 'localnewsin-ask-a-pro'),
                    'error_code' => 'stripe_retrieve_failed',
                ));
                return;
                
            case 'resume_failed':
            default:
                wp_send_json_error(array(
                    'message' => __('Stripe could not turn auto-renew back on. Try Open billing portal or contact support.', 'localnewsin-ask-a-pro'),
                    'error_code' => 'resume_api_failed',
                ));
                return;
        }
    }
    
    /**
     * AJAX: Redirect member to Stripe Customer Billing Portal.
     */
    public function ajax_stripe_billing_portal() {
        check_ajax_referer('aap_dashboard_nonce', 'nonce');
        
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('You must be logged in.', 'localnewsin-ask-a-pro')));
        }
        
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user(get_current_user_id());
        if (!$subscriber) {
            wp_send_json_error(array('message' => __('Unable to load your account.', 'localnewsin-ask-a-pro')));
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'ask_a_pro_subscriptions';
        $customer_row = $wpdb->get_row($wpdb->prepare(
            "SELECT stripe_customer_id FROM $table WHERE subscriber_id = %d AND stripe_customer_id IS NOT NULL AND stripe_customer_id != '' ORDER BY id DESC LIMIT 1",
            $subscriber->id
        ));
        
        $customer_id = $customer_row && !empty($customer_row->stripe_customer_id)
            ? $customer_row->stripe_customer_id
            : '';
        
        if ($customer_id === '') {
            wp_send_json_error(array(
                'message' => __('No Stripe billing profile is on file yet. Subscribe once through Checkout, then you can use the billing portal.', 'localnewsin-ask-a-pro'),
            ));
        }
        
        $stripe_handler = new AAP_Stripe_Handler();
        $session = $stripe_handler->create_billing_portal_session($customer_id, $this->get_dashboard_billing_tab_url());
        
        if (!$session || empty($session['url'])) {
            wp_send_json_error(array(
                'message' => __('Could not open the billing portal. Confirm Stripe Customer Portal is enabled in your Stripe Dashboard (Settings → Billing → Customer portal).', 'localnewsin-ask-a-pro'),
            ));
        }
        
        wp_send_json_success(array('portal_url' => $session['url']));
    }
    
    /**
     * Convert hex color to RGB
     * 
     * @param string $hex Hex color code
     * @return array RGB values
     */
    private function hex_to_rgb($hex) {
        $hex = str_replace('#', '', $hex);
        if (strlen($hex) == 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return array(
            'r' => hexdec(substr($hex, 0, 2)),
            'g' => hexdec(substr($hex, 2, 2)),
            'b' => hexdec(substr($hex, 4, 2)),
        );
    }
    
    /**
     * Render login and registration forms
     * 
     * @return string HTML for login/register forms
     */
    private function render_login_register_forms() {
        ob_start();
        ?>
        <div class="aap-auth-container" style="max-width: 500px; margin: 40px auto; padding: 20px;">
            <div class="aap-auth-tabs" style="display: flex; border-bottom: 2px solid #e0e0e0; margin-bottom: 30px;">
                <button class="aap-auth-tab aap-auth-tab-active" data-tab="login" style="flex: 1; padding: 15px; background: none; border: none; border-bottom: 3px solid #dc3545; color: #dc3545; font-size: 16px; font-weight: bold; cursor: pointer;">
                    <?php _e('Login', 'localnewsin-ask-a-pro'); ?>
                </button>
                <button class="aap-auth-tab" data-tab="register" style="flex: 1; padding: 15px; background: none; border: none; border-bottom: 3px solid transparent; color: #666; font-size: 16px; font-weight: bold; cursor: pointer;">
                    <?php _e('Register', 'localnewsin-ask-a-pro'); ?>
                </button>
            </div>
            
            <div class="aap-auth-content">
                <!-- Login Form -->
                <div id="aap-login-form" class="aap-auth-form" style="display: block;">
                    <h2 style="margin-bottom: 20px; color: #333;"><?php _e('Login to Your Account', 'localnewsin-ask-a-pro'); ?></h2>
                    <form id="aap-login-form-submit">
                        <input type="hidden" name="action" value="aap_login">
                        <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('aap_login_nonce'); ?>">
                        
                        <div class="aap-form-group" style="margin-bottom: 20px;">
                            <label for="aap-login-email" style="display: block; margin-bottom: 8px; color: #333; font-weight: 500;"><?php _e('Email', 'localnewsin-ask-a-pro'); ?> *</label>
                            <input type="email" id="aap-login-email" name="email" required style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box;">
                        </div>
                        
                        <div class="aap-form-group" style="margin-bottom: 20px;">
                            <label for="aap-login-password" style="display: block; margin-bottom: 8px; color: #333; font-weight: 500;"><?php _e('Password', 'localnewsin-ask-a-pro'); ?> *</label>
                            <input type="password" id="aap-login-password" name="password" required style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box;">
                        </div>
                        
                        <div class="aap-form-group" style="margin-bottom: 20px;">
                            <label class="aap-remember-me-label" style="display: flex; align-items: center; cursor: pointer; user-select: none;">
                                <input type="checkbox" name="remember" value="1" id="aap-remember-me" class="aap-checkbox" style="width: 18px; height: 18px; margin-right: 10px; cursor: pointer; accent-color: #dc3545;">
                                <span style="color: #666; font-size: 14px; line-height: 1.5;"><?php _e('Remember me', 'localnewsin-ask-a-pro'); ?></span>
                            </label>
                        </div>
                        
                        <div id="aap-login-message" style="margin-bottom: 15px; padding: 10px; border-radius: 4px; display: none;"></div>
                        
                        <button type="submit" class="aap-submit-button" style="width: 100%; padding: 14px; background-color: #dc3545; color: white; border: none; border-radius: 4px; font-size: 16px; font-weight: bold; cursor: pointer; transition: background-color 0.3s;">
                            <?php _e('Login', 'localnewsin-ask-a-pro'); ?>
                        </button>
                    </form>
                </div>
                
                <!-- Registration Form -->
                <div id="aap-register-form" class="aap-auth-form" style="display: none;">
                    <h2 style="margin-bottom: 20px; color: #333;"><?php _e('Create Your Account', 'localnewsin-ask-a-pro'); ?></h2>
                    <p style="margin-bottom: 20px; color: #666; font-size: 14px;">
                        <?php _e('Sign up for free and explore our plans. You can upgrade anytime to unlock premium features.', 'localnewsin-ask-a-pro'); ?>
                    </p>
                    <form id="aap-register-form-submit">
                        <input type="hidden" name="action" value="aap_process_signup">
                        <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('aap_signup_nonce'); ?>">
                        
                        <div class="aap-form-group" style="margin-bottom: 20px;">
                            <label for="aap-register-email" style="display: block; margin-bottom: 8px; color: #333; font-weight: 500;"><?php _e('Email', 'localnewsin-ask-a-pro'); ?> *</label>
                            <input type="email" id="aap-register-email" name="email" required style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box;">
                        </div>
                        
                        <div class="aap-form-group" style="margin-bottom: 20px;">
                            <label for="aap-register-first-name" style="display: block; margin-bottom: 8px; color: #333; font-weight: 500;"><?php _e('First Name', 'localnewsin-ask-a-pro'); ?></label>
                            <input type="text" id="aap-register-first-name" name="first_name" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box;">
                        </div>
                        
                        <div class="aap-form-group" style="margin-bottom: 20px;">
                            <label for="aap-register-last-name" style="display: block; margin-bottom: 8px; color: #333; font-weight: 500;"><?php _e('Last Name', 'localnewsin-ask-a-pro'); ?></label>
                            <input type="text" id="aap-register-last-name" name="last_name" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box;">
                        </div>
                        
                        <div class="aap-form-group" style="margin-bottom: 20px;">
                            <label for="aap-register-phone" style="display: block; margin-bottom: 8px; color: #333; font-weight: 500;"><?php _e('Phone', 'localnewsin-ask-a-pro'); ?></label>
                            <input type="tel" id="aap-register-phone" name="phone" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box;">
                        </div>
                        
                        <div class="aap-form-group" style="margin-bottom: 20px;">
                            <label for="aap-register-password" style="display: block; margin-bottom: 8px; color: #333; font-weight: 500;"><?php _e('Password', 'localnewsin-ask-a-pro'); ?> *</label>
                            <input type="password" id="aap-register-password" name="password" required minlength="8" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box;">
                            <small style="color: #666; font-size: 12px; display: block; margin-top: 5px;"><?php _e('Minimum 8 characters', 'localnewsin-ask-a-pro'); ?></small>
                        </div>
                        
                        <div class="aap-form-group" style="margin-bottom: 20px;">
                            <label for="aap-register-password-confirm" style="display: block; margin-bottom: 8px; color: #333; font-weight: 500;"><?php _e('Confirm Password', 'localnewsin-ask-a-pro'); ?> *</label>
                            <input type="password" id="aap-register-password-confirm" name="password_confirm" required minlength="8" style="width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box;">
                        </div>
                        
                        <div id="aap-register-message" style="margin-bottom: 15px; padding: 10px; border-radius: 4px; display: none;"></div>
                        
                        <button type="submit" class="aap-submit-button" style="width: 100%; padding: 14px; background-color: #dc3545; color: white; border: none; border-radius: 4px; font-size: 16px; font-weight: bold; cursor: pointer; transition: background-color 0.3s;">
                            <?php _e('Create Account', 'localnewsin-ask-a-pro'); ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        
        <style>
            .aap-auth-tab:hover {
                color: #dc3545 !important;
            }
            .aap-submit-button:hover {
                background-color: #c82333 !important;
            }
            .aap-submit-button:disabled {
                background-color: #ccc !important;
                cursor: not-allowed !important;
            }
            .aap-message-success {
                background-color: #d4edda;
                color: #155724;
                border: 1px solid #c3e6cb;
            }
            .aap-message-error {
                background-color: #f8d7da;
                color: #721c24;
                border: 1px solid #f5c6cb;
            }
            /* Checkbox styling */
            .aap-remember-me-label {
                display: flex !important;
                align-items: center !important;
                cursor: pointer !important;
                user-select: none !important;
            }
            .aap-checkbox {
                width: 18px !important;
                height: 18px !important;
                margin-right: 10px !important;
                cursor: pointer !important;
                accent-color: #dc3545 !important;
                flex-shrink: 0 !important;
            }
            .aap-checkbox:focus {
                outline: 2px solid rgba(220, 53, 69, 0.3);
                outline-offset: 2px;
            }
            /* Better alignment for checkbox label */
            .aap-remember-me-label span {
                display: inline-block;
                vertical-align: middle;
                line-height: 1.5;
            }
        </style>
        
        <script>
        jQuery(document).ready(function($) {
            // Tab switching
            $('.aap-auth-tab').on('click', function() {
                var tab = $(this).data('tab');
                
                // Update tabs
                $('.aap-auth-tab').removeClass('aap-auth-tab-active').css({
                    'border-bottom-color': 'transparent',
                    'color': '#666'
                });
                $(this).addClass('aap-auth-tab-active').css({
                    'border-bottom-color': '#dc3545',
                    'color': '#dc3545'
                });
                
                // Show/hide forms
                $('.aap-auth-form').hide();
                $('#aap-' + tab + '-form').show();
                
                // Clear messages
                $('#aap-login-message, #aap-register-message').hide().removeClass('aap-message-success aap-message-error');
            });
            
            // Login form submission
            $('#aap-login-form-submit').on('submit', function(e) {
                e.preventDefault();
                
                var form = $(this);
                var submitButton = form.find('button[type="submit"]');
                var messageDiv = $('#aap-login-message');
                var originalText = submitButton.text();
                
                // Disable form
                form.addClass('aap-loading');
                submitButton.prop('disabled', true).text('<?php echo esc_js(__('Logging in...', 'localnewsin-ask-a-pro')); ?>');
                messageDiv.hide().removeClass('aap-message-success aap-message-error');
                
                // Get form data
                var formData = {
                    action: 'aap_login',
                    nonce: '<?php echo wp_create_nonce('aap_login_nonce'); ?>',
                    email: $('#aap-login-email').val(),
                    password: $('#aap-login-password').val(),
                    remember: form.find('input[name="remember"]').is(':checked') ? 1 : 0
                };
                
                // Submit via AJAX
                $.ajax({
                    url: '<?php echo admin_url('admin-ajax.php'); ?>',
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        if (response.success) {
                            messageDiv.removeClass('aap-message-error').addClass('aap-message-success').text(response.data.message || '<?php echo esc_js(__('Login successful! Redirecting...', 'localnewsin-ask-a-pro')); ?>').show();
                            // Reload page after short delay
                            setTimeout(function() {
                                window.location.reload();
                            }, 1000);
                        } else {
                            messageDiv.removeClass('aap-message-success').addClass('aap-message-error').text(response.data.message || '<?php echo esc_js(__('Login failed. Please try again.', 'localnewsin-ask-a-pro')); ?>').show();
                            form.removeClass('aap-loading');
                            submitButton.prop('disabled', false).text(originalText);
                        }
                    },
                    error: function() {
                        messageDiv.removeClass('aap-message-success').addClass('aap-message-error').text('<?php echo esc_js(__('An error occurred. Please try again.', 'localnewsin-ask-a-pro')); ?>').show();
                        form.removeClass('aap-loading');
                        submitButton.prop('disabled', false).text(originalText);
                    }
                });
            });
            
            // Registration form submission (reuse existing handler from public.js)
            $('#aap-register-form-submit').on('submit', function(e) {
                e.preventDefault();
                
                var form = $(this);
                var submitButton = form.find('button[type="submit"]');
                var messageDiv = $('#aap-register-message');
                var originalText = submitButton.text();
                
                // Get password values
                var password = $('#aap-register-password').val();
                var passwordConfirm = $('#aap-register-password-confirm').val();
                
                // Client-side validation
                if (!password || password.length < 8) {
                    messageDiv.removeClass('aap-message-success').addClass('aap-message-error').text('<?php echo esc_js(__('Password must be at least 8 characters long.', 'localnewsin-ask-a-pro')); ?>').show();
                    return false;
                }
                
                if (password !== passwordConfirm) {
                    messageDiv.removeClass('aap-message-success').addClass('aap-message-error').text('<?php echo esc_js(__('Passwords do not match. Please try again.', 'localnewsin-ask-a-pro')); ?>').show();
                    return false;
                }
                
                // Disable form
                form.addClass('aap-loading');
                submitButton.prop('disabled', true).text('<?php echo esc_js(__('Creating Account...', 'localnewsin-ask-a-pro')); ?>');
                messageDiv.hide().removeClass('aap-message-success aap-message-error');
                
                // Get form data
                var formData = {
                    action: 'aap_process_signup',
                    nonce: '<?php echo wp_create_nonce('aap_signup_nonce'); ?>',
                    email: $('#aap-register-email').val(),
                    first_name: $('#aap-register-first-name').val(),
                    last_name: $('#aap-register-last-name').val(),
                    phone: $('#aap-register-phone').val(),
                    password: password,
                    password_confirm: passwordConfirm
                };
                
                // Submit via AJAX
                $.ajax({
                    url: '<?php echo admin_url('admin-ajax.php'); ?>',
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        if (response.success) {
                            messageDiv.removeClass('aap-message-error').addClass('aap-message-success').text(response.data.message || '<?php echo esc_js(__('Account created successfully! Redirecting...', 'localnewsin-ask-a-pro')); ?>').show();
                            // Reload page after short delay
                            setTimeout(function() {
                                window.location.reload();
                            }, 1500);
                        } else {
                            messageDiv.removeClass('aap-message-success').addClass('aap-message-error').text(response.data.message || '<?php echo esc_js(__('Registration failed. Please try again.', 'localnewsin-ask-a-pro')); ?>').show();
                            form.removeClass('aap-loading');
                            submitButton.prop('disabled', false).text(originalText);
                        }
                    },
                    error: function() {
                        messageDiv.removeClass('aap-message-success').addClass('aap-message-error').text('<?php echo esc_js(__('An error occurred. Please try again.', 'localnewsin-ask-a-pro')); ?>').show();
                        form.removeClass('aap-loading');
                        submitButton.prop('disabled', false).text(originalText);
                    }
                });
            });
        });
        </script>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Handle login AJAX request
     */
    public function handle_login() {
        // Verify nonce
        if (!check_ajax_referer('aap_login_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => __('Security verification failed. Please refresh the page and try again.', 'localnewsin-ask-a-pro')));
        }
        
        $email = sanitize_email($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']) && $_POST['remember'] == '1';
        
        if (empty($email) || empty($password)) {
            wp_send_json_error(array('message' => __('Email and password are required.', 'localnewsin-ask-a-pro')));
        }
        
        // Attempt login
        $user = wp_authenticate($email, $password);
        
        if (is_wp_error($user)) {
            // Don't reveal which field is wrong for security
            wp_send_json_error(array('message' => __('Invalid email or password. Please try again.', 'localnewsin-ask-a-pro')));
        }
        
        // Log the user in - no role checking, just verify credentials
        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID, $remember);
        
        // Get dashboard URL
        $dashboard_page_id = get_option('aap_dashboard_page_id', 0);
        if ($dashboard_page_id > 0) {
            $dashboard_url = get_permalink($dashboard_page_id);
        } else {
            // Fallback: Try to find a page with the dashboard shortcode
            $pages = get_pages(array('post_status' => 'publish'));
            $dashboard_url = home_url();
            foreach ($pages as $page) {
                if (has_shortcode($page->post_content, 'ask_a_pro_dashboard')) {
                    $dashboard_url = get_permalink($page->ID);
                    break;
                }
            }
        }
        
        wp_send_json_success(array(
            'message' => __('Login successful! Redirecting to your dashboard...', 'localnewsin-ask-a-pro'),
            'dashboard_url' => $dashboard_url
        ));
    }
}
