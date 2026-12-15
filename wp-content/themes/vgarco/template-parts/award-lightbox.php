<?php

defined( 'ABSPATH' ) || exit;
?>
<dialog class="gallery-lightbox award-lightbox on-dark" data-award-lightbox aria-label="<?php esc_attr_e( 'Xem ảnh lớn', 'vgarco' ); ?>"
	data-status="<?php echo esc_attr( __( 'Ảnh %1$d / %2$d: %3$s', 'vgarco' ) ); ?>">
	<form method="dialog">
		<button class="lightbox-close" aria-label="<?php esc_attr_e( 'Đóng', 'vgarco' ); ?>"><?php echo vgarco_icon( 'close' ); ?></button>
	</form>
	<figure>
		<img alt="" data-lightbox-image>
		<figcaption data-lightbox-caption></figcaption>
	</figure>
	<button type="button" class="gallery-nav lightbox-prev" data-lightbox-prev aria-label="<?php esc_attr_e( 'Ảnh trước', 'vgarco' ); ?>"><?php echo vgarco_icon( 'arrow-left' ); ?></button>
	<button type="button" class="gallery-nav lightbox-next" data-lightbox-next aria-label="<?php esc_attr_e( 'Ảnh tiếp theo', 'vgarco' ); ?>"><?php echo vgarco_icon( 'arrow-right' ); ?></button>
	<p class="sr-only" aria-live="polite" data-lightbox-status></p>
</dialog>
