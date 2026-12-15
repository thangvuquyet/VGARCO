<?php

defined( 'ABSPATH' ) || exit;

$award = $args['award'] ?? null;
if ( ! $award ) {
	return;
}
$head    = ! empty( $args['head'] );
$project = $award['project'];
$total   = count( $award['images'] );
$name    = static fn( array $image, int $i ): string => '' !== $image['caption'] ? $image['caption'] : sprintf( __( 'Ảnh %d', 'vgarco' ), $i + 1 );
$tag     = $head ? 'article' : 'div';
?>
<<?php echo $tag; ?> class="award<?php echo $head ? '' : ' is-single'; ?>" id="khen-<?php echo esc_attr( (string) $award['id'] ); ?>" data-award>
	<?php if ( $head || $project ) : ?>
		<div class="award-head<?php echo $project ? '' : ' no-project'; ?>">
			<?php if ( $head ) : ?>
				<div class="award-copy">
					<p class="award-date"><time datetime="<?php echo esc_attr( $award['iso'] ); ?>"><?php echo esc_html( $award['date'] ); ?></time></p>
					<h2><?php echo esc_html( $award['title'] ); ?></h2>
					<?php if ( '' !== $award['note'] ) : ?>
						<p class="award-note"><?php echo esc_html( $award['note'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $project ) : ?>
				<a class="award-project" href="<?php echo esc_url( $project['url'] ); ?>">
					<?php if ( $project['image'] > 0 ) : ?>
						<?php
						echo vgarco_image(
							$project['image'],
							array(
								'size'  => 'vg-480',
								'sizes' => '96px',
								'alt'   => '',
							)
						);
						?>
					<?php endif; ?>
					<span class="award-project-copy">
						<small><?php esc_html_e( 'Dự án được khen tặng', 'vgarco' ); ?></small>
						<strong><?php echo esc_html( $project['title'] ); ?></strong>
						<?php if ( $project['place'] ) : ?>
							<em><?php echo implode( ' · ', array_map( static fn( string $part ): string => '<span>' . esc_html( $part ) . '</span>', $project['place'] ) ); ?></em>
						<?php endif; ?>
					</span>
					<span class="award-project-arrow" aria-hidden="true"><?php echo vgarco_icon( 'arrow-up-right' ); ?></span>
				</a>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<ul class="award-grid">
		<?php foreach ( $award['images'] as $i => $image ) : ?>
			<li>
				<a href="<?php echo esc_url( vgarco_image_url( $image['image'] ) ); ?>" data-award-open="<?php echo esc_attr( (string) $i ); ?>"
					data-label="<?php echo esc_attr( $name( $image, $i ) ); ?>">
					<span class="award-frame">
						<?php
						echo vgarco_image(
							$image['image'],
							array(
								'size'  => 'vg-800',
								'sizes' => '(min-width: 1001px) 300px, 50vw',
								'alt'   => $name( $image, $i ) . ' — ' . $award['title'],
							)
						);
						?>
						<span class="award-zoom" aria-hidden="true"><?php echo vgarco_icon( 'expand' ); ?></span>
					</span>
					<span class="award-caption">
						<?php if ( $total > 1 ) : ?>
							<b aria-hidden="true"><?php echo esc_html( vgarco_pad( $i + 1 ) ); ?></b>
						<?php endif; ?>
						<span><?php echo esc_html( $name( $image, $i ) ); ?></span>
					</span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</<?php echo $tag; ?>>
