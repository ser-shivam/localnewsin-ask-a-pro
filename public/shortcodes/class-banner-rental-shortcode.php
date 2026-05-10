<?php
/**
 * Banner rental shortcode class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Banner rental booking shortcode
 */
class AAP_Banner_Rental_Shortcode {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_shortcode('ask_a_pro_banner_rental', array($this, 'render_rental_form'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
    }
    
    /**
     * Render banner rental booking form
     */
    public function render_rental_form($atts) {
        $atts = shortcode_atts(array(
            'title' => __('Rent a Banner Advertisement', 'localnewsin-ask-a-pro')
        ), $atts);
        
        // Get available cities
        $available_cities = get_option('aap_available_cities', array());
        if (empty($available_cities)) {
            return '<div class="aap-alert aap-alert-warning"><p>' . __('No cities are available for banner rentals. Please contact the administrator.', 'localnewsin-ask-a-pro') . '</p></div>';
        }
        
        ob_start();
        ?>
        <div class="aap-banner-rental-container">
            <h2 class="aap-rental-title"><?php echo esc_html($atts['title']); ?></h2>
            
            <form id="aap-banner-rental-form" class="aap-rental-form">
                <input type="hidden" name="action" value="aap_process_banner_purchase">
                <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('aap_signup_nonce'); ?>">
                
                <!-- Step 1: City Selection -->
                <div class="aap-rental-step" data-step="1">
                    <h3><?php _e('Step 1: Select City', 'localnewsin-ask-a-pro'); ?></h3>
                    <div class="aap-form-group">
                        <label for="rental-city"><?php _e('City', 'localnewsin-ask-a-pro'); ?> *</label>
                        <select id="rental-city" name="city" class="aap-form-control" required>
                            <option value=""><?php _e('-- Select a City --', 'localnewsin-ask-a-pro'); ?></option>
                            <?php foreach ($available_cities as $city): ?>
                                <option value="<?php echo esc_attr($city); ?>"><?php echo esc_html($city); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="button" class="aap-button aap-button-primary aap-next-step" data-next="2">
                        <?php _e('Next', 'localnewsin-ask-a-pro'); ?>
                    </button>
                </div>
                
                <!-- Step 2: Advertisement Place Selection -->
                <div class="aap-rental-step" data-step="2" style="display: none;">
                    <h3><?php _e('Step 2: Select Advertisement Place', 'localnewsin-ask-a-pro'); ?></h3>
                    <div class="aap-form-group">
                        <label><?php _e('Choose an Advertisement Place', 'localnewsin-ask-a-pro'); ?> *</label>
                        <p class="description"><?php _e('Select the advertisement place you want to rent. Prices shown are for the selected city.', 'localnewsin-ask-a-pro'); ?></p>
                        <div id="aap-places-loading" style="text-align: center; padding: 20px; display: none;">
                            <span class="spinner is-active"></span>
                            <?php _e('Loading places...', 'localnewsin-ask-a-pro'); ?>
                        </div>
                        <div id="aap-places-error" class="aap-alert aap-alert-error" style="display: none;"></div>
                        <div id="aap-places-list" class="aap-banner-type-options" style="display: none;">
                            <!-- Places will be loaded via AJAX -->
                        </div>
                        <input type="hidden" id="selected-place-id" name="place_id" value="">
                    </div>
                    
                    <div class="aap-step-actions">
                        <button type="button" class="aap-button aap-button-secondary aap-prev-step" data-prev="1">
                            <?php _e('Previous', 'localnewsin-ask-a-pro'); ?>
                        </button>
                        <button type="button" class="aap-button aap-button-primary aap-next-step" data-next="3" id="continue-to-calendar" disabled>
                            <?php _e('Next', 'localnewsin-ask-a-pro'); ?>
                        </button>
                    </div>
                </div>
                
                <!-- Step 3: Interactive Calendar Selection -->
                <div class="aap-rental-step" data-step="3" style="display: none;">
                    <h3><?php _e('Step 3: Select Booking Dates', 'localnewsin-ask-a-pro'); ?></h3>
                    <div class="aap-form-group">
                        <label for="aap-date-range-picker"><?php _e('Select Your Booking Period', 'localnewsin-ask-a-pro'); ?> *</label>
                        <p class="description"><?php _e('Select your start and end dates using the calendar. Booked dates are marked in red and cannot be selected.', 'localnewsin-ask-a-pro'); ?></p>
                        <div id="aap-calendar-container" class="aap-calendar-container">
                            <div id="aap-availability-loading" style="text-align: center; padding: 40px; display: none;">
                                <span class="spinner is-active" style="float: none; margin: 0 auto;"></span>
                                <p><?php _e('Loading calendar and availability...', 'localnewsin-ask-a-pro'); ?></p>
                            </div>
                            <div id="aap-availability-error" class="aap-alert aap-alert-error" style="display: none;"></div>
                            <input type="text" id="aap-date-range-picker" class="aap-form-control" placeholder="<?php esc_attr_e('Select start and end dates', 'localnewsin-ask-a-pro'); ?>" style="max-width: 400px; cursor: pointer;" readonly>
                        </div>
                        <input type="hidden" id="booking-start-date" name="booking_start_date" value="">
                        <input type="hidden" id="booking-end-date" name="booking_end_date" value="">
                        <div id="selected-dates-display" style="margin-top: 20px; padding: 15px; background: #f0f7fc; border: 1px solid #0073aa; border-radius: 6px; display: none;">
                            <strong><?php _e('Selected Period:', 'localnewsin-ask-a-pro'); ?></strong>
                            <span id="selected-dates-text" style="display: block; margin-top: 8px; font-size: 16px;"></span>
                            <div id="total-price-display" style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #ddd; font-size: 20px; color: #0073aa;">
                                <strong><?php _e('Total Price:', 'localnewsin-ask-a-pro'); ?> $<span id="total-price-amount">0.00</span></strong>
                            </div>
                        </div>
                    </div>
                    <div class="aap-step-actions">
                        <button type="button" class="aap-button aap-button-secondary aap-prev-step" data-prev="2">
                            <?php _e('Previous', 'localnewsin-ask-a-pro'); ?>
                        </button>
                        <button type="button" class="aap-button aap-button-primary aap-next-step" data-next="4" id="continue-to-details" disabled>
                            <?php _e('Next', 'localnewsin-ask-a-pro'); ?>
                        </button>
                    </div>
                </div>
                
                <!-- Step 4: Banner Details -->
                <div class="aap-rental-step" data-step="4" style="display: none;">
                    <h3><?php _e('Step 4: Banner Details', 'localnewsin-ask-a-pro'); ?></h3>
                    <div class="aap-form-group">
                        <label for="banner-title"><?php _e('Banner Title (Optional)', 'localnewsin-ask-a-pro'); ?></label>
                        <input type="text" id="banner-title" name="title" class="aap-form-control" placeholder="<?php esc_attr_e('Enter a title for your banner', 'localnewsin-ask-a-pro'); ?>">
                    </div>
                    <div class="aap-form-group">
                        <label for="banner-image-url"><?php _e('Banner Image URL', 'localnewsin-ask-a-pro'); ?> (<?php _e('Optional', 'localnewsin-ask-a-pro'); ?>)</label>
                        <input type="url" id="banner-image-url" name="image_url" class="aap-form-control" placeholder="https://example.com/banner.jpg">
                        <p class="description"><?php _e('Enter the full URL of your banner image. You can add this later from the "My Banners" section. Recommended size: 728x90 for top banners, 300x250 for side banners.', 'localnewsin-ask-a-pro'); ?></p>
                    </div>
                    <div class="aap-form-group">
                        <label for="banner-link-url"><?php _e('Link URL (Optional)', 'localnewsin-ask-a-pro'); ?></label>
                        <input type="url" id="banner-link-url" name="link_url" class="aap-form-control" placeholder="https://example.com">
                        <p class="description"><?php _e('Where users should go when clicking your banner.', 'localnewsin-ask-a-pro'); ?></p>
                    </div>
                    <div class="aap-step-actions">
                        <button type="button" class="aap-button aap-button-secondary aap-prev-step" data-prev="3">
                            <?php _e('Previous', 'localnewsin-ask-a-pro'); ?>
                        </button>
                        <button type="button" class="aap-button aap-button-primary aap-next-step" data-next="5">
                            <?php _e('Next', 'localnewsin-ask-a-pro'); ?>
                        </button>
                    </div>
                </div>
                
                <!-- Step 5: User Information -->
                <div class="aap-rental-step" data-step="5" style="display: none;">
                    <h3><?php _e('Step 5: Your Information', 'localnewsin-ask-a-pro'); ?></h3>
                    <?php if (is_user_logged_in()): ?>
                        <?php
                        $current_user = wp_get_current_user();
                        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($current_user->ID);
                        
                        // Get first name with fallbacks
                        $first_name = '';
                        if (!empty($subscriber->first_name)) {
                            $first_name = $subscriber->first_name;
                        } elseif (!empty($current_user->first_name)) {
                            $first_name = $current_user->first_name;
                        } elseif (!empty($current_user->display_name)) {
                            $name_parts = explode(' ', $current_user->display_name);
                            $first_name = $name_parts[0] ?? $current_user->user_login;
                        } else {
                            $first_name = $current_user->user_login;
                        }
                        
                        // Get last name with fallbacks
                        $last_name = '';
                        if (!empty($subscriber->last_name)) {
                            $last_name = $subscriber->last_name;
                        } elseif (!empty($current_user->last_name)) {
                            $last_name = $current_user->last_name;
                        } elseif (!empty($current_user->display_name)) {
                            $name_parts = explode(' ', $current_user->display_name);
                            $last_name = isset($name_parts[1]) ? $name_parts[1] : '';
                        }
                        ?>
                        <div class="aap-alert aap-alert-info">
                            <p><?php printf(__('Logged in as: %s (%s)', 'localnewsin-ask-a-pro'), esc_html($current_user->display_name), esc_html($current_user->user_email)); ?></p>
                        </div>
                        <input type="hidden" name="email" value="<?php echo esc_attr($current_user->user_email); ?>">
                        <input type="hidden" name="first_name" value="<?php echo esc_attr($first_name); ?>">
                        <input type="hidden" name="last_name" value="<?php echo esc_attr($last_name); ?>">
                        <input type="hidden" name="phone" value="<?php echo esc_attr(get_user_meta($current_user->ID, 'phone', true)); ?>">
                    <?php else: ?>
                        <div class="aap-form-group">
                            <label for="rental-email"><?php _e('Email', 'localnewsin-ask-a-pro'); ?> *</label>
                            <input type="email" id="rental-email" name="email" class="aap-form-control" required>
                        </div>
                        <div class="aap-form-row">
                            <div class="aap-form-group">
                                <label for="rental-first-name"><?php _e('First Name', 'localnewsin-ask-a-pro'); ?> *</label>
                                <input type="text" id="rental-first-name" name="first_name" class="aap-form-control" required>
                            </div>
                            <div class="aap-form-group">
                                <label for="rental-last-name"><?php _e('Last Name', 'localnewsin-ask-a-pro'); ?> *</label>
                                <input type="text" id="rental-last-name" name="last_name" class="aap-form-control" required>
                            </div>
                        </div>
                        <div class="aap-form-group">
                            <label for="rental-phone"><?php _e('Phone', 'localnewsin-ask-a-pro'); ?></label>
                            <input type="tel" id="rental-phone" name="phone" class="aap-form-control">
                        </div>
                    <?php endif; ?>
                    <div class="aap-step-actions">
                        <button type="button" class="aap-button aap-button-secondary aap-prev-step" data-prev="4">
                            <?php _e('Previous', 'localnewsin-ask-a-pro'); ?>
                        </button>
                        <button type="submit" class="aap-button aap-button-primary">
                            <span class="dashicons dashicons-cart"></span>
                            <?php _e('Proceed to Payment', 'localnewsin-ask-a-pro'); ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Enqueue scripts and styles
     */
    public function enqueue_scripts() {
        global $post;
        if (is_a($post, 'WP_Post') && has_shortcode($post->post_content, 'ask_a_pro_banner_rental')) {
            // Enqueue Flatpickr CSS and JS (modern, lightweight date range picker)
            wp_enqueue_style('flatpickr', 'https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css', array(), '4.6.13');
            wp_enqueue_script('flatpickr', 'https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.js', array(), '4.6.13', true);
            
            // Stripe.js (loaded once Stripe.js is on the page; required by AAP_UI.checkout()).
            wp_register_script('aap-stripe-js', 'https://js.stripe.com/v3/', array(), null, true);
            wp_enqueue_script('aap-stripe-js');
            
            // Shared AAP_UI module (alert / confirm / toast / Embedded Checkout modal). Lives in
            // dashboard.css / dashboard.js — the dashboard-specific handlers no-op when their
            // selectors aren't on this page, so it's safe to share.
            wp_enqueue_style('aap-dashboard-style', AAP_PLUGIN_URL . 'assets/css/dashboard.css', array(), AAP_VERSION);
            wp_enqueue_script('aap-dashboard-script', AAP_PLUGIN_URL . 'assets/js/dashboard.js', array('jquery', 'aap-stripe-js'), AAP_VERSION, true);
            
            $stripe_publishable_key = (string) get_option('aap_stripe_publishable_key', '');
            wp_localize_script('aap-dashboard-script', 'aapStripe', array(
                'publishableKey'          => $stripe_publishable_key,
                'embeddedCheckoutEnabled' => $stripe_publishable_key !== '',
            ));
            
            wp_enqueue_style('aap-banner-rental-style', AAP_PLUGIN_URL . 'assets/css/banner-rental.css', array(), AAP_VERSION);
            wp_enqueue_script('aap-banner-rental-script', AAP_PLUGIN_URL . 'assets/js/banner-rental.js', array('jquery', 'flatpickr', 'aap-stripe-js', 'aap-dashboard-script'), AAP_VERSION, true);
            
            wp_localize_script('aap-banner-rental-script', 'aapBannerRental', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('aap_signup_nonce')
            ));
        }
    }
}
