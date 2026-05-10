<?php
/**
 * Banner shortcode class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Banner display shortcode
 */
class AAP_Banner_Shortcode {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_shortcode('ask_a_pro_banner', array($this, 'render_banner'));
    }
    
    /**
     * Render banner shortcode
     */
    public function render_banner($atts) {
        $atts = shortcode_atts(array(
            'type' => 'top',
            'position' => null,
            'city' => null
        ), $atts);
        
        $banner_manager = new AAP_Banner_Manager();
        
        // Get banner based on type, position, and city
        $banner = $banner_manager->get_active_banner($atts['type'], $atts['position'], $atts['city']);
        
        if (!$banner) {
            return '';
        }
        
        ob_start();
        ?>
        <div class="aap-banner aap-banner-<?php echo esc_attr($atts['type']); ?>">
            <?php if (!empty($banner->link_url)): ?>
                <a href="<?php echo esc_url($banner->link_url); ?>" target="_blank" rel="nofollow">
            <?php endif; ?>
            
            <?php if (!empty($banner->image_url)): ?>
                <img src="<?php echo esc_url($banner->image_url); ?>" alt="<?php echo esc_attr($banner->title ?? ''); ?>" style="max-width: 100%; height: auto;">
            <?php elseif (!empty($banner->image_id)): ?>
                <?php echo wp_get_attachment_image($banner->image_id, 'full'); ?>
            <?php endif; ?>
            
            <?php if (!empty($banner->link_url)): ?>
                </a>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
