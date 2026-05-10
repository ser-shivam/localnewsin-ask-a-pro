<?php
/**
 * Signup shortcode class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Signup button shortcode
 */
class AAP_Signup_Shortcode {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_shortcode('ask_a_pro_signup', array($this, 'render_signup'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
    }
    
    /**
     * Render signup shortcode
     */
    public function render_signup($atts) {
        $atts = shortcode_atts(array(
            'button_text' => 'Sign Up',
            'show_modal' => 'true'
        ), $atts);
        
        ob_start();
        ?>
        <div class="aap-signup-container">
            <?php if (!is_user_logged_in()): ?>
                <button id="aap-signup-button" class="aap-signup-button" style="background-color: #dc3545; color: white; padding: 12px 24px; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; font-weight: bold;">
                    <?php echo esc_html($atts['button_text']); ?>
                </button>
                
                <div id="aap-signup-form-modal" class="aap-modal" style="display: none;">
                    <div class="aap-modal-content">
                        <span class="aap-modal-close">&times;</span>
                        <h2><?php _e('Create Your Account', 'localnewsin-ask-a-pro'); ?></h2>
                        <p style="margin-bottom: 20px; color: #666;">
                            <?php _e('Sign up for free and explore our plans. You can upgrade anytime to unlock premium features.', 'localnewsin-ask-a-pro'); ?>
                        </p>
                        <form id="aap-signup-form">
                            <input type="hidden" name="action" value="aap_process_signup">
                            <input type="hidden" name="nonce" value="<?php echo wp_create_nonce('aap_signup_nonce'); ?>">
                            
                            <div class="aap-form-group">
                                <label for="aap-email"><?php _e('Email', 'localnewsin-ask-a-pro'); ?> *</label>
                                <input type="email" id="aap-email" name="email" required>
                            </div>
                            
                            <div class="aap-form-group">
                                <label for="aap-first-name"><?php _e('First Name', 'localnewsin-ask-a-pro'); ?></label>
                                <input type="text" id="aap-first-name" name="first_name">
                            </div>
                            
                            <div class="aap-form-group">
                                <label for="aap-last-name"><?php _e('Last Name', 'localnewsin-ask-a-pro'); ?></label>
                                <input type="text" id="aap-last-name" name="last_name">
                            </div>
                            
                            <div class="aap-form-group">
                                <label for="aap-phone"><?php _e('Phone', 'localnewsin-ask-a-pro'); ?></label>
                                <input type="tel" id="aap-phone" name="phone">
                            </div>
                            
                            <div class="aap-form-group">
                                <label for="aap-password"><?php _e('Password', 'localnewsin-ask-a-pro'); ?> *</label>
                                <input type="password" id="aap-password" name="password" required minlength="8">
                                <small class="aap-field-hint"><?php _e('Minimum 8 characters', 'localnewsin-ask-a-pro'); ?></small>
                            </div>
                            
                            <div class="aap-form-group">
                                <label for="aap-password-confirm"><?php _e('Confirm Password', 'localnewsin-ask-a-pro'); ?> *</label>
                                <input type="password" id="aap-password-confirm" name="password_confirm" required minlength="8">
                            </div>
                            
                            <button type="submit" class="aap-submit-button"><?php _e('Create Account', 'localnewsin-ask-a-pro'); ?></button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <?php
                // User is logged in, show link to dashboard
                $dashboard_page_id = get_option('aap_dashboard_page_id', 0);
                if ($dashboard_page_id > 0) {
                    $dashboard_url = get_permalink($dashboard_page_id);
                } else {
                    $pages = get_pages(array('post_status' => 'publish'));
                    $dashboard_url = home_url();
                    foreach ($pages as $page) {
                        if (has_shortcode($page->post_content, 'ask_a_pro_dashboard')) {
                            $dashboard_url = get_permalink($page->ID);
                            break;
                        }
                    }
                }
                ?>
                <a href="<?php echo esc_url($dashboard_url); ?>" class="aap-signup-button" style="background-color: #dc3545; color: white; padding: 12px 24px; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; font-weight: bold; text-decoration: none; display: inline-block;">
                    <?php _e('Go to Dashboard', 'localnewsin-ask-a-pro'); ?>
                </a>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
    
    
    /**
     * Enqueue scripts and styles
     */
    public function enqueue_scripts() {
        wp_enqueue_style('aap-public-style', AAP_PLUGIN_URL . 'assets/css/public.css', array(), AAP_VERSION);
        wp_enqueue_script('aap-public-script', AAP_PLUGIN_URL . 'assets/js/public.js', array('jquery'), AAP_VERSION, true);
        
        wp_localize_script('aap-public-script', 'aapData', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aap_signup_nonce')
        ));
    }
}
