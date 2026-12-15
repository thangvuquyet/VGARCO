<?php

defined( 'ABSPATH' ) || exit;

global $wp_query;

$term       = $args['term'] ?? null;
$ids        = array_map( 'intval', wp_list_pluck( (array) ( $wp_query->posts ?? array() ), 'ID' ) );
$items      = array_map( 'vgarco_news_item', $ids );
$categories = vgarco_news_categories( $term ? (int) $term->term_id : 0 );
$all_url    = get_post_type_archive_link( 'tin_tuc' ) ?: home_url( '/tin-tuc/' );
$paged      = max( 1, (int) get_query_var( 'paged' ) );
$pages      = (int) ( $wp_query->max_num_pages ?? 1 );
$awards     = $term && $ids ? array_filter( array_combine( $ids, array_map( 'vgarco_award', $ids ) ) ) : array();
$is_awards  = (bool) $awards;
$intro      = $term ? trim( wp_strip_all_tags( (string) ( $term->description ?? '' ) ) ) : '';

$trail = array( array( __( 'Trang chủ', 'vgarco' ), home_url( '/' ) ) );
if ( $term ) {
	$trail[] = array( __( 'Tin tức', 'vgarco' ), $all_url );
	$trail[] = array( html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) );
} else {
	$trail[] = array( __( 'Tin tức', 'vgarco' ) );
}
vgarco_breadcrumb( $trail );
?>

<section class="wrap news-section">
	<div class="news-page-head">
		<h1 class="eyebrow"><?php esc_html_e( 'Tin tức & hoạt động', 'vgarco' ); ?></h1>
		<nav class="news-filters" aria-label="<?php esc_attr_e( 'Chọn chuyên mục tin tức', 'vgarco' ); ?>">
			<ul>
				<li><a href="<?php echo esc_url( $all_url ); ?>"<?php echo $term ? '' : ' aria-current="page"'; ?>><?php esc_html_e( 'Tất cả', 'vgarco' ); ?></a></li>
				<?php foreach ( $categories as $category ) : ?>
					<li><a href="<?php echo esc_url( $category['url'] ); ?>"<?php echo $category['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $category['name'] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</nav>
	</div>

	<?php if ( $is_awards ) : ?>
		<?php if ( '' !== $intro ) : ?>
			<p class="award-intro"><?php echo esc_html( $intro ); ?></p>
		<?php endif; ?>
		<div class="award-list">
			<?php foreach ( $items as $index => $item ) : ?>
				<?php if ( isset( $awards[ $item['id'] ] ) ) : ?>
					<?php get_template_part( 'template-parts/award', null, array( 'award' => $awards[ $item['id'] ], 'head' => true ) ); ?>
				<?php else : ?>
					<?php get_template_part( 'template-parts/cards/news-row', null, array( 'item' => $item, 'index' => $index ) ); ?>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<?php get_template_part( 'template-parts/award-lightbox' ); ?>
	<?php elseif ( $items ) : ?>
		<div class="news-list">
			<?php foreach ( $items as $index => $item ) : ?>
				<?php get_template_part( 'template-parts/cards/news-row', null, array( 'item' => $item, 'index' => $index ) ); ?>
			<?php endforeach; ?>
		</div>
	<?php else : ?>
		<p class="news-empty"><?php esc_html_e( 'Chưa có bài viết nào trong mục này.', 'vgarco' ); ?></p>
	<?php endif; ?>

	<?php
	echo vgarco_pagination(
		$paged,
		$pages,
		static fn( int $page ): string => (string) get_pagenum_link( $page )
	);
	?>
</section>
