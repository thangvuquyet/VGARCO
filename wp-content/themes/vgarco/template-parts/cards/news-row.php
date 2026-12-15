<?php

defined( 'ABSPATH' ) || exit;

$item  = $args['item'] ?? null;
$index = (int) ( $args['index'] ?? 1 );
if ( ! $item ) {
	return;
}
?>
<article class="news-row">
	<a href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $item['image_id'] > 0 ? '' : ' class="no-thumb"'; ?>>
		<?php if ( $item['image_id'] > 0 ) : ?>
			<figure>
				<?php
				echo vgarco_image(
					$item['image_id'],
					array(
						'size'     => 'vg-480',
						'sizes'    => '(min-width: 801px) 150px, (min-width: 601px) 96px, 100vw',
						'alt'      => '',
						'priority' => 0 === $index,
					)
				);
				?>
			</figure>
		<?php endif; ?>
		<div class="news-row-copy">
			<?php if ( '' !== $item['category'] ) : ?>
				<span class="eyebrow"><?php echo esc_html( $item['category'] ); ?></span>
			<?php endif; ?>
			<h2><?php echo esc_html( $item['title'] ); ?></h2>
			<?php if ( '' !== $item['excerpt'] ) : ?>
				<p><?php echo esc_html( $item['excerpt'] ); ?></p>
			<?php endif; ?>
		</div>
		<div class="news-row-meta">
			<time datetime="<?php echo esc_attr( $item['iso'] ); ?>"><?php echo esc_html( $item['date'] ); ?></time>
			<?php if ( '' !== $item['topic'] ) : ?>
				<small><?php echo esc_html( $item['topic'] ); ?></small>
			<?php endif; ?>
			<span class="row-arrow" aria-hidden="true"><?php echo vgarco_icon( 'arrow-up-right' ); ?></span>
		</div>
	</a>
</article>
