<?php
/**
 * Plugin Name: Web Alchemy Image Carousel
 * Description: Manual media-library carousels with captions, links, native scrolling and keyboard controls. No account or external service required.
 * Version: 1.0.0
 * Author: Web Alchemy
 * Author URI: https://www.webalchemy.online/
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Text Domain: web-alchemy-image-carousel
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Copyright 2026 Web Alchemy. Adapted from WA Seamless Slider, GPL-2.0-or-later.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WAIC_Image_Carousel {
	const TYPE = 'waic_carousel';
	const META = '_waic_images';
	const VERSION = '1.0.0';

	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'add_meta_boxes', array( $this, 'metabox' ) );
		add_action( 'save_post_' . self::TYPE, array( $this, 'save_post' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_shortcode( 'web_alchemy_carousel', array( $this, 'shortcode' ) );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
	}

	public function register() {
		register_post_type( self::TYPE, array(
			'labels' => array(
				'name' => __( 'Image Carousels', 'web-alchemy-image-carousel' ),
				'singular_name' => __( 'Image Carousel', 'web-alchemy-image-carousel' ),
				'add_new_item' => __( 'Add Image Carousel', 'web-alchemy-image-carousel' ),
				'edit_item' => __( 'Edit Image Carousel', 'web-alchemy-image-carousel' ),
			),
			'public' => false, 'show_ui' => true, 'show_in_menu' => true,
			'publicly_queryable' => false, 'exclude_from_search' => true,
			'show_in_rest' => false, 'has_archive' => false, 'rewrite' => false,
			'capability_type' => 'post', 'map_meta_cap' => true,
			'menu_icon' => 'dashicons-images-alt2', 'supports' => array( 'title' ),
		) );
	}

	public function defaults() {
		return array( 'width' => 320, 'height' => 240, 'gap' => 16, 'slides' => array() );
	}

	public function config( $id ) {
		$stored = get_post_meta( $id, self::META, true );
		return array_replace( $this->defaults(), is_array( $stored ) ? $stored : array() );
	}

	private function valid_number( $value, $min, $max ) {
		return ( is_int( $value ) || is_string( $value ) ) && preg_match( '/^[0-9]+$/D', (string) $value ) && $value >= $min && $value <= $max;
	}

	public function normalize( $input, $check_images = true ) {
		if ( ! is_array( $input ) ) {
			return new WP_Error( 'waic_format', __( 'Invalid carousel settings.', 'web-alchemy-image-carousel' ) );
		}
		$config = array_intersect_key( array_replace( $this->defaults(), $input ), $this->defaults() );
		foreach ( array( 'width' => array( 80, 2400 ), 'height' => array( 40, 1600 ), 'gap' => array( 0, 100 ) ) as $key => $range ) {
			if ( ! $this->valid_number( $config[ $key ], $range[0], $range[1] ) ) {
				return new WP_Error( 'waic_number', __( 'Check the image dimensions and gap.', 'web-alchemy-image-carousel' ) );
			}
			$config[ $key ] = (int) $config[ $key ];
		}
		if ( ! is_array( $config['slides'] ) ) {
			return new WP_Error( 'waic_slides', __( 'Invalid image list.', 'web-alchemy-image-carousel' ) );
		}
		$slides = array();
		foreach ( $config['slides'] as $row ) {
			if ( ! is_array( $row ) || ! $this->valid_number( $row['image_id'] ?? 0, 1, PHP_INT_MAX ) || ( $check_images && ! wp_attachment_is_image( (int) $row['image_id'] ) ) ) {
				return new WP_Error( 'waic_image', __( 'Choose an existing media-library image for every slide.', 'web-alchemy-image-carousel' ) );
			}
			$caption = $row['caption'] ?? '';
			$link = $row['link'] ?? '';
			if ( ! is_string( $caption ) || ! is_string( $link ) || strlen( $caption ) > 1000 || strlen( $link ) > 2048 ) {
				return new WP_Error( 'waic_text', __( 'Check the slide caption and link.', 'web-alchemy-image-carousel' ) );
			}
			$link = trim( $link );
			if ( '' !== $link && '#' !== $link[0] && ! preg_match( '~^/(?!/)~', $link ) && ! preg_match( '~^https?://~i', $link ) ) {
				return new WP_Error( 'waic_link', __( 'Links must use HTTPS, HTTP, a root-relative path or an anchor.', 'web-alchemy-image-carousel' ) );
			}
			$safe_link = esc_url_raw( $link, array( 'http', 'https' ) );
			if ( '' !== $link && '' === $safe_link ) {
				return new WP_Error( 'waic_link', __( 'Invalid slide link.', 'web-alchemy-image-carousel' ) );
			}
			$slides[] = array( 'image_id' => (int) $row['image_id'], 'caption' => sanitize_text_field( $caption ), 'link' => $safe_link );
		}
		$config['slides'] = $slides;
		return $config;
	}

	public function save( $id, $input ) {
		if ( self::TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'waic_forbidden', __( 'You cannot edit this carousel.', 'web-alchemy-image-carousel' ) );
		}
		$config = $this->normalize( $input );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		update_post_meta( $id, self::META, wp_slash( $config ) );
		return get_post_meta( $id, self::META, true ) === $config;
	}

	public function save_post( $id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $id ) || ! isset( $_POST['waic_nonce'], $_POST['waic'] ) || ! is_string( $_POST['waic_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['waic_nonce'] ) ), 'waic_save_' . $id ) ) {
			return;
		}
		// A trailing count prevents silent data loss when PHP truncates a large form.
		$slide_count = is_array( $_POST['waic'] ) && isset( $_POST['waic']['slide_count'] ) ? sanitize_text_field( wp_unslash( $_POST['waic']['slide_count'] ) ) : null;
		if ( ! is_array( $_POST['waic'] ) || ! $this->valid_number( $slide_count, 0, PHP_INT_MAX ) || ! is_array( $_POST['waic']['slides'] ?? array() ) || (int) $slide_count !== count( $_POST['waic']['slides'] ?? array() ) ) {
			set_transient( 'waic_notice_' . get_current_user_id(), __( 'The image list was incomplete. Check the server form limits and try again.', 'web-alchemy-image-carousel' ), 90 );
			return;
		}
		// Every field is validated and sanitized by normalize() before storage.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$result = $this->save( $id, wp_unslash( $_POST['waic'] ) );
		if ( is_wp_error( $result ) || ! $result ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : __( 'Could not save carousel settings.', 'web-alchemy-image-carousel' );
			set_transient( 'waic_notice_' . get_current_user_id(), $message, 90 );
		}
	}

	public function notice() {
		$screen = get_current_screen();
		if ( ! $screen || self::TYPE !== $screen->post_type ) {
			return;
		}
		$message = get_transient( 'waic_notice_' . get_current_user_id() );
		if ( $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . ' ' . esc_html__( 'Previous carousel settings were preserved.', 'web-alchemy-image-carousel' ) . '</p></div>';
			delete_transient( 'waic_notice_' . get_current_user_id() );
		}
	}

	public function columns( $columns ) {
		$columns['waic_shortcode'] = __( 'Shortcode', 'web-alchemy-image-carousel' );
		return $columns;
	}

	public function column( $column, $id ) {
		if ( 'waic_shortcode' === $column ) {
			echo '<code>[web_alchemy_carousel id="' . (int) $id . '"]</code>';
		}
	}

	public function metabox() {
		add_meta_box( 'waic-settings', __( 'Carousel Images', 'web-alchemy-image-carousel' ), array( $this, 'editor' ), self::TYPE, 'normal', 'high' );
		add_meta_box( 'waic-pro', __( 'More with WA Seamless Slider', 'web-alchemy-image-carousel' ), array( $this, 'pro_information' ), self::TYPE, 'side' );
	}

	public function pro_information() {
		echo '<p>' . esc_html__( 'The separate paid plugin adds WooCommerce product and category sources, autoplay with pause, and cyclic scrolling.', 'web-alchemy-image-carousel' ) . '</p>';
		echo '<p><a href="https://www.webalchemy.online/produkty/wa-seamless-slider/">' . esc_html__( 'View the Pro version', 'web-alchemy-image-carousel' ) . '</a></p>';
		echo '<p>' . esc_html__( 'This image carousel remains free. No key, account or upgrade is required. Existing Free and Pro carousels use separate shortcodes and settings.', 'web-alchemy-image-carousel' ) . '</p>';
	}

	public function admin_assets() {
		$screen = get_current_screen();
		if ( ! $screen || self::TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'waic-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), self::VERSION );
		wp_enqueue_script( 'waic-admin', plugins_url( 'assets/admin.js', __FILE__ ), array( 'media-editor' ), self::VERSION, true );
		wp_localize_script( 'waic-admin', 'waicLabels', array(
			'choose' => __( 'Choose a carousel image', 'web-alchemy-image-carousel' ),
			'use' => __( 'Use image', 'web-alchemy-image-carousel' ),
			'added' => __( 'Slide added. Choose an image.', 'web-alchemy-image-carousel' ),
			'changed' => __( 'Carousel changed. Save your changes.', 'web-alchemy-image-carousel' ),
		) );
	}

	public function assets() {
		// Keep the small stylesheet in the head for shortcodes rendered by widgets.
		wp_enqueue_style( 'waic-carousel', plugins_url( 'assets/carousel.css', __FILE__ ), array(), self::VERSION );
		wp_register_script( 'waic-carousel', plugins_url( 'assets/carousel.js', __FILE__ ), array(), self::VERSION, true );
	}

	private function slide_editor( $index, $row ) {
		$prefix = 'waic[slides][' . $index . ']';
		$id = 'waic-slide-' . $index;
		?>
		<section class="waic-row">
			<div class="waic-row-toolbar">
				<button type="button" class="button waic-up" aria-label="<?php esc_attr_e( 'Move slide earlier', 'web-alchemy-image-carousel' ); ?>" title="<?php esc_attr_e( 'Move slide earlier', 'web-alchemy-image-carousel' ); ?>">&uarr;</button>
				<button type="button" class="button waic-down" aria-label="<?php esc_attr_e( 'Move slide later', 'web-alchemy-image-carousel' ); ?>" title="<?php esc_attr_e( 'Move slide later', 'web-alchemy-image-carousel' ); ?>">&darr;</button>
				<button type="button" class="button waic-remove"><?php esc_html_e( 'Remove slide', 'web-alchemy-image-carousel' ); ?></button>
			</div>
			<div class="waic-preview"><?php if ( $row['image_id'] ) { echo wp_get_attachment_image( $row['image_id'], 'thumbnail' ); } ?></div>
			<input type="hidden" class="waic-image-id" name="<?php echo esc_attr( $prefix . '[image_id]' ); ?>" value="<?php echo (int) $row['image_id']; ?>">
			<p><button type="button" class="button waic-media"><?php esc_html_e( 'Choose image', 'web-alchemy-image-carousel' ); ?></button></p>
			<p><label for="<?php echo esc_attr( $id . '-caption' ); ?>"><?php esc_html_e( 'Caption', 'web-alchemy-image-carousel' ); ?></label><input class="widefat" id="<?php echo esc_attr( $id . '-caption' ); ?>" name="<?php echo esc_attr( $prefix . '[caption]' ); ?>" value="<?php echo esc_attr( $row['caption'] ); ?>" maxlength="1000"></p>
			<p><label for="<?php echo esc_attr( $id . '-link' ); ?>"><?php esc_html_e( 'Link (optional)', 'web-alchemy-image-carousel' ); ?></label><input class="widefat" id="<?php echo esc_attr( $id . '-link' ); ?>" name="<?php echo esc_attr( $prefix . '[link]' ); ?>" value="<?php echo esc_attr( $row['link'] ); ?>" maxlength="2048"></p>
		</section>
		<?php
	}

	public function editor( $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$config = $this->config( $post->ID );
		wp_nonce_field( 'waic_save_' . $post->ID, 'waic_nonce' );
		echo '<p><code>[web_alchemy_carousel id="' . (int) $post->ID . '"]</code></p>';
		echo '<p>' . esc_html__( 'Publish this carousel, then paste its shortcode into a Shortcode block. Image alternative text comes from the media library.', 'web-alchemy-image-carousel' ) . '</p>';
		echo '<div class="waic-fields">';
		$fields = array(
			'width' => array( __( 'Card width (px)', 'web-alchemy-image-carousel' ), 80, 2400 ),
			'height' => array( __( 'Image height (px)', 'web-alchemy-image-carousel' ), 40, 1600 ),
			'gap' => array( __( 'Gap (px)', 'web-alchemy-image-carousel' ), 0, 100 ),
		);
		foreach ( $fields as $key => $field ) {
			?>
			<p><label for="waic-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label><input type="number" id="waic-<?php echo esc_attr( $key ); ?>" name="waic[<?php echo esc_attr( $key ); ?>]" min="<?php echo (int) $field[1]; ?>" max="<?php echo (int) $field[2]; ?>" value="<?php echo (int) $config[ $key ]; ?>" required></p>
			<?php
		}
		echo '</div><input type="hidden" name="waic[present]" value="1"><div id="waic-rows">';
		foreach ( $config['slides'] as $index => $row ) {
			$this->slide_editor( $index, $row );
		}
		echo '</div><p><button type="button" class="button" id="waic-add">' . esc_html__( 'Add slide', 'web-alchemy-image-carousel' ) . '</button></p><p id="waic-status" role="status"></p><template id="waic-template">';
		$this->slide_editor( '__INDEX__', array( 'image_id' => 0, 'caption' => '', 'link' => '' ) );
		echo '</template><input type="hidden" id="waic-slide-count" name="waic[slide_count]" value="' . count( $config['slides'] ) . '">';
	}

	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'web_alchemy_carousel' );
		if ( ! $this->valid_number( $atts['id'], 1, PHP_INT_MAX ) ) {
			return '';
		}
		$id = (int) $atts['id'];
		if ( self::TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || '' !== get_post_field( 'post_password', $id ) ) {
			return '';
		}
		$config = $this->normalize( $this->config( $id ), false );
		if ( is_wp_error( $config ) ) {
			return '';
		}
		$slides = array_values( array_filter( $config['slides'], static function ( $row ) { return wp_attachment_is_image( $row['image_id'] ); } ) );
		if ( ! $slides ) {
			return '';
		}
		wp_enqueue_script( 'waic-carousel', plugins_url( 'assets/carousel.js', __FILE__ ), array(), self::VERSION, true );
		$uid = wp_unique_id( 'waic-' );
		$title = get_the_title( $id ) ?: __( 'Image gallery', 'web-alchemy-image-carousel' );
		$style = '--waic-width:' . $config['width'] . 'px;--waic-height:' . $config['height'] . 'px;--waic-gap:' . $config['gap'] . 'px;';
		ob_start();
		?>
		<section class="waic-carousel" aria-label="<?php echo esc_attr( $title ); ?>" aria-roledescription="<?php esc_attr_e( 'carousel', 'web-alchemy-image-carousel' ); ?>" style="<?php echo esc_attr( $style ); ?>">
			<div class="waic-viewport" id="<?php echo esc_attr( $uid ); ?>" tabindex="0" role="group" aria-label="<?php echo esc_attr( $title ); ?>">
				<div class="waic-track">
					<?php foreach ( $slides as $index => $row ) :
						$alt = get_post_meta( $row['image_id'], '_wp_attachment_image_alt', true );
						/* translators: 1: Slide number, 2: Number of slides. */
						$label = sprintf( __( 'Slide %1$d of %2$d', 'web-alchemy-image-carousel' ), $index + 1, count( $slides ) );
						?>
						<div class="waic-slide" role="group" aria-label="<?php echo esc_attr( $label ); ?>">
							<?php if ( $row['link'] ) : ?><a href="<?php echo esc_url( $row['link'] ); ?>" aria-label="<?php echo esc_attr( $row['caption'] ?: ( $alt ?: $label ) ); ?>"><?php endif; ?>
							<?php echo wp_get_attachment_image( $row['image_id'], 'large', false, array( 'alt' => $alt ?: $row['caption'], 'loading' => 'lazy', 'decoding' => 'async', 'draggable' => 'false' ) ); ?>
							<?php if ( '' !== $row['caption'] ) : ?><span class="waic-caption"><?php echo esc_html( $row['caption'] ); ?></span><?php endif; ?>
							<?php if ( $row['link'] ) : ?></a><?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="waic-controls">
				<button type="button" data-waic-action="prev" aria-label="<?php esc_attr_e( 'Previous image', 'web-alchemy-image-carousel' ); ?>" title="<?php esc_attr_e( 'Previous image', 'web-alchemy-image-carousel' ); ?>" aria-controls="<?php echo esc_attr( $uid ); ?>"><span aria-hidden="true">&larr;</span></button>
				<button type="button" data-waic-action="next" aria-label="<?php esc_attr_e( 'Next image', 'web-alchemy-image-carousel' ); ?>" title="<?php esc_attr_e( 'Next image', 'web-alchemy-image-carousel' ); ?>" aria-controls="<?php echo esc_attr( $uid ); ?>"><span aria-hidden="true">&rarr;</span></button>
				<span class="waic-position" aria-live="off"></span>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}
}

new WAIC_Image_Carousel();
