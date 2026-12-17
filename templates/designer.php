<?php
/**
 * Designer template.
 *
 * @var WC_Product $designer_product
 * @var bool       $designer_product_page
 */

if (! defined('ABSPATH')) {
	exit;
}
?>
<?php if (! empty($designer_product_page)) : ?>
	<section class="sbd-product-hero">
		<div class="sbd-product-hero-copy">
			<p class="sbd-product-kicker"><?php esc_html_e('Custom spiritual bracelet experience', 'spiritual-bracelet-designer'); ?></p>
			<h1 class="sbd-product-title"><?php echo esc_html($designer_product->get_name()); ?></h1>
			<?php if ($designer_product->get_short_description()) : ?>
				<div class="sbd-product-description"><?php echo wp_kses_post(wpautop($designer_product->get_short_description())); ?></div>
			<?php endif; ?>
		</div>
	</section>
<?php endif; ?>

<div
	class="sbd-designer-shell<?php echo ! empty($designer_product_page) ? ' is-product-page' : ''; ?>"
	data-product-id="<?php echo esc_attr($designer_product->get_id()); ?>"
	data-product-name="<?php echo esc_attr($designer_product->get_name()); ?>"
></div>