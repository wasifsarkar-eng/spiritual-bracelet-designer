<?php
/**
 * Single product template for designer-enabled products.
 */

defined('ABSPATH') || exit;

get_header('shop');
?>
<main class="sbd-product-template">
	<div class="woocommerce-notices-wrapper sbd-notices-shell">
		<?php wc_print_notices(); ?>
	</div>

	<?php
	while (have_posts()) :
		the_post();

		$product = wc_get_product(get_the_ID());

		if (! $product instanceof WC_Product) {
			continue;
		}

		echo Spiritual_Bracelet_Designer::instance()->render_single_product_designer($product);
	endwhile;
	?>
</main>
<?php

get_footer('shop');
