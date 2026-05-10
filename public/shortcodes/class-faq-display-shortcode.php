<?php
/**
 * FAQ display shortcode class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * FAQ display shortcode
 */
class AAP_FAQ_Display_Shortcode {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_shortcode('ask_a_pro_faqs', array($this, 'render_faqs'));
    }
    
    /**
     * Render FAQs shortcode
     */
    public function render_faqs($atts) {
        $atts = shortcode_atts(array(
            'subscriber_id' => 0,
            'limit' => 0
        ), $atts);
        
        $subscriber_id = intval($atts['subscriber_id']);
        
        if ($subscriber_id <= 0) {
            return '';
        }
        
        $faq_manager = new AAP_FAQ_Manager();
        $faqs = $faq_manager->get_faqs($subscriber_id, 'published');
        
        if (empty($faqs)) {
            return '';
        }
        
        if ($atts['limit'] > 0) {
            $faqs = array_slice($faqs, 0, intval($atts['limit']));
        }
        
        ob_start();
        ?>
        <div class="aap-faq-display">
            <?php foreach ($faqs as $faq): ?>
                <div class="aap-faq-item">
                    <h3 class="aap-faq-question"><?php echo esc_html($faq->question); ?></h3>
                    <div class="aap-faq-answer">
                        <?php echo wp_kses_post($faq->answer); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
