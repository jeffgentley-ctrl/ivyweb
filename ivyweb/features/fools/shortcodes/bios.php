<?php
/**
 * Shortcode: Bio Directory [ivy_fools_bios]
 * Style: Modern Box Layout with Round Images
 */

add_shortcode('ivy_fools_bios', 'ivy_fools_bios_shortcode');

function ivy_fools_bios_shortcode() {
    $labels = get_option('fool_custom_labels', array_fill(0, 10, ''));
    
    // Check if current user is a Fool and if they have a bio
    $current_user = wp_get_current_user();
    $is_fool = in_array('fools', (array) $current_user->roles);
    $user_has_bio = false;
    
    if ($is_fool && $current_user->ID > 0) {
        $existing_bio = get_posts([
            'post_type' => 'fools_data',
            'author' => $current_user->ID,
            'posts_per_page' => 1
        ]);
        $user_has_bio = !empty($existing_bio);
    }
    
    $query = new WP_Query([
        'post_type'      => 'fools_data',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC'
    ]);

    ob_start(); ?>
    
    <div style="background: #fff; border-radius: 12px; padding: 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin: 20px 0;">
        <h2 style="margin: 0 0 30px 0; padding-bottom: 15px; border-bottom: 2px solid #2271b1; color: #2271b1; font-size: 1.8rem;">Fools Directory</h2>
    
    <style>
        /* Add Bio Banner */
        .ivy-add-bio-banner {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 30px;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .ivy-add-bio-banner h3 {
            margin: 0 0 10px 0;
            color: #fff;
        }
        .ivy-add-bio-banner p {
            margin: 0 0 15px 0;
            opacity: 0.9;
        }
        .ivy-add-bio-btn {
            display: inline-block;
            background: #fff;
            color: #667eea;
            padding: 12px 30px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s;
        }
        .ivy-add-bio-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
            color: #667eea;
        }
        
        /* Directory Container */
        .ivy-bio-directory {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-top: 20px;
        }
        
        /* Responsive - stack on small screens */
        @media (max-width: 768px) {
            .ivy-bio-directory {
                grid-template-columns: 1fr;
            }
        }
        
        /* Profile Card */
        .ivy-bio-card {
            background: #fff;
            border: 1px solid #e0e0e0;
            border-radius: 12px;
            padding: 30px 20px 20px;
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        .ivy-bio-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
            border-color: #2271b1;
        }
        
        /* Round Profile Image */
        .ivy-bio-photo {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            margin: 0 auto 15px;
            overflow: hidden;
            border: 4px solid #f0f0f0;
            transition: border-color 0.3s;
        }
        
        .ivy-bio-card:hover .ivy-bio-photo {
            border-color: #2271b1;
        }
        
        .ivy-bio-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        /* Name */
        .ivy-bio-name {
            font-size: 1.2rem;
            font-weight: 700;
            color: #333;
            margin: 0 0 8px 0;
        }
        
        /* Display Field */
        .ivy-bio-field {
            font-size: 0.95rem;
            color: #666;
            margin-bottom: 15px;
        }
        
        .ivy-bio-field-label {
            font-weight: 600;
            color: #555;
        }
        
        /* Expand Indicator */
        .ivy-expand-hint {
            font-size: 0.85rem;
            color: #2271b1;
            font-weight: 600;
            margin-top: 10px;
        }
        
        /* Expanded Details */
        .ivy-bio-details {
            display: none;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 2px solid #f0f0f0;
            text-align: left;
        }
        
        .ivy-bio-details.expanded {
            display: block;
        }
        
        .ivy-bio-detail-item {
            margin-bottom: 10px;
            font-size: 0.9rem;
            line-height: 1.5;
        }
        
        .ivy-bio-detail-item strong {
            color: #333;
            display: inline-block;
            min-width: 120px;
        }
        
        .ivy-bio-detail-item span {
            color: #666;
        }
        
        /* Empty State */
        .ivy-no-bios {
            text-align: center;
            padding: 60px 20px;
            color: #666;
            font-size: 1.1rem;
        }
    </style>
    
    <?php if ($is_fool && !$user_has_bio) : ?>
        <div class="ivy-add-bio-banner">
            <h3>👋 Welcome to the Team Directory!</h3>
            <p>You haven't created your bio yet. Let everyone know who you are!</p>
            <a href="<?php echo admin_url('post-new.php?post_type=fools_data'); ?>" class="ivy-add-bio-btn">
                ✨ Create My Bio
            </a>
        </div>
    <?php endif; ?>
    
    <div class="ivy-bio-directory">
        <?php if ($query->have_posts()): 
            while($query->have_posts()): $query->the_post(); 
                $pid = get_the_ID();
                $img_url = get_the_post_thumbnail_url($pid, 'medium') ?: 'https://placehold.co/300x300?text=No+Photo';
                
                // Get which field to display on card
                $display_field_index = get_post_meta($pid, '_fool_display_field', true);
                if ($display_field_index === '') $display_field_index = 0;
                
                $display_field_value = get_post_meta($pid, '_fool_field_' . $display_field_index, true);
                $display_field_label = !empty($labels[$display_field_index]) ? $labels[$display_field_index] : '';
        ?>
            <div class="ivy-bio-card" onclick="toggleBioCard(this)">
                <div class="ivy-bio-photo">
                    <img src="<?php echo esc_url($img_url); ?>" alt="<?php the_title(); ?>">
                </div>
                
                <h3 class="ivy-bio-name"><?php the_title(); ?></h3>
                
                <?php if ($display_field_value && $display_field_label) : ?>
                    <div class="ivy-bio-field">
                        <span class="ivy-bio-field-label"><?php echo esc_html($display_field_label); ?>:</span>
                        <?php echo esc_html($display_field_value); ?>
                    </div>
                <?php endif; ?>
                
                <div class="ivy-expand-hint">Click for details ▼</div>
                
                <div class="ivy-bio-details">
                    <?php 
                    // Show all other fields that have values
                    foreach ($labels as $i => $label):
                        if (empty($label)) continue;
                        // Skip the display field since it's already shown
                        if ($i == $display_field_index) continue;
                        
                        $val = get_post_meta($pid, '_fool_field_' . $i, true);
                        if ($val) : ?>
                            <div class="ivy-bio-detail-item">
                                <strong><?php echo esc_html($label); ?>:</strong>
                                <span><?php echo esc_html($val); ?></span>
                            </div>
                        <?php endif;
                    endforeach; 
                    
                    // Show content if exists
                    if (get_the_content()) : ?>
                        <div class="ivy-bio-detail-item" style="margin-top: 15px; padding-top: 15px; border-top: 1px dashed #ddd;">
                            <strong>About:</strong>
                            <div style="margin-top: 5px; font-style: italic;"><?php the_content(); ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php 
            endwhile; 
        else: ?>
            <div class="ivy-no-bios" style="grid-column: 1 / -1;">
                <p>No bios found yet. Be the first to add yours!</p>
            </div>
        <?php endif; 
        wp_reset_postdata(); ?>
    </div>

    </div> <!-- Close container -->

    <script>
        function toggleBioCard(card) {
            const details = card.querySelector('.ivy-bio-details');
            const hint = card.querySelector('.ivy-expand-hint');
            
            if (details.classList.contains('expanded')) {
                details.classList.remove('expanded');
                hint.textContent = 'Click for details ▼';
            } else {
                details.classList.add('expanded');
                hint.textContent = 'Click to close ▲';
            }
        }
    </script>
    <?php return ob_get_clean();
}