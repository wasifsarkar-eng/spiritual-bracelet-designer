<?php
/**
 * Plugin Name: Spiritual Bracelet Designer
 * Description: WooCommerce bracelet configurator with an interactive spiritual bracelet designer.
 * Version: 6.1.19
 * Author: Muhammad Wasif
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: spiritual-bracelet-designer
 */

if (! defined('ABSPATH')) {
	exit;
}

if (! class_exists('Spiritual_Bracelet_Designer')) {
	final class Spiritual_Bracelet_Designer {
		private const VERSION = '6.1.19';
		private const META_KEY = '_sbd_configuration';
		private const META_IMAGE_KEY = '_sbd_configuration_image';
		private const CART_KEY = 'sbd_configuration';
		private const GIFT_BOX_PRICE = 5.0;
		private const PRODUCT_META_ENABLED = '_sbd_enable_designer';
		private const NONCE_ACTION = 'sbd_finalize_design';
		private const REST_NAMESPACE = 'spiritual-bracelet-designer/v1';
		private const UPLOAD_SUBDIR = 'sbd-previews';
		private const ACCOUNT_ENDPOINT = 'my-designs';
		private const BEAD_POST_TYPE = 'sbd_bead';
		private const FITMENT_POST_TYPE = 'sbd_fitment';
		private const REQUEST_POST_TYPE = 'sbd_request';
		private const ADMIN_MENU_SLUG = 'sbd-designer';
		private const STAR_SIGN_TAXONOMY = 'sbd_star_sign';
		private const USER_META_DESIGNS = 'sbd_saved_designs';
		private const BEAD_META_PRICE = '_sbd_bead_price';
		private const BEAD_META_ENERGY = '_sbd_bead_energy';
		private const BEAD_META_COLOR = '_sbd_bead_color';
		private const BEAD_META_PREMIUM = '_sbd_bead_premium';
		private const BEAD_META_MENU_TYPE = '_sbd_bead_menu_type';
		private const FITMENT_META_SIZE_ID = '_sbd_fitment_size_id';
		private const FITMENT_META_INCHES = '_sbd_fitment_inches';
		private const FITMENT_META_SLOTS = '_sbd_fitment_slots';
		private const FITMENT_META_TOTAL_SLOTS = '_sbd_fitment_total_slots';
		private const REQUEST_META_PRODUCT_ID = '_sbd_request_product_id';
		private const REQUEST_META_PRODUCT_NAME = '_sbd_request_product_name';
		private const REQUEST_META_SIZE = '_sbd_request_size';
		private const REQUEST_META_EMAIL = '_sbd_request_email';
		private const REQUEST_META_PHONE = '_sbd_request_phone';
		private const REQUEST_META_IS_LOGGED_IN = '_sbd_request_is_logged_in';
		private const REQUEST_META_USER_ID = '_sbd_request_user_id';
		private const REQUEST_META_USER_NAME = '_sbd_request_user_name';
		private const REQUEST_META_BEADS = '_sbd_request_beads';
		private const SPACER_OPTION = 'sbd_spacer_settings';
		private const SPACER_SETTINGS_GROUP = 'sbd_spacer_settings_group';
		private const SPACER_MENU_SLUG = 'sbd-spacers';
		private const SEED_OPTION = 'sbd_beads_seeded';
		private const STAR_SIGNS_OPTION = 'sbd_star_signs_seeded';
		private const FITMENTS_OPTION = 'sbd_fitments_seeded';
		private const MAX_SAVED_DESIGNS = 25;

		/**
		 * Singleton instance.
		 *
		 * @var Spiritual_Bracelet_Designer|null
		 */
		private static $instance = null;

		public static function instance(): Spiritual_Bracelet_Designer {
			if (null === self::$instance) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		public static function activate(): void {
			$instance = self::instance();
			$instance->register_account_endpoint();
			$instance->register_admin_menu();
			$instance->register_bead_post_type();
			$instance->register_fitment_post_type();
			$instance->register_request_post_type();
			$instance->register_star_sign_taxonomy();
			$instance->maybe_seed_star_sign_terms(true);
			$instance->maybe_seed_default_fitments(true);
			$instance->maybe_seed_default_beads(true);
			flush_rewrite_rules();
		}

		public static function deactivate(): void {
			$timestamp = wp_next_scheduled('sbd_cleanup_preview_images');
			if ($timestamp) {
				wp_unschedule_event($timestamp, 'sbd_cleanup_preview_images');
			}

			flush_rewrite_rules();
		}

		private function __construct() {
			add_action('init', array($this, 'register_shortcode'));
			add_action('init', array($this, 'register_account_endpoint'));
			add_action('init', array($this, 'maybe_upgrade_plugin'), 30);
			add_action('admin_menu', array($this, 'register_admin_menu'));
			add_action('admin_init', array($this, 'register_spacer_settings'));
			add_action('init', array($this, 'register_bead_post_type'));
			add_action('init', array($this, 'register_fitment_post_type'));
			add_action('init', array($this, 'register_request_post_type'));
			add_action('init', array($this, 'register_star_sign_taxonomy'));
			add_action('init', array($this, 'maybe_seed_star_sign_terms'), 15);
			add_action('init', array($this, 'maybe_seed_default_fitments'), 18);
			add_action('init', array($this, 'maybe_seed_default_beads'), 20);
			add_action('wp_enqueue_scripts', array($this, 'register_assets'));
			add_action('rest_api_init', array($this, 'register_rest_routes'));
			add_action('add_meta_boxes', array($this, 'register_bead_meta_box'));
			add_action('add_meta_boxes', array($this, 'register_fitment_meta_box'));
			add_action('add_meta_boxes', array($this, 'register_request_meta_box'));
			add_action('save_post_' . self::BEAD_POST_TYPE, array($this, 'save_bead_meta_box'));
			add_action('save_post_' . self::FITMENT_POST_TYPE, array($this, 'save_fitment_meta_box'));
			add_filter('manage_' . self::REQUEST_POST_TYPE . '_posts_columns', array($this, 'filter_request_columns'));
			add_action('manage_' . self::REQUEST_POST_TYPE . '_posts_custom_column', array($this, 'render_request_column'), 10, 2);
			add_filter('manage_edit-' . self::REQUEST_POST_TYPE . '_sortable_columns', array($this, 'sortable_request_columns'));
			add_action('woocommerce_product_options_general_product_data', array($this, 'render_product_checkbox'));
			add_action('woocommerce_process_product_meta', array($this, 'save_product_checkbox'));
			add_filter('template_include', array($this, 'maybe_use_product_template'), 99);
			add_filter('body_class', array($this, 'add_body_class'));

			add_filter('woocommerce_add_cart_item_data', array($this, 'capture_cart_item_data'), 10, 3);
			add_filter('woocommerce_get_item_data', array($this, 'render_cart_item_data'), 10, 2);
			add_action('woocommerce_after_cart_item_name', array($this, 'render_cart_item_image_cart'), 10, 2);
			add_filter('woocommerce_checkout_cart_item_name', array($this, 'render_cart_item_image_checkout'), 10, 2);
			add_action('woocommerce_before_calculate_totals', array($this, 'apply_dynamic_cart_pricing'));
			add_action('woocommerce_checkout_create_order_line_item', array($this, 'persist_order_line_item_meta'), 10, 4);
			add_filter('woocommerce_order_item_get_formatted_meta_data', array($this, 'filter_private_meta_display'), 10, 2);
			add_action('woocommerce_after_order_itemmeta', array($this, 'render_order_item_preview'), 10, 3);
			add_action('woocommerce_order_item_meta_end', array($this, 'render_customer_order_item_preview'), 10, 4);
			add_filter('woocommerce_account_menu_items', array($this, 'add_account_menu_item'));
			add_action('woocommerce_account_' . self::ACCOUNT_ENDPOINT . '_endpoint', array($this, 'render_account_designs'));

			add_action('sbd_cleanup_preview_images', array($this, 'cleanup_preview_images'));
			if (! wp_next_scheduled('sbd_cleanup_preview_images')) {
				wp_schedule_event(time(), 'daily', 'sbd_cleanup_preview_images');
			}
		}

		public function register_shortcode(): void {
			add_shortcode('bracelet_designer', array($this, 'render_shortcode'));
		}

		public function register_account_endpoint(): void {
			add_rewrite_endpoint(self::ACCOUNT_ENDPOINT, EP_ROOT | EP_PAGES);
		}

		public function maybe_upgrade_plugin(): void {
			$stored_version = get_option('sbd_plugin_version', '');

			if (self::VERSION !== $stored_version) {
				flush_rewrite_rules(false);
				update_option('sbd_plugin_version', self::VERSION, false);
			}
		}

		public function register_admin_menu(): void {
			add_menu_page(
				__('Bracelet Designer', 'spiritual-bracelet-designer'),
				__('Bracelet Designer', 'spiritual-bracelet-designer'),
				'manage_options',
				self::ADMIN_MENU_SLUG,
				array($this, 'render_admin_overview_page'),
				'dashicons-admin-customizer',
				58
			);

			add_submenu_page(
				self::ADMIN_MENU_SLUG,
				__('Overview', 'spiritual-bracelet-designer'),
				__('Overview', 'spiritual-bracelet-designer'),
				'manage_options',
				self::ADMIN_MENU_SLUG,
				array($this, 'render_admin_overview_page')
			);

			add_submenu_page(
				self::ADMIN_MENU_SLUG,
				__('Spacers', 'spiritual-bracelet-designer'),
				__('Spacers', 'spiritual-bracelet-designer'),
				'manage_options',
				self::SPACER_MENU_SLUG,
				array($this, 'render_spacer_settings_page')
			);
		}

		public function register_spacer_settings(): void {
			register_setting(
				self::SPACER_SETTINGS_GROUP,
				self::SPACER_OPTION,
				array(
					'type'              => 'array',
					'sanitize_callback' => array($this, 'sanitize_spacer_settings'),
					'default'           => $this->get_spacer_setting_defaults(),
				)
			);
		}

		public function sanitize_spacer_settings($input): array {
			$defaults = $this->get_spacer_setting_defaults();
			$input    = is_array($input) ? $input : array();
			$modes    = $this->get_spacer_pricing_modes();
			$finishes = $this->get_spacer_finishes();
			$mode = isset($input['mode']) ? sanitize_key((string) $input['mode']) : $defaults['mode'];
			$default_finish = isset($input['default']) ? sanitize_key((string) $input['default']) : $defaults['default'];
			$settings = array(
				'mode'    => isset($modes[$mode]) ? $mode : $defaults['mode'],
				'default' => isset($finishes[$default_finish]) ? $default_finish : $defaults['default'],
			);

			foreach (array_keys($finishes) as $finish) {
				$tooltip_key = 'tooltip_' . $finish;
				$appearance_key = 'appearance_' . $finish;
				$image_key = 'image_' . $finish;
				$color_key = 'color_' . $finish;
				$settings[$finish] = isset($input[$finish]) ? round(max(0, (float) $input[$finish]), $this->get_price_decimals()) : 0.0;
				$settings[$tooltip_key] = isset($input[$tooltip_key]) ? sanitize_text_field((string) $input[$tooltip_key]) : '';
				$settings[$appearance_key] = isset($input[$appearance_key]) && 'color' === sanitize_key((string) $input[$appearance_key]) ? 'color' : 'image';
				$settings[$image_key] = isset($input[$image_key]) ? esc_url_raw((string) $input[$image_key]) : $defaults[$image_key];
				$settings[$color_key] = isset($input[$color_key]) && sanitize_hex_color((string) $input[$color_key]) ? sanitize_hex_color((string) $input[$color_key]) : $defaults[$color_key];
			}

			return $settings;
		}

		public function render_spacer_settings_page(): void {
			if (! current_user_can('manage_options')) {
				return;
			}

			$settings = $this->get_spacer_settings();
			$modes    = $this->get_spacer_pricing_modes();
			$finishes = $this->get_spacer_finishes();

			echo '<div class="wrap">';
			echo '<h1>' . esc_html__('Spacer Settings', 'spiritual-bracelet-designer') . '</h1>';
			echo '<p>' . esc_html__('Customers choose a spacer finish while designing their bracelet. One spacer is counted for each crystal on the bracelet.', 'spiritual-bracelet-designer') . '</p>';

			echo '<form method="post" action="options.php">';
			settings_fields(self::SPACER_SETTINGS_GROUP);

			echo '<table class="form-table" role="presentation"><tbody>';

			echo '<tr>';
			echo '<th scope="row">' . esc_html__('Pricing Mode', 'spiritual-bracelet-designer') . '</th>';
			echo '<td><fieldset>';
			foreach ($modes as $value => $label) {
				echo '<label style="display:block;margin-bottom:8px;">';
				echo '<input type="radio" name="' . esc_attr(self::SPACER_OPTION) . '[mode]" value="' . esc_attr($value) . '"' . checked($settings['mode'], $value, false) . ' /> ';
				echo esc_html($label);
				echo '</label>';
			}
			echo '<p class="description">' . esc_html__('"Free" ignores the prices below and never charges for spacers. "One price for all spacers" charges the price once per bracelet. "Price per spacer" multiplies the price by the number of crystals.', 'spiritual-bracelet-designer') . '</p>';
			echo '</fieldset></td>';
			echo '</tr>';

			$is_free = 'free' === $settings['mode'];

			foreach ($finishes as $finish => $label) {
				echo '<tr>';
				echo '<th scope="row"><label for="sbd_spacer_price_' . esc_attr($finish) . '">' . esc_html(sprintf(__('%s Price', 'spiritual-bracelet-designer'), $label)) . '</label></th>';
				echo '<td><input type="number" min="0" step="0.01" class="regular-text" id="sbd_spacer_price_' . esc_attr($finish) . '" name="' . esc_attr(self::SPACER_OPTION) . '[' . esc_attr($finish) . ']" value="' . esc_attr((string) $settings[$finish]) . '" />';
				if ($is_free) {
					echo '<p class="description">' . esc_html__('Not charged while the pricing mode is set to Free.', 'spiritual-bracelet-designer') . '</p>';
				}
				echo '</td>';
				echo '</tr>';

				echo '<tr>';
				echo '<th scope="row"><label for="sbd_spacer_tooltip_' . esc_attr($finish) . '">' . esc_html(sprintf(__('%s Tooltip', 'spiritual-bracelet-designer'), $label)) . '</label></th>';
				echo '<td><input type="text" class="large-text" id="sbd_spacer_tooltip_' . esc_attr($finish) . '" name="' . esc_attr(self::SPACER_OPTION) . '[tooltip_' . esc_attr($finish) . ']" value="' . esc_attr((string) $settings['tooltip_' . $finish]) . '" placeholder="' . esc_attr__('Shown when the customer hovers this option', 'spiritual-bracelet-designer') . '" />';
				echo '<p class="description">' . esc_html__('Optional. Leave blank for no tooltip.', 'spiritual-bracelet-designer') . '</p></td>';
				echo '</tr>';
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html__('Fallback Finish', 'spiritual-bracelet-designer') . '</th>';
			echo '<td><select name="' . esc_attr(self::SPACER_OPTION) . '[default]">';
			foreach ($finishes as $value => $label) {
				echo '<option value="' . esc_attr($value) . '"' . selected($settings['default'], $value, false) . '>' . esc_html($label) . '</option>';
			}
			echo '</select>';
			echo '<p class="description">' . esc_html__('Customers must choose a finish themselves - nothing is preselected in the designer. This is only used for older saved designs that were created before spacers existed.', 'spiritual-bracelet-designer') . '</p></td>';
			echo '</tr>';


			echo '<tr><th scope="row">' . esc_html__('Spacer Appearance', 'spiritual-bracelet-designer') . '</th><td>';
			foreach ($finishes as $finish => $label) {
				$appearance_key = 'appearance_' . $finish;
				$image_key = 'image_' . $finish;
				$color_key = 'color_' . $finish;
				echo '<p><strong>' . esc_html($label) . '</strong><br />';
				echo '<label><input type="radio" name="' . esc_attr(self::SPACER_OPTION) . '[' . esc_attr($appearance_key) . ']" value="image"' . checked($settings[$appearance_key], 'image', false) . ' /> ' . esc_html__('Use image', 'spiritual-bracelet-designer') . '</label> ';
				echo '<label><input type="radio" name="' . esc_attr(self::SPACER_OPTION) . '[' . esc_attr($appearance_key) . ']" value="color"' . checked($settings[$appearance_key], 'color', false) . ' /> ' . esc_html__('Use color', 'spiritual-bracelet-designer') . '</label><br />';
				echo '<label>' . esc_html__('Image URL', 'spiritual-bracelet-designer') . ' <input type="url" class="regular-text" name="' . esc_attr(self::SPACER_OPTION) . '[' . esc_attr($image_key) . ']" value="' . esc_attr((string) $settings[$image_key]) . '" /></label> ';
				echo '<label>' . esc_html__('Color', 'spiritual-bracelet-designer') . ' <input type="color" name="' . esc_attr(self::SPACER_OPTION) . '[' . esc_attr($color_key) . ']" value="' . esc_attr((string) $settings[$color_key]) . '" /></label></p>';
			}
			echo '<p class="description">' . esc_html__('Select Image and paste an image URL from the Media Library, or select Color and choose the finish color.', 'spiritual-bracelet-designer') . '</p></td></tr>';			echo '</tbody></table>';

			submit_button();
			echo '</form>';
			echo '</div>';
		}

		public function render_admin_overview_page(): void {
			echo '<div class="wrap">';
			echo '<h1>' . esc_html__('Bracelet Designer', 'spiritual-bracelet-designer') . '</h1>';
			echo '<p>' . esc_html__('Manage your bracelet builder content from the menu below. Use Beads for the crystal catalog and Fitment for wrist-size options shown on the frontend.', 'spiritual-bracelet-designer') . '</p>';
			echo '<ul>';
			echo '<li><a href="' . esc_url(admin_url('edit.php?post_type=' . self::BEAD_POST_TYPE)) . '">' . esc_html__('Manage Beads', 'spiritual-bracelet-designer') . '</a></li>';
			echo '<li><a href="' . esc_url(admin_url('edit.php?post_type=' . self::FITMENT_POST_TYPE)) . '">' . esc_html__('Manage Fitment', 'spiritual-bracelet-designer') . '</a></li>';
			echo '<li><a href="' . esc_url(admin_url('edit.php?post_type=' . self::REQUEST_POST_TYPE)) . '">' . esc_html__('View Crystal Requests', 'spiritual-bracelet-designer') . '</a></li>';
			echo '</ul>';
			echo '</div>';
		}

		public function register_bead_post_type(): void {
			$labels = array(
				'name'               => __('Beads', 'spiritual-bracelet-designer'),
				'singular_name'      => __('Bead', 'spiritual-bracelet-designer'),
				'menu_name'          => __('Beads', 'spiritual-bracelet-designer'),
				'add_new'            => __('Add New', 'spiritual-bracelet-designer'),
				'add_new_item'       => __('Add New Bead', 'spiritual-bracelet-designer'),
				'edit_item'          => __('Edit Bead', 'spiritual-bracelet-designer'),
				'new_item'           => __('New Bead', 'spiritual-bracelet-designer'),
				'view_item'          => __('View Bead', 'spiritual-bracelet-designer'),
				'search_items'       => __('Search Beads', 'spiritual-bracelet-designer'),
				'not_found'          => __('No beads found.', 'spiritual-bracelet-designer'),
				'not_found_in_trash' => __('No beads found in Trash.', 'spiritual-bracelet-designer'),
			);

			register_post_type(
				self::BEAD_POST_TYPE,
				array(
					'labels'              => $labels,
					'public'              => false,
					'show_ui'             => true,
					'show_in_menu'        => self::ADMIN_MENU_SLUG,
					'menu_icon'           => 'dashicons-art',
					'supports'            => array('title', 'editor', 'thumbnail', 'page-attributes'),
					'capability_type'     => 'post',
					'has_archive'         => false,
					'rewrite'             => false,
					'show_in_rest'        => true,
					'exclude_from_search' => true,
				)
			);
		}

		public function register_fitment_post_type(): void {
			$labels = array(
				'name'               => __('Fitment', 'spiritual-bracelet-designer'),
				'singular_name'      => __('Fitment', 'spiritual-bracelet-designer'),
				'menu_name'          => __('Fitment', 'spiritual-bracelet-designer'),
				'add_new'            => __('Add New', 'spiritual-bracelet-designer'),
				'add_new_item'       => __('Add New Fitment', 'spiritual-bracelet-designer'),
				'edit_item'          => __('Edit Fitment', 'spiritual-bracelet-designer'),
				'new_item'           => __('New Fitment', 'spiritual-bracelet-designer'),
				'view_item'          => __('View Fitment', 'spiritual-bracelet-designer'),
				'search_items'       => __('Search Fitment', 'spiritual-bracelet-designer'),
				'not_found'          => __('No fitment options found.', 'spiritual-bracelet-designer'),
				'not_found_in_trash' => __('No fitment options found in Trash.', 'spiritual-bracelet-designer'),
			);

			register_post_type(
				self::FITMENT_POST_TYPE,
				array(
					'labels'              => $labels,
					'public'              => false,
					'show_ui'             => true,
					'show_in_menu'        => self::ADMIN_MENU_SLUG,
					'menu_icon'           => 'dashicons-editor-expand',
					'supports'            => array('title', 'page-attributes'),
					'capability_type'     => 'post',
					'has_archive'         => false,
					'rewrite'             => false,
					'show_in_rest'        => true,
					'exclude_from_search' => true,
				)
			);
		}

		public function register_request_post_type(): void {
			$labels = array(
				'name'               => __('Crystal Requests', 'spiritual-bracelet-designer'),
				'singular_name'      => __('Crystal Request', 'spiritual-bracelet-designer'),
				'menu_name'          => __('Crystal Requests', 'spiritual-bracelet-designer'),
				'add_new'            => __('Add New', 'spiritual-bracelet-designer'),
				'add_new_item'       => __('Add New Crystal Request', 'spiritual-bracelet-designer'),
				'edit_item'          => __('View Crystal Request', 'spiritual-bracelet-designer'),
				'new_item'           => __('New Crystal Request', 'spiritual-bracelet-designer'),
				'view_item'          => __('View Crystal Request', 'spiritual-bracelet-designer'),
				'search_items'       => __('Search Crystal Requests', 'spiritual-bracelet-designer'),
				'not_found'          => __('No crystal requests found.', 'spiritual-bracelet-designer'),
				'not_found_in_trash' => __('No crystal requests found in Trash.', 'spiritual-bracelet-designer'),
			);

			register_post_type(
				self::REQUEST_POST_TYPE,
				array(
					'labels'              => $labels,
					'public'              => false,
					'show_ui'             => true,
					'show_in_menu'        => self::ADMIN_MENU_SLUG,
					'menu_icon'           => 'dashicons-email-alt',
					'supports'            => array('title', 'editor'),
					'capability_type'     => 'post',
					'has_archive'         => false,
					'rewrite'             => false,
					'show_in_rest'        => false,
					'exclude_from_search' => true,
				)
			);
		}

		public function register_star_sign_taxonomy(): void {
			$labels = array(
				'name'              => __('Zodiac Signs', 'spiritual-bracelet-designer'),
				'singular_name'     => __('Zodiac Sign', 'spiritual-bracelet-designer'),
				'search_items'      => __('Search Zodiac Signs', 'spiritual-bracelet-designer'),
				'all_items'         => __('All Zodiac Signs', 'spiritual-bracelet-designer'),
				'edit_item'         => __('Edit Zodiac Sign', 'spiritual-bracelet-designer'),
				'update_item'       => __('Update Zodiac Sign', 'spiritual-bracelet-designer'),
				'add_new_item'      => __('Add New Zodiac Sign', 'spiritual-bracelet-designer'),
				'new_item_name'     => __('New Zodiac Sign Name', 'spiritual-bracelet-designer'),
				'menu_name'         => __('Zodiac Signs', 'spiritual-bracelet-designer'),
			);

			register_taxonomy(
				self::STAR_SIGN_TAXONOMY,
				array(self::BEAD_POST_TYPE),
				array(
					'labels'            => $labels,
					'public'            => false,
					'show_ui'           => true,
					'show_admin_column' => true,
					'show_in_rest'      => true,
					'hierarchical'      => true,
					'rewrite'           => false,
				)
			);
		}

		public function register_bead_meta_box(): void {
			add_meta_box(
				'sbd-bead-details',
				__('Bead Details', 'spiritual-bracelet-designer'),
				array($this, 'render_bead_meta_box'),
				self::BEAD_POST_TYPE,
				'normal',
				'high'
			);
		}

		public function register_fitment_meta_box(): void {
			add_meta_box(
				'sbd-fitment-details',
				__('Fitment Details', 'spiritual-bracelet-designer'),
				array($this, 'render_fitment_meta_box'),
				self::FITMENT_POST_TYPE,
				'normal',
				'high'
			);
		}

		public function register_request_meta_box(): void {
			add_meta_box(
				'sbd-request-details',
				__('Request Details', 'spiritual-bracelet-designer'),
				array($this, 'render_request_meta_box'),
				self::REQUEST_POST_TYPE,
				'normal',
				'high'
			);
		}

		public function render_bead_meta_box(WP_Post $post): void {
			wp_nonce_field('sbd_save_bead', 'sbd_bead_nonce');

			$price      = get_post_meta($post->ID, self::BEAD_META_PRICE, true);
			$energy     = get_post_meta($post->ID, self::BEAD_META_ENERGY, true);
			$color      = get_post_meta($post->ID, self::BEAD_META_COLOR, true);
			$premium    = get_post_meta($post->ID, self::BEAD_META_PREMIUM, true);
			$menu_types_selected = $this->normalize_bead_menu_types(get_post_meta($post->ID, self::BEAD_META_MENU_TYPE, true));
			$energies   = $this->get_energy_options();
			$menu_types = $this->get_bead_menu_type_options();

			echo '<p>' . esc_html__('Use the featured image for the bead artwork, the content editor for the bead description, Menu Order for sorting, and the Zodiac Signs panel to associate this bead with multiple signs.', 'spiritual-bracelet-designer') . '</p>';
			echo '<table class="form-table" role="presentation"><tbody>';

			echo '<tr>';
			echo '<th scope="row"><label for="sbd_bead_price">' . esc_html__('Price', 'spiritual-bracelet-designer') . '</label></th>';
			echo '<td><input type="number" min="0" step="0.01" class="regular-text" id="sbd_bead_price" name="sbd_bead_price" value="' . esc_attr((string) $price) . '" /></td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row"><label for="sbd_bead_energy">' . esc_html__('Energy', 'spiritual-bracelet-designer') . '</label></th>';
			echo '<td><select id="sbd_bead_energy" name="sbd_bead_energy">';
			foreach ($energies as $value => $label) {
				echo '<option value="' . esc_attr($value) . '"' . selected($energy, $value, false) . '>' . esc_html($label) . '</option>';
			}
			echo '</select></td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row"><label for="sbd_bead_color">' . esc_html__('Fallback Color', 'spiritual-bracelet-designer') . '</label></th>';
			echo '<td><input type="text" class="regular-text" id="sbd_bead_color" name="sbd_bead_color" value="' . esc_attr((string) $color) . '" placeholder="#AABBCC" />';
			echo '<p class="description">' . esc_html__('Used if no bead image is set. Hex format recommended.', 'spiritual-bracelet-designer') . '</p></td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row">' . esc_html__('Premium', 'spiritual-bracelet-designer') . '</th>';
			echo '<td><label><input type="checkbox" name="sbd_bead_premium" value="1"' . checked($premium, '1', false) . ' /> ' . esc_html__('Highlight this bead as premium.', 'spiritual-bracelet-designer') . '</label></td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row">' . esc_html__('Crystal Menu', 'spiritual-bracelet-designer') . '</th>';
			echo '<td>';
			foreach ($menu_types as $value => $label) {
				echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="sbd_bead_menu_type[]" value="' . esc_attr($value) . '"' . checked(in_array($value, $menu_types_selected, true), true, false) . ' /> ' . esc_html($label) . '</label>';
			}
			echo '<p class="description">' . esc_html__('Choose one or both menus where this bead should appear on the frontend.', 'spiritual-bracelet-designer') . '</p></td>';
			echo '</tr>';

			echo '</tbody></table>';
		}

		public function render_fitment_meta_box(WP_Post $post): void {
			wp_nonce_field('sbd_save_fitment', 'sbd_fitment_nonce');

			$size_id     = get_post_meta($post->ID, self::FITMENT_META_SIZE_ID, true);
			$inches      = get_post_meta($post->ID, self::FITMENT_META_INCHES, true);
			$slots       = get_post_meta($post->ID, self::FITMENT_META_SLOTS, true);
			$total_slots = get_post_meta($post->ID, self::FITMENT_META_TOTAL_SLOTS, true);

			echo '<p>' . esc_html__('Use Fitment to control the available bracelet sizes shown in the frontend. Title is the admin label, and Menu Order controls sorting.', 'spiritual-bracelet-designer') . '</p>';
			echo '<table class="form-table" role="presentation"><tbody>';

			echo '<tr>';
			echo '<th scope="row"><label for="sbd_fitment_size_id">' . esc_html__('Size ID', 'spiritual-bracelet-designer') . '</label></th>';
			echo '<td><input type="text" class="regular-text" id="sbd_fitment_size_id" name="sbd_fitment_size_id" value="' . esc_attr((string) $size_id) . '" placeholder="6_0" />';
			echo '<p class="description">' . esc_html__('Unique key used internally. Example: 6_0, 7_5, 10_0', 'spiritual-bracelet-designer') . '</p></td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row"><label for="sbd_fitment_inches">' . esc_html__('Inches', 'spiritual-bracelet-designer') . '</label></th>';
			echo '<td><input type="number" min="0" step="0.1" class="regular-text" id="sbd_fitment_inches" name="sbd_fitment_inches" value="' . esc_attr((string) $inches) . '" placeholder="6.0" /></td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row"><label for="sbd_fitment_slots">' . esc_html__('Crystal Slots', 'spiritual-bracelet-designer') . '</label></th>';
			echo '<td><input type="number" min="1" step="1" class="regular-text" id="sbd_fitment_slots" name="sbd_fitment_slots" value="' . esc_attr((string) $slots) . '" /></td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row"><label for="sbd_fitment_total_slots">' . esc_html__('Total Slots', 'spiritual-bracelet-designer') . '</label></th>';
			echo '<td><input type="number" min="1" step="1" class="regular-text" id="sbd_fitment_total_slots" name="sbd_fitment_total_slots" value="' . esc_attr((string) $total_slots) . '" />';
			echo '<p class="description">' . esc_html__('Include the hidden spacer slot here. Example: 15 crystal slots + 1 spacer = 16 total slots.', 'spiritual-bracelet-designer') . '</p></td>';
			echo '</tr>';

			echo '</tbody></table>';
		}

		public function render_request_meta_box(WP_Post $post): void {
			$product_name = (string) get_post_meta($post->ID, self::REQUEST_META_PRODUCT_NAME, true);
			$product_id   = absint(get_post_meta($post->ID, self::REQUEST_META_PRODUCT_ID, true));
			$size         = (string) get_post_meta($post->ID, self::REQUEST_META_SIZE, true);
			$email        = (string) get_post_meta($post->ID, self::REQUEST_META_EMAIL, true);
			$phone        = (string) get_post_meta($post->ID, self::REQUEST_META_PHONE, true);
			$is_logged_in = '1' === (string) get_post_meta($post->ID, self::REQUEST_META_IS_LOGGED_IN, true);
			$user_id      = absint(get_post_meta($post->ID, self::REQUEST_META_USER_ID, true));
			$user_name    = (string) get_post_meta($post->ID, self::REQUEST_META_USER_NAME, true);
			$beads        = get_post_meta($post->ID, self::REQUEST_META_BEADS, true);
			$bead_labels  = is_array($beads) ? $beads : array();

			echo '<p>' . esc_html__('Each crystal request submitted from the designer is stored here for admin review.', 'spiritual-bracelet-designer') . '</p>';
			echo '<table class="form-table" role="presentation"><tbody>';

			echo '<tr>';
			echo '<th scope="row">' . esc_html__('Product', 'spiritual-bracelet-designer') . '</th>';
			echo '<td>';
			echo esc_html($product_name ?: __('Unknown product', 'spiritual-bracelet-designer'));
			if ($product_id) {
				echo ' <span class="description">#' . esc_html((string) $product_id) . '</span>';
			}
			echo '</td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row">' . esc_html__('Bracelet Size', 'spiritual-bracelet-designer') . '</th>';
			echo '<td>' . esc_html($size ?: __('N/A', 'spiritual-bracelet-designer')) . '</td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row">' . esc_html__('Submitted By', 'spiritual-bracelet-designer') . '</th>';
			echo '<td>';
			echo esc_html($is_logged_in ? __('Logged-in customer', 'spiritual-bracelet-designer') : __('Guest', 'spiritual-bracelet-designer'));
			if ($user_name) {
				echo '<br />' . esc_html($user_name);
			}
			if ($user_id) {
				echo '<br /><span class="description">' . esc_html(sprintf(__('User ID: %d', 'spiritual-bracelet-designer'), $user_id)) . '</span>';
			}
			echo '</td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row">' . esc_html__('Email', 'spiritual-bracelet-designer') . '</th>';
			echo '<td>' . esc_html($email ?: __('N/A', 'spiritual-bracelet-designer')) . '</td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row">' . esc_html__('Phone', 'spiritual-bracelet-designer') . '</th>';
			echo '<td>' . esc_html($phone ?: __('N/A', 'spiritual-bracelet-designer')) . '</td>';
			echo '</tr>';

			echo '<tr>';
			echo '<th scope="row">' . esc_html__('Selected Beads', 'spiritual-bracelet-designer') . '</th>';
			echo '<td>' . esc_html(! empty($bead_labels) ? implode(', ', $bead_labels) : __('None selected', 'spiritual-bracelet-designer')) . '</td>';
			echo '</tr>';

			echo '</tbody></table>';
		}

		public function save_bead_meta_box(int $post_id): void {
			if (! isset($_POST['sbd_bead_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sbd_bead_nonce'])), 'sbd_save_bead')) {
				return;
			}

			if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
				return;
			}

			if (wp_is_post_revision($post_id) || ! current_user_can('edit_post', $post_id)) {
				return;
			}

			$price      = isset($_POST['sbd_bead_price']) ? (string) max(0, (float) wp_unslash($_POST['sbd_bead_price'])) : '0';
			$energy     = isset($_POST['sbd_bead_energy']) ? sanitize_key(wp_unslash($_POST['sbd_bead_energy'])) : 'clarity';
			$color      = isset($_POST['sbd_bead_color']) ? sanitize_hex_color(wp_unslash($_POST['sbd_bead_color'])) : '';
			$premium    = isset($_POST['sbd_bead_premium']) ? '1' : '0';
			$menu_types_selected = isset($_POST['sbd_bead_menu_type']) ? $this->normalize_bead_menu_types(wp_unslash($_POST['sbd_bead_menu_type'])) : array('crystals');
			$energies   = $this->get_energy_options();
			$menu_types = $this->get_bead_menu_type_options();

			if (! isset($energies[$energy])) {
				$energy = 'clarity';
			}

			if (empty($menu_types_selected)) {
				$menu_types_selected = array('crystals');
			}

			update_post_meta($post_id, self::BEAD_META_PRICE, $price);
			update_post_meta($post_id, self::BEAD_META_ENERGY, $energy);
			update_post_meta($post_id, self::BEAD_META_COLOR, $color ?: '');
			update_post_meta($post_id, self::BEAD_META_PREMIUM, $premium);
			update_post_meta($post_id, self::BEAD_META_MENU_TYPE, $menu_types_selected);
		}

		public function save_fitment_meta_box(int $post_id): void {
			if (! isset($_POST['sbd_fitment_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sbd_fitment_nonce'])), 'sbd_save_fitment')) {
				return;
			}

			if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
				return;
			}

			if (wp_is_post_revision($post_id) || ! current_user_can('edit_post', $post_id)) {
				return;
			}

			$size_id     = isset($_POST['sbd_fitment_size_id']) ? sanitize_key(wp_unslash($_POST['sbd_fitment_size_id'])) : '';
			$inches      = isset($_POST['sbd_fitment_inches']) ? (string) max(0, (float) wp_unslash($_POST['sbd_fitment_inches'])) : '';
			$slots       = isset($_POST['sbd_fitment_slots']) ? max(1, absint(wp_unslash($_POST['sbd_fitment_slots']))) : 1;
			$total_slots = isset($_POST['sbd_fitment_total_slots']) ? max($slots, absint(wp_unslash($_POST['sbd_fitment_total_slots']))) : $slots;

			if ('' === $size_id && '' !== $inches) {
				$size_id = str_replace('.', '_', (string) $inches);
			}

			update_post_meta($post_id, self::FITMENT_META_SIZE_ID, $size_id);
			update_post_meta($post_id, self::FITMENT_META_INCHES, $inches);
			update_post_meta($post_id, self::FITMENT_META_SLOTS, $slots);
			update_post_meta($post_id, self::FITMENT_META_TOTAL_SLOTS, $total_slots);
		}

		public function filter_request_columns(array $columns): array {
			$columns = array(
				'cb'       => $columns['cb'] ?? '<input type="checkbox" />',
				'title'    => __('Request', 'spiritual-bracelet-designer'),
				'product'  => __('Product', 'spiritual-bracelet-designer'),
				'size'     => __('Size', 'spiritual-bracelet-designer'),
				'customer' => __('Customer', 'spiritual-bracelet-designer'),
				'email'    => __('Email', 'spiritual-bracelet-designer'),
				'date'     => __('Date', 'spiritual-bracelet-designer'),
			);

			return $columns;
		}

		public function render_request_column(string $column, int $post_id): void {
			switch ($column) {
				case 'product':
					echo esc_html((string) get_post_meta($post_id, self::REQUEST_META_PRODUCT_NAME, true));
					break;
				case 'size':
					echo esc_html((string) get_post_meta($post_id, self::REQUEST_META_SIZE, true));
					break;
				case 'customer':
					$user_name = (string) get_post_meta($post_id, self::REQUEST_META_USER_NAME, true);
					$is_logged_in = '1' === (string) get_post_meta($post_id, self::REQUEST_META_IS_LOGGED_IN, true);
					if ($user_name) {
						echo esc_html($user_name);
					} else {
						echo esc_html($is_logged_in ? __('Logged-in customer', 'spiritual-bracelet-designer') : __('Guest', 'spiritual-bracelet-designer'));
					}
					break;
				case 'email':
					echo esc_html((string) get_post_meta($post_id, self::REQUEST_META_EMAIL, true));
					break;
			}
		}

		public function sortable_request_columns(array $columns): array {
			$columns['date'] = 'date';

			return $columns;
		}

		public function register_assets(): void {
			$plugin_url  = plugin_dir_url(__FILE__);
			$plugin_path = plugin_dir_path(__FILE__);

			wp_register_style(
				'sbd-designer',
				$plugin_url . 'assets/css/designer.css',
				array(),
				filemtime($plugin_path . 'assets/css/designer.css')
			);

			wp_register_script(
				'sbd-designer',
				$plugin_url . 'assets/js/designer.js',
				array('wp-element'),
				filemtime($plugin_path . 'assets/js/designer.js'),
				true
			);
		}

		public function register_rest_routes(): void {
			register_rest_route(
				self::REST_NAMESPACE,
				'/validate',
				array(
					'methods'             => 'POST',
					'callback'            => array($this, 'handle_validate_request'),
					'permission_callback' => '__return_true',
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/stone-request',
				array(
					'methods'             => 'POST',
					'callback'            => array($this, 'handle_stone_request'),
					'permission_callback' => '__return_true',
				)
			);
		}

		public function render_product_checkbox(): void {
			echo '<div class="options_group">';
			woocommerce_wp_checkbox(
				array(
					'id'          => self::PRODUCT_META_ENABLED,
					'label'       => __('Enable Spiritual Bracelet Designer', 'spiritual-bracelet-designer'),
					'description' => __('Replace the default product layout with the spiritual bracelet designer experience for this product.', 'spiritual-bracelet-designer'),
				)
			);
			echo '</div>';
		}

		public function save_product_checkbox(int $product_id): void {
			$enabled = isset($_POST[self::PRODUCT_META_ENABLED]) ? 'yes' : 'no';
			update_post_meta($product_id, self::PRODUCT_META_ENABLED, $enabled);
		}

		public function maybe_use_product_template(string $template): string {
			if (! function_exists('is_product') || ! is_product()) {
				return $template;
			}

			$product_id = get_the_ID();

			if (! $product_id || ! $this->is_designer_enabled_for_product((int) $product_id)) {
				return $template;
			}

			$custom_template = plugin_dir_path(__FILE__) . 'templates/single-product-designer.php';
			return file_exists($custom_template) ? $custom_template : $template;
		}

		public function add_body_class(array $classes): array {
			if (function_exists('is_product') && is_product()) {
				global $product;
				if ($product instanceof WC_Product && $this->is_designer_enabled_for_product($product->get_id())) {
					$classes[] = 'sbd-product-enabled';
				}
			}

			return $classes;
		}

		public function handle_validate_request(WP_REST_Request $request) {
			$configuration = $this->sanitize_configuration(
				array(
					'size'         => sanitize_text_field((string) $request->get_param('size')),
						'spacerFinish' => sanitize_key((string) $request->get_param('spacerFinish')),
					'giftBox'     => (bool) $request->get_param('giftBox'),
					'beads'        => is_array($request->get_param('beads')) ? $request->get_param('beads') : array(),
					'saved'        => current_time('mysql'),
				)
			);

			return rest_ensure_response(
				array(
					'configuration' => $configuration,
					'pricing'       => $this->calculate_configuration_totals($configuration, absint($request->get_param('productId'))),
					'analysis'      => $this->calculate_energy_analysis($configuration),
				)
			);
		}

		public function handle_stone_request(WP_REST_Request $request) {
			$comment = sanitize_textarea_field((string) $request->get_param('comment'));
			$product_id = absint($request->get_param('productId'));
			$product = $product_id ? wc_get_product($product_id) : null;
			$size = sanitize_text_field((string) $request->get_param('size'));
			$beads = $request->get_param('beads');
			$user = wp_get_current_user();
			$is_logged_in = is_user_logged_in() && $user instanceof WP_User && $user->exists();
			$email = $is_logged_in ? $user->user_email : sanitize_email((string) $request->get_param('email'));
			$phone = $is_logged_in ? sanitize_text_field((string) get_user_meta($user->ID, 'billing_phone', true)) : sanitize_text_field((string) $request->get_param('phone'));
			$user_name = $is_logged_in ? ($user->display_name ?: $user->user_login) : sanitize_text_field((string) $request->get_param('name'));

			if ('' === $comment) {
				return new WP_REST_Response(
					array(
						'message' => __('Please enter your comment before sending the request.', 'spiritual-bracelet-designer'),
					),
					400
				);
			}

			if (! $is_logged_in) {
				if ('' === $user_name) {
					return new WP_REST_Response(
						array(
							'message' => __('Please provide your name.', 'spiritual-bracelet-designer'),
						),
						400
					);
				}

				if (! is_email($email)) {
					return new WP_REST_Response(
						array(
							'message' => __('Please provide a valid email address.', 'spiritual-bracelet-designer'),
						),
						400
					);
				}

				if ('' === $phone) {
					return new WP_REST_Response(
						array(
							'message' => __('Please provide your phone number.', 'spiritual-bracelet-designer'),
						),
						400
					);
				}
			}

			$requested_beads = array();
			if (is_array($beads)) {
				foreach ($beads as $bead) {
					$name = isset($bead['name']) ? sanitize_text_field((string) $bead['name']) : '';
					if ('' !== $name) {
						$requested_beads[] = $name;
					}
				}
			}

			$request_post_id = $this->store_stone_request(
				array(
					'product_id'      => $product_id,
					'product_name'    => $product ? $product->get_name() : __('Bracelet Designer', 'spiritual-bracelet-designer'),
					'size'            => $size,
					'email'           => $email,
					'phone'           => $phone,
					'is_logged_in'    => $is_logged_in,
					'user_id'         => $is_logged_in ? $user->ID : 0,
					'user_name'       => $user_name,
					'requested_beads' => $requested_beads,
					'comment'         => $comment,
				)
			);

			$subject = sprintf(
				__('Crystal request for %s', 'spiritual-bracelet-designer'),
				$product ? $product->get_name() : __('Bracelet Designer', 'spiritual-bracelet-designer')
			);

			$lines = array(
				'Stone request submitted from the Spiritual Bracelet Designer.',
				'',
				'Product: ' . ($product ? $product->get_name() : 'N/A'),
				'Size: ' . ($size ?: 'N/A'),
				'Logged in customer: ' . ($is_logged_in ? 'Yes' : 'No'),
				'Email: ' . ($email ?: 'N/A'),
				'Phone: ' . ($phone ?: 'N/A'),
			);

			if ($is_logged_in) {
				$lines[] = 'User ID: ' . $user->ID;
				$lines[] = 'Name: ' . ($user->display_name ?: $user->user_login);
			}

			if ($request_post_id) {
				$lines[] = 'Backend request ID: ' . $request_post_id;
			}

			$lines[] = 'Current beads: ' . (! empty($requested_beads) ? implode(', ', $requested_beads) : 'None selected');
			$lines[] = '';
			$lines[] = 'Comment:';
			$lines[] = $comment;

			$headers = array('Content-Type: text/plain; charset=UTF-8');
			if (is_email($email)) {
				$headers[] = 'Reply-To: ' . $email;
			}

			$sent = wp_mail(get_option('admin_email'), $subject, implode("\n", $lines), $headers);

			if (! $sent) {
				return new WP_REST_Response(
					array(
						'message' => __('Your request could not be sent right now. Please try again.', 'spiritual-bracelet-designer'),
					),
					500
				);
			}

			return rest_ensure_response(
				array(
					'message' => __('Your crystal request has been sent. We will review it and get back to you if possible.', 'spiritual-bracelet-designer'),
				)
			);
		}

		private function store_stone_request(array $request_data): int {
			$product_name = isset($request_data['product_name']) ? sanitize_text_field((string) $request_data['product_name']) : __('Bracelet Designer', 'spiritual-bracelet-designer');
			$email        = isset($request_data['email']) ? sanitize_email((string) $request_data['email']) : '';
			$comment      = isset($request_data['comment']) ? wp_kses_post((string) $request_data['comment']) : '';
			$user_name    = isset($request_data['user_name']) ? sanitize_text_field((string) $request_data['user_name']) : '';
			$is_logged_in = ! empty($request_data['is_logged_in']);

			$title_parts = array(
				$product_name,
				$email ?: ($user_name ?: __('Guest request', 'spiritual-bracelet-designer')),
				wp_date('Y-m-d H:i'),
			);

			$post_id = wp_insert_post(
				array(
					'post_type'    => self::REQUEST_POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => implode(' - ', array_filter($title_parts)),
					'post_content' => $comment,
				),
				true
			);

			if (is_wp_error($post_id) || ! $post_id) {
				return 0;
			}

			$requested_beads = array();
			if (! empty($request_data['requested_beads']) && is_array($request_data['requested_beads'])) {
				foreach ($request_data['requested_beads'] as $bead_name) {
					$bead_name = sanitize_text_field((string) $bead_name);
					if ('' !== $bead_name) {
						$requested_beads[] = $bead_name;
					}
				}
			}

			update_post_meta($post_id, self::REQUEST_META_PRODUCT_ID, absint($request_data['product_id'] ?? 0));
			update_post_meta($post_id, self::REQUEST_META_PRODUCT_NAME, $product_name);
			update_post_meta($post_id, self::REQUEST_META_SIZE, sanitize_text_field((string) ($request_data['size'] ?? '')));
			update_post_meta($post_id, self::REQUEST_META_EMAIL, $email);
			update_post_meta($post_id, self::REQUEST_META_PHONE, sanitize_text_field((string) ($request_data['phone'] ?? '')));
			update_post_meta($post_id, self::REQUEST_META_IS_LOGGED_IN, $is_logged_in ? '1' : '0');
			update_post_meta($post_id, self::REQUEST_META_USER_ID, absint($request_data['user_id'] ?? 0));
			update_post_meta($post_id, self::REQUEST_META_USER_NAME, $user_name);
			update_post_meta($post_id, self::REQUEST_META_BEADS, $requested_beads);

			return (int) $post_id;
		}

		public function render_shortcode(array $atts = array()): string {
			if (! class_exists('WooCommerce')) {
				return '<div class="sbd-notice">' . esc_html__('WooCommerce must be active to use the Spiritual Bracelet Designer.', 'spiritual-bracelet-designer') . '</div>';
			}

			$atts = shortcode_atts(
				array(
					'product_id' => 0,
				),
				$atts,
				'bracelet_designer'
			);

			$product_id = absint($atts['product_id']);

			if (! $product_id) {
				global $product;
				if ($product instanceof WC_Product) {
					$product_id = $product->get_id();
				}
			}

			$product = wc_get_product($product_id);

			if (! $product) {
				return '<div class="sbd-notice">' . esc_html__('Select a valid WooCommerce product to attach the designer.', 'spiritual-bracelet-designer') . '</div>';
			}

			return $this->get_designer_markup($product, false);
		}

		public function render_single_product_designer(WC_Product $product): string {
			return '<div class="sbd-product-page">' . $this->get_designer_markup($product, true) . '</div>';
		}

		public function add_account_menu_item(array $items): array {
			$updated = array();

			foreach ($items as $key => $label) {
				if ('customer-logout' === $key) {
					$updated[self::ACCOUNT_ENDPOINT] = __('My Designs', 'spiritual-bracelet-designer');
				}

				$updated[$key] = $label;
			}

			if (! isset($updated[self::ACCOUNT_ENDPOINT])) {
				$updated[self::ACCOUNT_ENDPOINT] = __('My Designs', 'spiritual-bracelet-designer');
			}

			return $updated;
		}

		public function render_account_designs(): void {
			if (! is_user_logged_in()) {
				echo '<p>' . esc_html__('Please sign in to view your saved bracelet designs.', 'spiritual-bracelet-designer') . '</p>';
				return;
			}

			wp_enqueue_style('sbd-designer');

			$designs = $this->get_saved_designs(get_current_user_id());

			echo '<div class="sbd-account-designs">';
			echo '<h2>' . esc_html__('My Designs', 'spiritual-bracelet-designer') . '</h2>';

			if (empty($designs)) {
				echo '<p>' . esc_html__('You have not saved any bracelet designs yet. Finalize a bracelet design to see it here.', 'spiritual-bracelet-designer') . '</p>';
				echo '</div>';
				return;
			}

			echo '<div class="sbd-account-design-grid">';

			foreach ($designs as $design) {
				$product_id    = isset($design['product_id']) ? absint($design['product_id']) : 0;
				$product       = $product_id ? wc_get_product($product_id) : null;
				$configuration = isset($design['configuration']) && is_array($design['configuration']) ? $design['configuration'] : array('beads' => array(), 'size' => '');
				$summary       = $this->get_configuration_summary($configuration);
				$analysis      = $this->calculate_energy_analysis($configuration);
				$totals        = isset($design['totals']) && is_array($design['totals']) ? $design['totals'] : $this->calculate_configuration_totals($configuration, $product_id);
				$image         = isset($design['image']) ? esc_url($design['image']) : '';
				$saved_at      = isset($design['saved_at']) ? strtotime((string) $design['saved_at']) : false;

				echo '<article class="sbd-account-design-card">';

				if ($image) {
					echo '<div class="sbd-account-design-preview"><img class="sbd-order-preview" src="' . $image . '" alt="' . esc_attr__('Bracelet design preview', 'spiritual-bracelet-designer') . '" /></div>';
				}

				echo '<div class="sbd-account-design-body">';
				echo '<h3 class="sbd-account-design-title">' . esc_html($product ? $product->get_name() : __('Bracelet Design', 'spiritual-bracelet-designer')) . '</h3>';

				if ($saved_at) {
					echo '<p class="sbd-account-design-meta">' . esc_html(sprintf(__('Saved on %s', 'spiritual-bracelet-designer'), wp_date(get_option('date_format'), $saved_at))) . '</p>';
				}

				echo '<p class="sbd-account-design-meta"><strong>' . esc_html__('Size:', 'spiritual-bracelet-designer') . '</strong> ' . esc_html($summary['size_label']) . '</p>';
				echo '<p class="sbd-account-design-meta"><strong>' . esc_html__('Energy Balance:', 'spiritual-bracelet-designer') . '</strong> ' . esc_html(implode(' | ', $analysis['labels'])) . '</p>';
				echo '<p class="sbd-account-design-meta"><strong>' . esc_html__('Bead Mix:', 'spiritual-bracelet-designer') . '</strong> ' . esc_html(implode(', ', $summary['bead_labels'])) . '</p>';
				echo '<p class="sbd-account-design-meta"><strong>' . esc_html__('Spacers:', 'spiritual-bracelet-designer') . '</strong> ' . esc_html($summary['spacer_label']) . '</p>';
				echo '<p class="sbd-account-design-price">' . wp_kses_post(wc_price((float) ($totals['total'] ?? 0))) . '</p>';

				if ($product instanceof WC_Product) {
					echo '<form method="post" action="' . esc_url($product->add_to_cart_url()) . '" class="sbd-account-design-form">';
					echo '<input type="hidden" name="add-to-cart" value="' . esc_attr((string) $product_id) . '" />';
					echo '<input type="hidden" name="product_id" value="' . esc_attr((string) $product_id) . '" />';
					echo '<input type="hidden" name="quantity" value="1" />';
					echo '<input type="hidden" name="sbd_product_id" value="' . esc_attr((string) $product_id) . '" />';
					echo '<input type="hidden" name="sbd_nonce" value="' . esc_attr(wp_create_nonce(self::NONCE_ACTION)) . '" />';
					echo '<input type="hidden" name="sbd_saved_design_id" value="' . esc_attr((string) ($design['id'] ?? '')) . '" />';
					echo '<input type="hidden" name="sbd_configuration_image" value="' . esc_attr((string) ($design['image'] ?? '')) . '" />';
					echo '<input type="hidden" name="sbd_configuration" value="' . esc_attr(wp_json_encode($configuration)) . '" />';
					echo '<button type="submit" class="button alt sbd-account-design-button">' . esc_html__('Reorder This Design', 'spiritual-bracelet-designer') . '</button>';
					echo '</form>';
				}

				echo '</div>';
				echo '</article>';
			}

			echo '</div>';
			echo '</div>';
		}

		public function capture_cart_item_data(array $cart_item_data, int $product_id, int $variation_id): array {
			$nonce      = isset($_POST['sbd_nonce']) ? sanitize_text_field(wp_unslash($_POST['sbd_nonce'])) : '';
			$raw_config = isset($_POST['sbd_configuration']) ? wp_unslash($_POST['sbd_configuration']) : '';
			$raw_image  = isset($_POST['sbd_configuration_image']) ? wp_unslash($_POST['sbd_configuration_image']) : '';
			$saved_design_id = isset($_POST['sbd_saved_design_id']) ? sanitize_key(wp_unslash($_POST['sbd_saved_design_id'])) : '';
			$target_id  = isset($_POST['sbd_product_id']) ? absint($_POST['sbd_product_id']) : 0;

			if (! $raw_config || ! wp_verify_nonce($nonce, self::NONCE_ACTION)) {
				return $cart_item_data;
			}

			if ($target_id && $target_id !== ($variation_id ?: $product_id)) {
				return $cart_item_data;
			}

			$decoded = json_decode($raw_config, true);
			if (! is_array($decoded)) {
				return $cart_item_data;
			}

			$configuration = $this->sanitize_configuration($decoded);
			$totals        = $this->calculate_configuration_totals($configuration, $product_id);
			$image_data    = $this->resolve_preview_image($raw_image);

			if (is_user_logged_in()) {
				$user_id = get_current_user_id();

				if ($saved_design_id && ! $this->user_has_saved_design($user_id, $saved_design_id)) {
					$saved_design_id = '';
				}

				if (! $saved_design_id) {
					$saved_design_id = $this->store_customer_design($user_id, $product_id, $configuration, $totals, $image_data);
				}
			}

			$cart_item_data[self::CART_KEY] = array(
				'configuration' => $configuration,
				'totals'        => $totals,
				'image'         => $image_data,
				'saved_design_id' => $saved_design_id,
			);
			$cart_item_data['sbd_unique_key'] = md5(wp_json_encode($configuration) . microtime(true));

			return $cart_item_data;
		}

		public function render_cart_item_data(array $item_data, array $cart_item): array {
			if (empty($cart_item[self::CART_KEY]['configuration'])) {
				return $item_data;
			}

			$configuration = $cart_item[self::CART_KEY]['configuration'];
			$analysis      = $this->calculate_energy_analysis($configuration);
			$summary       = $this->get_configuration_summary($configuration);
			$image_data    = $cart_item[self::CART_KEY]['image'] ?? '';

			$item_data[] = array(
				'key'   => __('Bracelet Size', 'spiritual-bracelet-designer'),
				'value' => esc_html($summary['size_label']),
			);

			$item_data[] = array(
				'key'   => __('Bead Mix', 'spiritual-bracelet-designer'),
				'value' => esc_html(implode(', ', $summary['bead_labels'])),
			);

			$item_data[] = array(
				'key'   => __('Spacers', 'spiritual-bracelet-designer'),
				'value' => esc_html($summary['spacer_label']),
			);

			if (! empty($configuration['giftBox'])) {
				$item_data[] = array(
					'key'   => __('Gift Box', 'spiritual-bracelet-designer'),
					'value' => esc_html(__('Yes', 'spiritual-bracelet-designer') . ' - ' . get_woocommerce_currency_symbol() . number_format_i18n(self::GIFT_BOX_PRICE, wc_get_price_decimals())),
				);
			}

			$item_data[] = array(
				'key'   => __('Energy Balance', 'spiritual-bracelet-designer'),
				'value' => esc_html(implode(' | ', $analysis['labels'])),
			);

			if ($image_data) {
				$item_data[] = array(
					'key'     => __('Design Preview', 'spiritual-bracelet-designer'),
					'display' => '<img class="sbd-order-preview" src="' . esc_url($image_data) . '" alt="' . esc_attr__('Bracelet design preview', 'spiritual-bracelet-designer') . '" />',
				);
			}

			return $item_data;
		}

		public function render_cart_item_image_cart($cart_item, $cart_item_key) {
			if (empty($cart_item[self::CART_KEY]['image'])) {
				return;
			}
			echo '<div class="sbd-order-preview-wrap"><img class="sbd-order-preview" src="' . esc_url($cart_item[self::CART_KEY]['image']) . '" alt="' . esc_attr__('Bracelet design preview', 'spiritual-bracelet-designer') . '" style="max-width:80px;display:block;margin-top:4px;" /></div>';
		}

		public function render_cart_item_image_checkout($product_name, $cart_item) {
			if (empty($cart_item[self::CART_KEY]['image'])) {
				return $product_name;
			}
			return $product_name . '<div class="sbd-order-preview-wrap"><img class="sbd-order-preview" src="' . esc_url($cart_item[self::CART_KEY]['image']) . '" alt="' . esc_attr__('Bracelet design preview', 'spiritual-bracelet-designer') . '" style="max-width:80px;display:block;margin-top:4px;" /></div>';
		}

		public function apply_dynamic_cart_pricing(WC_Cart $cart): void {
			if (is_admin() && ! defined('DOING_AJAX')) {
				return;
			}

			foreach ($cart->get_cart() as $cart_item) {
				if (! empty($cart_item[self::CART_KEY]['totals']['total'])) {
					$cart_item['data']->set_price((float) $cart_item[self::CART_KEY]['totals']['total']);
				}
			}
		}

		public function persist_order_line_item_meta(WC_Order_Item_Product $item, string $cart_item_key, array $values, WC_Order $order): void {
			if (empty($values[self::CART_KEY]['configuration'])) {
				return;
			}

			$configuration = $values[self::CART_KEY]['configuration'];
			$analysis      = $this->calculate_energy_analysis($configuration);
			$summary       = $this->get_configuration_summary($configuration);
			$image_data    = $values[self::CART_KEY]['image'] ?? '';

			$item->add_meta_data(__('Bracelet Size', 'spiritual-bracelet-designer'), $summary['size_label'], true);
			$item->add_meta_data(__('Bead Mix', 'spiritual-bracelet-designer'), implode(', ', $summary['bead_labels']), true);
			$item->add_meta_data(__('Spacers', 'spiritual-bracelet-designer'), $summary['spacer_label'], true);
			if (! empty($configuration['giftBox'])) {
				$item->add_meta_data(__('Gift Box', 'spiritual-bracelet-designer'), __('Yes', 'spiritual-bracelet-designer') . ' - ' . get_woocommerce_currency_symbol() . number_format_i18n(self::GIFT_BOX_PRICE, wc_get_price_decimals()), true);
			}
			$item->add_meta_data(__('Energy Balance', 'spiritual-bracelet-designer'), implode(' | ', $analysis['labels']), true);
			$item->add_meta_data(self::META_KEY, wp_json_encode($configuration), true);

			if ($image_data) {
				$item->add_meta_data(self::META_IMAGE_KEY, $image_data, true);
			}
		}

		public function filter_private_meta_display(array $formatted_meta, WC_Order_Item $item): array {
			foreach ($formatted_meta as $index => $meta) {
				if (self::META_KEY === $meta->key || self::META_IMAGE_KEY === $meta->key) {
					unset($formatted_meta[$index]);
				}
			}

			return $formatted_meta;
		}

		public function render_order_item_preview(int $item_id, WC_Order_Item $item, WC_Product $product): void {
			$image_data = $item->get_meta(self::META_IMAGE_KEY, true);

			if (! $image_data) {
				return;
			}

			echo '<div class="sbd-order-preview-wrap"><img class="sbd-order-preview" src="' . esc_url($image_data) . '" alt="' . esc_attr__('Bracelet design preview', 'spiritual-bracelet-designer') . '" /></div>';
		}

		public function render_customer_order_item_preview(int $item_id, WC_Order_Item $item, WC_Order $order, bool $plain_text): void {
			if ($plain_text) {
				return;
			}

			$image_data = $item->get_meta(self::META_IMAGE_KEY, true);

			if (! $image_data) {
				return;
			}

			echo '<div class="sbd-order-preview-wrap"><img class="sbd-order-preview" src="' . esc_url($image_data) . '" alt="' . esc_attr__('Bracelet design preview', 'spiritual-bracelet-designer') . '" /></div>';
		}

		public function cleanup_preview_images(): void {
			$upload_dir = wp_upload_dir();
			$target_dir = trailingslashit($upload_dir['basedir']) . self::UPLOAD_SUBDIR;

			if (! file_exists($target_dir)) {
				return;
			}

			$files   = glob($target_dir . '/*.png');
			$now     = time();
			$max_age = 24 * 60 * 60;

			foreach ($files as $file) {
				if (is_file($file) && ($now - filemtime($file)) > $max_age && ! $this->is_preview_image_in_use($file, $upload_dir)) {
					unlink($file);
				}
			}
		}

		private function is_preview_image_in_use(string $file_path, array $upload_dir): bool {
			global $wpdb;

			$base_dir = trailingslashit(wp_normalize_path($upload_dir['basedir']));
			$normalized_file = wp_normalize_path($file_path);

			if (0 !== strpos($normalized_file, $base_dir)) {
				return false;
			}

			$relative_path = ltrim(substr($normalized_file, strlen($base_dir)), '/');
			if ('' === $relative_path) {
				return false;
			}

			$image_url = trailingslashit($upload_dir['baseurl']) . str_replace('\\', '/', $relative_path);
			$order_itemmeta_table = $wpdb->prefix . 'woocommerce_order_itemmeta';
			$order_items_table = $wpdb->prefix . 'woocommerce_order_items';

			$match = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT im.meta_id
					FROM {$order_itemmeta_table} im
					INNER JOIN {$order_items_table} oi ON oi.order_item_id = im.order_item_id
					WHERE im.meta_key = %s
						AND im.meta_value = %s
						AND oi.order_item_type = 'line_item'
					LIMIT 1",
					self::META_IMAGE_KEY,
					$image_url
				)
			);

			if (! empty($match)) {
				return true;
			}

			$user_match = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT umeta_id
					FROM {$wpdb->usermeta}
					WHERE meta_key = %s
						AND meta_value LIKE %s
					LIMIT 1",
					self::USER_META_DESIGNS,
					'%' . $wpdb->esc_like($image_url) . '%'
				)
			);

			return ! empty($user_match);
		}

		private function get_saved_designs(int $user_id): array {
			$designs = get_user_meta($user_id, self::USER_META_DESIGNS, true);

			return is_array($designs) ? array_values($designs) : array();
		}

		private function user_has_saved_design(int $user_id, string $design_id): bool {
			foreach ($this->get_saved_designs($user_id) as $design) {
				if (($design['id'] ?? '') === $design_id) {
					return true;
				}
			}

			return false;
		}

		private function store_customer_design(int $user_id, int $product_id, array $configuration, array $totals, string $image_data): string {
			$designs   = $this->get_saved_designs($user_id);
			$design_id = 'sbd_' . wp_generate_password(12, false, false);

			array_unshift(
				$designs,
				array(
					'id'            => $design_id,
					'product_id'    => $product_id,
					'configuration' => $configuration,
					'totals'        => $totals,
					'image'         => $image_data,
					'saved_at'      => current_time('mysql'),
				)
			);

			if (count($designs) > self::MAX_SAVED_DESIGNS) {
				$designs = array_slice($designs, 0, self::MAX_SAVED_DESIGNS);
			}

			update_user_meta($user_id, self::USER_META_DESIGNS, array_values($designs));

			return $design_id;
		}

		public function maybe_seed_default_beads(bool $force = false): void {
			if (! $force && get_option(self::SEED_OPTION)) {
				return;
			}

			$existing_beads = get_posts(
				array(
					'post_type'      => self::BEAD_POST_TYPE,
					'post_status'    => array('publish', 'draft', 'pending', 'private'),
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);

			if (! empty($existing_beads)) {
				update_option(self::SEED_OPTION, '1', false);
				return;
			}

			foreach (self::get_default_crystal_palette() as $index => $bead) {
				$post_id = wp_insert_post(
					array(
						'post_type'    => self::BEAD_POST_TYPE,
						'post_status'  => 'publish',
						'post_title'   => $bead['name'],
						'post_name'    => $bead['id'],
						'post_content' => $bead['description'],
						'menu_order'   => $index,
					),
					true
				);

				if (is_wp_error($post_id) || ! $post_id) {
					continue;
				}

				update_post_meta($post_id, self::BEAD_META_PRICE, (string) $bead['price']);
				update_post_meta($post_id, self::BEAD_META_ENERGY, $bead['energy']);
				update_post_meta($post_id, self::BEAD_META_COLOR, $bead['color']);
				update_post_meta($post_id, self::BEAD_META_PREMIUM, ! empty($bead['premium']) ? '1' : '0');
				update_post_meta($post_id, self::BEAD_META_MENU_TYPE, ! empty($bead['menuTypes']) && is_array($bead['menuTypes']) ? $bead['menuTypes'] : array('crystals'));
			}

			update_option(self::SEED_OPTION, '1', false);
		}

		public function maybe_seed_default_fitments(bool $force = false): void {
			if (! $force && get_option(self::FITMENTS_OPTION)) {
				return;
			}

			$existing_fitments = get_posts(
				array(
					'post_type'      => self::FITMENT_POST_TYPE,
					'post_status'    => array('publish', 'draft', 'pending', 'private'),
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);

			if (! empty($existing_fitments)) {
				update_option(self::FITMENTS_OPTION, '1', false);
				return;
			}

			foreach (self::get_default_fitments() as $index => $fitment) {
				$post_id = wp_insert_post(
					array(
						'post_type'   => self::FITMENT_POST_TYPE,
						'post_status' => 'publish',
						'post_title'  => $fitment['label'],
						'post_name'   => $fitment['id'],
						'menu_order'  => $index,
					),
					true
				);

				if (is_wp_error($post_id) || ! $post_id) {
					continue;
				}

				update_post_meta($post_id, self::FITMENT_META_SIZE_ID, $fitment['id']);
				update_post_meta($post_id, self::FITMENT_META_INCHES, $fitment['inches']);
				update_post_meta($post_id, self::FITMENT_META_SLOTS, $fitment['slots']);
				update_post_meta($post_id, self::FITMENT_META_TOTAL_SLOTS, $fitment['total_slots']);
			}

			update_option(self::FITMENTS_OPTION, '1', false);
		}

		public function maybe_seed_star_sign_terms(bool $force = false): void {
			if (! $force && get_option(self::STAR_SIGNS_OPTION)) {
				return;
			}

			foreach ($this->get_star_sign_options() as $slug => $label) {
				if (! term_exists($slug, self::STAR_SIGN_TAXONOMY)) {
					wp_insert_term($label, self::STAR_SIGN_TAXONOMY, array('slug' => $slug));
				}
			}

			update_option(self::STAR_SIGNS_OPTION, '1', false);
		}

		private function sanitize_configuration(array $configuration): array {
			$sizes      = $this->get_size_options();
			$palette    = $this->get_crystal_palette();
			$requested  = isset($configuration['size']) ? sanitize_key((string) $configuration['size']) : '6_0';
			$size_key   = isset($sizes[$requested]) ? $requested : '6_0';
			$slot_count = (int) $sizes[$size_key]['slots'];
			$beads      = array();

			if (! empty($configuration['beads']) && is_array($configuration['beads'])) {
				foreach ($configuration['beads'] as $index => $bead) {
					$palette_id = isset($bead['paletteId']) ? sanitize_title((string) $bead['paletteId']) : '';

					if (! isset($palette[$palette_id])) {
						continue;
					}

					$crystal = $palette[$palette_id];

					$beads[] = array(
						'id'          => isset($bead['id']) ? sanitize_text_field((string) $bead['id']) : wp_generate_uuid4(),
						'paletteId'   => $palette_id,
						'color'       => $crystal['color'],
						'name'        => $crystal['name'],
						'description' => $crystal['description'],
						'image'       => $crystal['image'],
						'starSigns'   => $crystal['starSigns'],
						'energy'      => $crystal['energy'],
						'price'       => (float) $crystal['price'],
						'position'    => min($slot_count - 1, max(0, absint($bead['position'] ?? $index))),
						'premium'     => ! empty($crystal['premium']),
					);
				}
			}

			usort(
				$beads,
				static function (array $left, array $right): int {
					return $left['position'] <=> $right['position'];
				}
			);

			foreach ($beads as $index => &$bead) {
				$bead['position'] = $index;
			}
			unset($bead);

			$beads = array_slice($beads, 0, $slot_count);

			$spacer = $this->calculate_spacer_pricing(
				array(
					'beads'        => $beads,
					'spacerFinish' => $configuration['spacerFinish'] ?? '',
				)
			);

			return array(
				'size'         => $size_key,
				'sizeLabel'    => $sizes[$size_key]['label'],
				'slotCount'    => $slot_count,
				'totalSlots'   => (int) $sizes[$size_key]['total_slots'],
				'beads'        => $beads,
				'spacerFinish' => $spacer['finish'],
				'spacerCount'  => $spacer['count'],
				'giftBox'      => ! empty($configuration['giftBox']),
				'savedAt'      => isset($configuration['saved']) ? sanitize_text_field((string) $configuration['saved']) : current_time('mysql'),
			);
		}

		private function calculate_configuration_totals(array $configuration, int $product_id): array {
			$product    = $product_id ? wc_get_product($product_id) : null;
			$base_price = $product ? (float) wc_get_price_to_display($product) : 0.0;
			$bead_total = 0.0;

			foreach ($configuration['beads'] as $bead) {
				$bead_total += (float) $bead['price'];
			}

			$spacer       = $this->calculate_spacer_pricing($configuration);
			$spacer_total = (float) $spacer['total'];
			$gift_box_total = ! empty($configuration['giftBox']) ? self::GIFT_BOX_PRICE : 0.0;

			return array(
				'base'     => round($base_price, wc_get_price_decimals()),
				'beads'    => round($bead_total, wc_get_price_decimals()),
				'spacers'  => round($spacer_total, wc_get_price_decimals()),
				'giftBox'  => round($gift_box_total, wc_get_price_decimals()),
				'total'    => round($base_price + $bead_total + $spacer_total + $gift_box_total, wc_get_price_decimals()),
				'currency' => get_woocommerce_currency(),
			);
		}

		private function calculate_energy_analysis(array $configuration): array {
			$options  = $this->get_energy_options();
			$energies = array();

			foreach ($configuration['beads'] as $bead) {
				$energy = isset($bead['energy']) ? sanitize_key((string) $bead['energy']) : '';

				if ('' === $energy || ! isset($options[$energy])) {
					continue;
				}

				$energies[$energy] = ($energies[$energy] ?? 0) + 1;
			}

			// Only report the energies actually present, strongest first.
			arsort($energies);

			$total  = max(1, count($configuration['beads']));
			$labels = array();

			foreach ($energies as $energy => $count) {
				$labels[] = sprintf('%s %d%%', $options[$energy], (int) round(($count / $total) * 100));
			}

			return array(
				'counts' => $energies,
				'labels' => $labels,
			);
		}

		private function get_configuration_summary(array $configuration): array {
			$labels = array();

			foreach ($configuration['beads'] as $bead) {
				$labels[] = sprintf('%s (%s)', $bead['name'], ucfirst($bead['energy']));
			}

			$spacer = $this->calculate_spacer_pricing($configuration);
			$spacer_label = $spacer['count'] > 0
				? sprintf('%s x %d', $spacer['label'], $spacer['count'])
				: $spacer['label'];

			if ((float) $spacer['total'] <= 0) {
				$spacer_label .= ' - ' . __('Free', 'spiritual-bracelet-designer');
			}

			return array(
				'size_label'   => $configuration['sizeLabel'] ?? ucfirst((string) $configuration['size']),
				'bead_labels'  => $labels,
				'spacer_label' => $spacer_label,
			);
		}
		private function resolve_preview_image(string $raw_image): string {
			$raw_image = trim($raw_image);

			if ('' === $raw_image) {
				return '';
			}

			if (0 === strpos($raw_image, 'data:image/png;base64,')) {
				return $this->sanitize_preview_image($raw_image);
			}

			$upload_dir = wp_upload_dir();
			$image_url  = esc_url_raw($raw_image);
			$base_url   = trailingslashit($upload_dir['baseurl']);

			if ($image_url && 0 === strpos($image_url, $base_url)) {
				return $image_url;
			}

			return '';
		}

		private function sanitize_preview_image(string $raw_image): string {
			$raw_image = trim($raw_image);

			if (0 !== strpos($raw_image, 'data:image/png;base64,')) {
				return '';
			}

			if (strlen($raw_image) > 800000) {
				return '';
			}

			$raw_image = preg_replace('/\s+/', '', $raw_image);
			if (! $raw_image) {
				return '';
			}

			$image_data = base64_decode(str_replace('data:image/png;base64,', '', $raw_image), true);
			if (! $image_data) {
				return '';
			}

			$upload_dir = wp_upload_dir();
			$target_dir = trailingslashit($upload_dir['basedir']) . self::UPLOAD_SUBDIR;

			if (! file_exists($target_dir)) {
				wp_mkdir_p($target_dir);
			}

			$filename  = 'bracelet-' . wp_generate_uuid4() . '.png';
			$file_path = trailingslashit($target_dir) . $filename;

			if (file_put_contents($file_path, $image_data) === false) {
				return '';
			}

			return trailingslashit($upload_dir['baseurl']) . self::UPLOAD_SUBDIR . '/' . $filename;
		}

		private function get_designer_markup(WC_Product $product, bool $is_product_page): string {
			wp_enqueue_style('sbd-designer');
			wp_enqueue_script('sbd-designer');

			$spacer_settings = $this->get_spacer_settings();

			wp_localize_script(
				'sbd-designer',
				'SBD_DATA',
				array(
					'restUrl'        => esc_url_raw(rest_url(self::REST_NAMESPACE . '/validate')),
					'requestUrl'     => esc_url_raw(rest_url(self::REST_NAMESPACE . '/stone-request')),
					'restNonce'      => wp_create_nonce('wp_rest'),
					'finalizeNonce'  => wp_create_nonce(self::NONCE_ACTION),
					'currencySymbol' => get_woocommerce_currency_symbol(),
					'giftBoxPrice'  => self::GIFT_BOX_PRICE,
					'i18n'           => array(
						'addToCart'     => __('Add to Cart', 'spiritual-bracelet-designer'),
						'reset'         => __('Reset', 'spiritual-bracelet-designer'),
						'export'        => __('Save', 'spiritual-bracelet-designer'),
						'undo'          => __('Undo', 'spiritual-bracelet-designer'),
						'redo'          => __('Redo', 'spiritual-bracelet-designer'),
						'emptyCanvas'   => __('Choose a crystal to begin your bracelet.', 'spiritual-bracelet-designer'),
						'hoverHint'     => __('Hover over a crystal to reveal its spiritual frequency.', 'spiritual-bracelet-designer'),
						'remove'        => __('Remove bead', 'spiritual-bracelet-designer'),
						'priceLabel'    => __('Price', 'spiritual-bracelet-designer'),
						'analysisLabel' => __('Energy Analysis', 'spiritual-bracelet-designer'),
						'analysisEmpty' => __('Add crystals to see your energy balance.', 'spiritual-bracelet-designer'),
						'spacerLabel'   => __('Spacers', 'spiritual-bracelet-designer'),
						'spacerRequired' => __('Please choose a spacer finish before adding to cart.', 'spiritual-bracelet-designer'),
						'selectedSize'  => __('Wrist Sizes', 'spiritual-bracelet-designer'),
						'paletteLabel'  => __('SELECT YOUR CRYSTALS', 'spiritual-bracelet-designer'),
						'designerTitle' => __('Design Your Bracelet', 'spiritual-bracelet-designer'),
						'menuToggleLabel' => __('SELECT YOUR CRYSTALS', 'spiritual-bracelet-designer'),
						'crystalsMenu'  => __('All 30 Crystals', 'spiritual-bracelet-designer'),
						'zodiacMenu'    => __('Zodiac Crystals', 'spiritual-bracelet-designer'),
						'starSignLabel' => __('Zodiac Sign Filter', 'spiritual-bracelet-designer'),
						'allStarSigns'  => __('All Zodiac Signs', 'spiritual-bracelet-designer'),
						'noStarMatches' => __('No beads match this zodiac sign yet.', 'spiritual-bracelet-designer'),
						'noCrystalsForMenu' => __('No crystals are assigned to this menu yet.', 'spiritual-bracelet-designer'),
						'menuChangedNotice' => __('Menu changed. Canvas has been reset.', 'spiritual-bracelet-designer'),
						'beadSizeNote' => __('Our crystal beads are 10mm. Some stones come in 12mm size. Inquire in Comments.', 'spiritual-bracelet-designer'),
						'checkoutDeliveryNote' => __('Allow 5 to 7 days for delivery!', 'spiritual-bracelet-designer'),
						'crystalVariationDisclaimer' => __('Due to the natural variations in crystals, the item you receive may differ slightly from the photographs in color, pattern, and form.', 'spiritual-bracelet-designer'),
						'requestStoneTitle' => __('Crystal Request', 'spiritual-bracelet-designer'),
						'requestStoneNote' => __('Note: if you desire a crystal not listed in the Menu, request that stone in the Comments and I’ll see if I can get it for you.', 'spiritual-bracelet-designer'),
						'requestCommentLabel' => __('Comments', 'spiritual-bracelet-designer'),
						'requestNameLabel' => __('Name', 'spiritual-bracelet-designer'),
						'requestEmailLabel' => __('Email', 'spiritual-bracelet-designer'),
						'requestPhoneLabel' => __('Phone', 'spiritual-bracelet-designer'),
						'requestSend' => __('Send Request', 'spiritual-bracelet-designer'),
						'requestSending' => __('Sending...', 'spiritual-bracelet-designer'),
						'requestPlaceholder' => __('Tell us which crystal you want and any details that would help us source it.', 'spiritual-bracelet-designer'),
						'requestNamePlaceholder' => __('Your name', 'spiritual-bracelet-designer'),
						'requestEmailPlaceholder' => __('your@email.com', 'spiritual-bracelet-designer'),
						'requestPhonePlaceholder' => __('Phone number', 'spiritual-bracelet-designer'),
						'requestRequiredComment' => __('Please add your comment before sending.', 'spiritual-bracelet-designer'),
						'requestRequiredName' => __('Please enter your name.', 'spiritual-bracelet-designer'),
						'requestRequiredEmail' => __('Please enter a valid email address.', 'spiritual-bracelet-designer'),
						'requestRequiredPhone' => __('Please enter your phone number.', 'spiritual-bracelet-designer'),
						'requestError' => __('We could not send your request right now. Please try again.', 'spiritual-bracelet-designer'),
					),
					'product'        => array(
						'id'           => $product->get_id(),
						'name'         => $product->get_name(),
						'basePrice'    => (float) wc_get_price_to_display($product),
						'addToCartUrl' => esc_url_raw($product->add_to_cart_url()),
						'checkoutUrl'  => esc_url_raw(wc_get_checkout_url()),
						'cartUrl'      => esc_url_raw(wc_get_cart_url()),
					),
					'palette'        => array_values($this->get_crystal_palette()),
					'energies'       => $this->get_energy_list(),
					'spacers'        => array(
						'mode'     => $spacer_settings['mode'],
						'default'  => $spacer_settings['default'],
						'finishes' => $this->get_spacer_finish_list(),
					),
					'starSigns'      => $this->get_star_sign_filter_options(),
					'sizes'          => array_values($this->get_size_options()),
					'defaults'       => array(
						'initialSize' => '6_0',
						'initialMenu' => 'crystals',
						'beads'       => array(),
					),
					'customer'       => array(
						'isLoggedIn' => is_user_logged_in(),
						'name'       => is_user_logged_in() ? (wp_get_current_user()->display_name ?: wp_get_current_user()->user_login) : '',
						'email'      => is_user_logged_in() ? wp_get_current_user()->user_email : '',
						'phone'      => is_user_logged_in() ? (string) get_user_meta(get_current_user_id(), 'billing_phone', true) : '',
					),
				)
			);

			ob_start();
			$designer_product      = $product;
			$designer_product_page = $is_product_page;
			include plugin_dir_path(__FILE__) . 'templates/designer.php';
			return (string) ob_get_clean();
		}

		private function is_designer_enabled_for_product(int $product_id): bool {
			return 'yes' === get_post_meta($product_id, self::PRODUCT_META_ENABLED, true);
		}

		private function get_size_options(): array {
			$posts = get_posts(
				array(
					'post_type'      => self::FITMENT_POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'orderby'        => array(
						'menu_order' => 'ASC',
						'title'      => 'ASC',
					),
				)
			);

			if (empty($posts)) {
				$fallback = array();
				foreach (self::get_default_fitments() as $fitment) {
					$fallback[$fitment['id']] = $fitment;
				}

				return $fallback;
			}

			$options = array();

			foreach ($posts as $post) {
				$fitment = $this->build_fitment_from_post($post);
				if (! $fitment) {
					continue;
				}

				$options[$fitment['id']] = $fitment;
			}

			if (empty($options)) {
				foreach (self::get_default_fitments() as $fitment) {
					$options[$fitment['id']] = $fitment;
				}
			}

			return $options;
		}

		private function build_fitment_from_post(WP_Post $post): array {
			$label       = trim($post->post_title);
			$size_id     = sanitize_key((string) get_post_meta($post->ID, self::FITMENT_META_SIZE_ID, true));
			$inches      = (string) get_post_meta($post->ID, self::FITMENT_META_INCHES, true);
			$slots       = max(1, (int) get_post_meta($post->ID, self::FITMENT_META_SLOTS, true));
			$total_slots = max($slots, (int) get_post_meta($post->ID, self::FITMENT_META_TOTAL_SLOTS, true));

			if ('' === $size_id) {
				if ('' === $inches) {
					return array();
				}

				$size_id = str_replace('.', '_', $inches);
			}

			if ('' === $label) {
				$label = sprintf(__('%s" Wrist', 'spiritual-bracelet-designer'), $inches);
			}

			if ('' === $inches) {
				$inches = str_replace('_', '.', $size_id);
			}

			return array(
				'id'          => $size_id,
				'label'       => $label,
				'slots'       => $slots,
				'total_slots' => $total_slots,
				'inches'      => $inches,
			);
		}

		private function get_crystal_palette(): array {
			$posts = get_posts(
				array(
					'post_type'      => self::BEAD_POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'orderby'        => array(
						'menu_order' => 'ASC',
						'title'      => 'ASC',
					),
				)
			);

			if (empty($posts)) {
				$fallback = array();
				foreach (self::get_default_crystal_palette() as $bead) {
					$fallback[$bead['id']] = $bead;
				}

				return $fallback;
			}

			$palette = array();

			foreach ($posts as $post) {
				$bead = $this->build_bead_from_post($post);
				if (! $bead) {
					continue;
				}

				$palette[$bead['id']] = $bead;
			}

			return $palette;
		}

		private function build_bead_from_post(WP_Post $post): array {
			$title = trim($post->post_title);
			if ('' === $title) {
				return array();
			}

			$id         = $post->post_name ? sanitize_title($post->post_name) : sanitize_title($title);
			$energy     = sanitize_key((string) get_post_meta($post->ID, self::BEAD_META_ENERGY, true));
			$color      = sanitize_hex_color((string) get_post_meta($post->ID, self::BEAD_META_COLOR, true)) ?: '#d9e7ea';
			$price      = (float) get_post_meta($post->ID, self::BEAD_META_PRICE, true);
			$premium    = '1' === (string) get_post_meta($post->ID, self::BEAD_META_PREMIUM, true);
			$menu_types = $this->normalize_bead_menu_types(get_post_meta($post->ID, self::BEAD_META_MENU_TYPE, true));
			$image      = get_the_post_thumbnail_url($post, 'medium');
			$description = has_excerpt($post) ? $post->post_excerpt : $post->post_content;
			$star_signs  = wp_get_post_terms($post->ID, self::STAR_SIGN_TAXONOMY, array('fields' => 'all'));

			$energies = $this->get_energy_options();

			if (! isset($energies[$energy])) {
				$energy = 'clarity';
			}

			return array(
				'id'          => $id,
				'name'        => $title,
				'description' => wp_strip_all_tags((string) $description),
				'image'       => $image ? esc_url_raw($image) : '',
				'color'       => $color,
				'starSigns'   => $this->normalize_star_sign_terms($star_signs),
				'energy'      => $energy,
				'price'       => $price,
				'premium'     => $premium,
				'menuTypes'   => $menu_types,
			);
		}

		private function get_bead_menu_type_options(): array {
			return array(
				'crystals' => __('Crystals Menu', 'spiritual-bracelet-designer'),
				'zodiac'   => __('Zodiac Crystals', 'spiritual-bracelet-designer'),
			);
		}

		private function normalize_bead_menu_types($raw_value): array {
			$allowed = array_keys($this->get_bead_menu_type_options());
			$values = is_array($raw_value) ? $raw_value : array($raw_value);
			$normalized = array();

			foreach ($values as $value) {
				$value = sanitize_key((string) $value);
				if (in_array($value, $allowed, true)) {
					$normalized[] = $value;
				}
			}

			$normalized = array_values(array_unique($normalized));

			return ! empty($normalized) ? $normalized : array('crystals');
		}

		private function get_price_decimals(): int {
			return function_exists('wc_get_price_decimals') ? (int) wc_get_price_decimals() : 2;
		}

		private function get_spacer_finishes(): array {
			return array(
				// "pl." = plated, "sc." = silver colored: these spacers are not solid gold or silver.
				'gold'            => __('GOLD pl.', 'spiritual-bracelet-designer'),
				'silver'          => __('SILVER sc.', 'spiritual-bracelet-designer'),
				'stainless_steel' => __('STAINLESS STEEL', 'spiritual-bracelet-designer'),
			);
		}

		private function get_spacer_finish_colors(): array {
			return array(
				'gold'            => '#D4AF37',
				'silver'          => '#C0C7CE',
				'stainless_steel' => '#8E9BA5',
			);
		}

		private function get_spacer_pricing_modes(): array {
			return array(
				'free'       => __('Free - no charge for spacers', 'spiritual-bracelet-designer'),
				'flat'       => __('One price for all spacers', 'spiritual-bracelet-designer'),
				'per_spacer' => __('Price per spacer', 'spiritual-bracelet-designer'),
			);
		}

		private function get_spacer_setting_defaults(): array {
			return array(
				'mode'                       => 'free',
				'default'                    => 'silver',
				'gold'                       => 0.0,
				'silver'                     => 0.0,
				'stainless_steel'            => 0.0,
				'appearance_gold'            => 'image',
				'appearance_silver'          => 'image',
				'appearance_stainless_steel' => 'image',
				'image_gold'                 => plugin_dir_url(__FILE__) . 'assets/images/spacers/gold.png',
				'image_silver'               => plugin_dir_url(__FILE__) . 'assets/images/spacers/silver.png',
				'image_stainless_steel'      => plugin_dir_url(__FILE__) . 'assets/images/spacers/stainless-steel.png',
				'color_gold'                 => '#D4AF37',
				'color_silver'               => '#C0C7CE',
				'color_stainless_steel'      => '#8E9BA5',
			);
		}


		private function get_spacer_settings(): array {
			$defaults = $this->get_spacer_setting_defaults();
			$stored   = get_option(self::SPACER_OPTION, array());
			$settings = is_array($stored) ? array_merge($defaults, $stored) : $defaults;
			$modes    = $this->get_spacer_pricing_modes();
			$finishes = $this->get_spacer_finishes();

			if (! isset($modes[$settings['mode']])) {
				$settings['mode'] = $defaults['mode'];
			}

			if (! isset($finishes[$settings['default']])) {
				$settings['default'] = $defaults['default'];
			}

			foreach (array_keys($finishes) as $finish) {
				$settings[$finish] = isset($settings[$finish]) ? max(0, (float) $settings[$finish]) : 0.0;

				$tooltip_key            = 'tooltip_' . $finish;
				$settings[$tooltip_key] = isset($settings[$tooltip_key]) ? (string) $settings[$tooltip_key] : '';
			}

			return $settings;
		}

		/**
		 * Finish definitions handed to the frontend.
		 */
		private function get_spacer_finish_list(): array {
			$settings = $this->get_spacer_settings();
			$colors = $this->get_spacer_finish_colors();
			$list = array();

			foreach ($this->get_spacer_finishes() as $key => $label) {
				$appearance = isset($settings['appearance_' . $key]) && 'color' === $settings['appearance_' . $key] ? 'color' : 'image';
				$list[] = array(
					'id' => $key,
					'label' => $label,
					'color' => sanitize_hex_color((string) ($settings['color_' . $key] ?? '')) ?: ($colors[$key] ?? '#C0C7CE'),
					'image' => 'image' === $appearance ? esc_url_raw((string) ($settings['image_' . $key] ?? '')) : '',
					'price' => 'free' === $settings['mode'] ? 0.0 : (float) $settings[$key],
					'tooltip' => (string) ($settings['tooltip_' . $key] ?? ''),
				);
			}

			return $list;
		}

		/**
		 * One spacer is counted for every crystal on the bracelet. Spacers are
		 * either free, charged once per bracelet, or charged for each spacer.
		 */
		private function calculate_spacer_pricing(array $configuration): array {
			$settings = $this->get_spacer_settings();
			$finishes = $this->get_spacer_finishes();
			$finish   = isset($configuration['spacerFinish']) ? sanitize_key((string) $configuration['spacerFinish']) : '';

			if (! isset($finishes[$finish])) {
				$finish = $settings['default'];
			}

			$count = isset($configuration['beads']) && is_array($configuration['beads']) ? count($configuration['beads']) : 0;
			$unit  = 'free' === $settings['mode'] ? 0.0 : (float) $settings[$finish];
			$total = 0.0;

			if ($count > 0 && 'free' !== $settings['mode']) {
				$total = 'per_spacer' === $settings['mode'] ? $unit * $count : $unit;
			}

			return array(
				'finish' => $finish,
				'label'  => $finishes[$finish],
				'count'  => $count,
				'mode'   => $settings['mode'],
				'unit'   => round($unit, $this->get_price_decimals()),
				'total'  => round($total, $this->get_price_decimals()),
			);
		}

		private function get_energy_options(): array {
			return array(
				'abundance'      => __('Abundance', 'spiritual-bracelet-designer'),
				'ambition'       => __('Ambition', 'spiritual-bracelet-designer'),
				'amplification'  => __('Amplification', 'spiritual-bracelet-designer'),
				'balance'        => __('Balance', 'spiritual-bracelet-designer'),
				'clarity'        => __('Clarity', 'spiritual-bracelet-designer'),
				'communication'  => __('Communication', 'spiritual-bracelet-designer'),
				'compassion'     => __('Compassion', 'spiritual-bracelet-designer'),
				'confidence'     => __('Confidence', 'spiritual-bracelet-designer'),
				'courage'        => __('Courage', 'spiritual-bracelet-designer'),
				'detoxification' => __('Detoxification', 'spiritual-bracelet-designer'),
				'endurance'      => __('Endurance', 'spiritual-bracelet-designer'),
				'focus'          => __('Focus', 'spiritual-bracelet-designer'),
				'forgiveness'    => __('Forgiveness', 'spiritual-bracelet-designer'),
				'grounding'      => __('Grounding', 'spiritual-bracelet-designer'),
				'growth'         => __('Growth', 'spiritual-bracelet-designer'),
				'harmony'        => __('Harmony', 'spiritual-bracelet-designer'),
				'healing'        => __('Healing', 'spiritual-bracelet-designer'),
				'intuition'      => __('Intuition', 'spiritual-bracelet-designer'),
				'logic'          => __('Logic', 'spiritual-bracelet-designer'),
				'love'           => __('Love', 'spiritual-bracelet-designer'),
				'motivation'     => __('Motivation', 'spiritual-bracelet-designer'),
				'optimism'       => __('Optimism', 'spiritual-bracelet-designer'),
				'passion'        => __('Passion', 'spiritual-bracelet-designer'),
				'perspective'    => __('Perspective', 'spiritual-bracelet-designer'),
				'prosperity'     => __('Prosperity', 'spiritual-bracelet-designer'),
				'protection'     => __('Protection', 'spiritual-bracelet-designer'),
				'purification'   => __('Purification', 'spiritual-bracelet-designer'),
				'renewal'        => __('Renewal', 'spiritual-bracelet-designer'),
				'resilience'     => __('Resilience', 'spiritual-bracelet-designer'),
				'serenity'       => __('Serenity', 'spiritual-bracelet-designer'),
				'shielding'      => __('Shielding', 'spiritual-bracelet-designer'),
				'stability'      => __('Stability', 'spiritual-bracelet-designer'),
				'tranquility'    => __('Tranquility', 'spiritual-bracelet-designer'),
				'transformation' => __('Transformation', 'spiritual-bracelet-designer'),
				'transition'     => __('Transition', 'spiritual-bracelet-designer'),
				'truth'          => __('Truth', 'spiritual-bracelet-designer'),
				'vitality'       => __('Vitality', 'spiritual-bracelet-designer'),
				'wisdom'         => __('Wisdom', 'spiritual-bracelet-designer'),
			);
		}

		/**
		 * Bar colour used for each energy in the frontend energy analysis.
		 */
		private function get_energy_colors(): array {
			return array(
				'abundance'      => '#7FC29B',
				'ambition'       => '#E8743B',
				'amplification'  => '#7FD4E8',
				'balance'        => '#8FCBA8',
				'clarity'        => '#F0C419',
				'communication'  => '#5BB3D9',
				'compassion'     => '#F4A6C0',
				'confidence'     => '#F2913D',
				'courage'        => '#E2574C',
				'detoxification' => '#58B99B',
				'endurance'      => '#A98467',
				'focus'          => '#4A90D9',
				'forgiveness'    => '#F7B7CE',
				'grounding'      => '#8C6D51',
				'growth'         => '#6EC177',
				'harmony'        => '#86C5B4',
				'healing'        => '#7ACFA8',
				'intuition'      => '#A98BE0',
				'logic'          => '#6B85C9',
				'love'           => '#FF8FB1',
				'motivation'     => '#F58549',
				'optimism'       => '#FBC85B',
				'passion'        => '#E0555F',
				'perspective'    => '#9BA9E8',
				'prosperity'     => '#D4AF37',
				'protection'     => '#F48C9E',
				'purification'   => '#A9E2E8',
				'renewal'        => '#8ED9A0',
				'resilience'     => '#C97B84',
				'serenity'       => '#A8D8E8',
				'shielding'      => '#7A93AB',
				'stability'      => '#A3907B',
				'tranquility'    => '#B7D9E8',
				'transformation' => '#B07CC6',
				'transition'     => '#C79BD9',
				'truth'          => '#5FA8D3',
				'vitality'       => '#F2705B',
				'wisdom'         => '#BE97F2',
			);
		}

		/**
		 * Energy definitions handed to the frontend so the designer never
		 * needs its own copy of the list.
		 */
		private function get_energy_list(): array {
			$colors = $this->get_energy_colors();
			$list   = array();

			foreach ($this->get_energy_options() as $key => $label) {
				$list[] = array(
					'id'    => $key,
					'label' => $label,
					'color' => $colors[$key] ?? '#BFD4DC',
				);
			}

			return $list;
		}

		private function get_star_sign_options(): array {
			return array(
				'aries'       => __('Aries', 'spiritual-bracelet-designer'),
				'taurus'      => __('Taurus', 'spiritual-bracelet-designer'),
				'gemini'      => __('Gemini', 'spiritual-bracelet-designer'),
				'cancer'      => __('Cancer', 'spiritual-bracelet-designer'),
				'leo'         => __('Leo', 'spiritual-bracelet-designer'),
				'virgo'       => __('Virgo', 'spiritual-bracelet-designer'),
				'libra'       => __('Libra', 'spiritual-bracelet-designer'),
				'scorpio'     => __('Scorpio', 'spiritual-bracelet-designer'),
				'sagittarius' => __('Sagittarius', 'spiritual-bracelet-designer'),
				'capricorn'   => __('Capricorn', 'spiritual-bracelet-designer'),
				'aquarius'    => __('Aquarius', 'spiritual-bracelet-designer'),
				'pisces'      => __('Pisces', 'spiritual-bracelet-designer'),
			);
		}

		private function get_star_sign_filter_options(): array {
			$options = array(
				array(
					'id'    => 'all',
					'label' => __('Zodiac Signs', 'spiritual-bracelet-designer'),
				),
			);

			$defaults = $this->get_star_sign_options();
			$terms = get_terms(
				array(
					'taxonomy'   => self::STAR_SIGN_TAXONOMY,
					'hide_empty' => false,
				)
			);

			if (is_wp_error($terms) || empty($terms)) {
				foreach ($defaults as $slug => $label) {
					$options[] = array(
						'id'    => $slug,
						'label' => $label,
					);
				}

				return $options;
			}

			$terms_by_slug = array();
			foreach ($terms as $term) {
				$terms_by_slug[$term->slug] = $term;
			}

			foreach ($defaults as $slug => $label) {
				if (! isset($terms_by_slug[$slug])) {
					continue;
				}

				$options[] = array(
					'id'    => $slug,
					'label' => $terms_by_slug[$slug]->name,
				);
			}

			return $options;
		}

		private function normalize_star_sign_terms(array $terms): array {
			$normalized = array();

			foreach ($terms as $term) {
				if (! $term instanceof WP_Term) {
					continue;
				}

				$normalized[] = array(
					'id'    => $term->slug,
					'label' => $term->name,
				);
			}

			return $normalized;
		}

		private static function get_default_crystal_palette(): array {
			return array(
				array('id' => 'obsidian', 'name' => __('Midnight Obsidian', 'spiritual-bracelet-designer'), 'description' => __('A grounding stone often associated with energetic shielding and emotional steadiness.', 'spiritual-bracelet-designer'), 'color' => '#243246', 'starSigns' => array(), 'energy' => 'protection', 'price' => 4.00, 'premium' => true, 'image' => '', 'menuTypes' => array('crystals')),
				array('id' => 'rose_quartz', 'name' => __('Rose Quartz', 'spiritual-bracelet-designer'), 'description' => __('A soft pink crystal linked to compassion, tenderness, and heart-centered intention.', 'spiritual-bracelet-designer'), 'color' => '#F3A9BB', 'starSigns' => array(), 'energy' => 'love', 'price' => 3.25, 'premium' => false, 'image' => '', 'menuTypes' => array('crystals')),
				array('id' => 'lapis', 'name' => __('Lapis Flow', 'spiritual-bracelet-designer'), 'description' => __('A deep blue bead traditionally connected with insight, truth, and inner wisdom.', 'spiritual-bracelet-designer'), 'color' => '#2C7DBE', 'starSigns' => array(), 'energy' => 'wisdom', 'price' => 4.50, 'premium' => true, 'image' => '', 'menuTypes' => array('crystals')),
				array('id' => 'citrine', 'name' => __('Golden Citrine', 'spiritual-bracelet-designer'), 'description' => __('A bright crystal often chosen for focus, optimism, and mental clarity.', 'spiritual-bracelet-designer'), 'color' => '#F3C414', 'starSigns' => array(), 'energy' => 'clarity', 'price' => 3.50, 'premium' => false, 'image' => '', 'menuTypes' => array('crystals')),
				array('id' => 'moonstone', 'name' => __('Moonstone Veil', 'spiritual-bracelet-designer'), 'description' => __('A luminous bead associated with intuition, cycles, and calm reflection.', 'spiritual-bracelet-designer'), 'color' => '#F2F0EE', 'starSigns' => array(), 'energy' => 'clarity', 'price' => 4.25, 'premium' => true, 'image' => '', 'menuTypes' => array('zodiac')),
				array('id' => 'amethyst', 'name' => __('Amethyst Bloom', 'spiritual-bracelet-designer'), 'description' => __('A violet crystal commonly used to evoke higher perspective and thoughtful calm.', 'spiritual-bracelet-designer'), 'color' => '#D79AF6', 'starSigns' => array(), 'energy' => 'wisdom', 'price' => 3.75, 'premium' => false, 'image' => '', 'menuTypes' => array('zodiac')),
				array('id' => 'aquamarine', 'name' => __('Aquamarine Mist', 'spiritual-bracelet-designer'), 'description' => __('A serene blue-green stone often selected for openness and clear communication.', 'spiritual-bracelet-designer'), 'color' => '#A7DDE4', 'starSigns' => array(), 'energy' => 'clarity', 'price' => 3.60, 'premium' => false, 'image' => '', 'menuTypes' => array('zodiac')),
				array('id' => 'jade', 'name' => __('Jade Serenity', 'spiritual-bracelet-designer'), 'description' => __('A calming green bead linked to balance, protection, and grounded harmony.', 'spiritual-bracelet-designer'), 'color' => '#94C7AA', 'starSigns' => array(), 'energy' => 'protection', 'price' => 3.40, 'premium' => false, 'image' => '', 'menuTypes' => array('crystals')),
				array('id' => 'garnet', 'name' => __('Garnet Ember', 'spiritual-bracelet-designer'), 'description' => __('A rich red stone associated with warmth, devotion, and energized affection.', 'spiritual-bracelet-designer'), 'color' => '#C2667A', 'starSigns' => array(), 'energy' => 'love', 'price' => 4.10, 'premium' => true, 'image' => '', 'menuTypes' => array('zodiac')),
				array('id' => 'clear_quartz', 'name' => __('Clear Quartz', 'spiritual-bracelet-designer'), 'description' => __('A classic crystal often used to amplify intention and support clear thinking.', 'spiritual-bracelet-designer'), 'color' => '#E6FBFF', 'starSigns' => array(), 'energy' => 'wisdom', 'price' => 3.10, 'premium' => false, 'image' => '', 'menuTypes' => array('crystals')),
			);
		}

		private static function get_default_fitments(): array {
			return array(
				array('id' => '6_0', 'label' => __('6.0" Wrist', 'spiritual-bracelet-designer'), 'slots' => 15, 'total_slots' => 16, 'inches' => '6.0'),
				array('id' => '6_5', 'label' => __('6.5" Wrist', 'spiritual-bracelet-designer'), 'slots' => 16, 'total_slots' => 17, 'inches' => '6.5'),
				array('id' => '7_0', 'label' => __('7.0" Wrist', 'spiritual-bracelet-designer'), 'slots' => 17, 'total_slots' => 18, 'inches' => '7.0'),
				array('id' => '7_5', 'label' => __('7.5" Wrist', 'spiritual-bracelet-designer'), 'slots' => 18, 'total_slots' => 19, 'inches' => '7.5'),
				array('id' => '8_0', 'label' => __('8.0" Wrist', 'spiritual-bracelet-designer'), 'slots' => 19, 'total_slots' => 20, 'inches' => '8.0'),
				array('id' => '8_5', 'label' => __('8.5" Wrist', 'spiritual-bracelet-designer'), 'slots' => 20, 'total_slots' => 21, 'inches' => '8.5'),
				array('id' => '9_0', 'label' => __('9.0" Wrist', 'spiritual-bracelet-designer'), 'slots' => 21, 'total_slots' => 22, 'inches' => '9.0'),
				array('id' => '9_5', 'label' => __('9.5" Wrist', 'spiritual-bracelet-designer'), 'slots' => 22, 'total_slots' => 23, 'inches' => '9.5'),
				array('id' => '10_0', 'label' => __('10.0" Wrist', 'spiritual-bracelet-designer'), 'slots' => 23, 'total_slots' => 24, 'inches' => '10.0'),
				array('id' => '10_5', 'label' => __('10.5" Wrist', 'spiritual-bracelet-designer'), 'slots' => 24, 'total_slots' => 25, 'inches' => '10.5'),
				array('id' => '11_0', 'label' => __('11.0" Wrist', 'spiritual-bracelet-designer'), 'slots' => 25, 'total_slots' => 26, 'inches' => '11.0'),
				array('id' => '11_5', 'label' => __('11.5" Wrist', 'spiritual-bracelet-designer'), 'slots' => 26, 'total_slots' => 27, 'inches' => '11.5'),
				array('id' => '12_0', 'label' => __('12.0" Wrist', 'spiritual-bracelet-designer'), 'slots' => 27, 'total_slots' => 28, 'inches' => '12.0'),
			);
		}
	}
}

register_activation_hook(__FILE__, array('Spiritual_Bracelet_Designer', 'activate'));
register_deactivation_hook(__FILE__, array('Spiritual_Bracelet_Designer', 'deactivate'));

Spiritual_Bracelet_Designer::instance();
