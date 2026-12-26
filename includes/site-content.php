<?php
/**
 * Project site pages, demo news and reusable front-end sections.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EPC_SITE_CONTENT_VERSION', '1.0.0' );

function epc_site_content_project_id() {
	if ( function_exists( 'epc_cri_hub_local_project_id' ) ) {
		$project_id = absint( epc_cri_hub_local_project_id() );
		if ( $project_id ) {
			return $project_id;
		}
	}
	$ids = get_posts(
		array(
			'post_type'        => 'epc_project',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	return $ids ? absint( $ids[0] ) : 0;
}

function epc_site_content_field( $post_id, $key ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return '';
	}
	if ( function_exists( 'get_field' ) ) {
		$value = get_field( $key, $post_id );
		if ( null !== $value && false !== $value && '' !== $value ) {
			return $value;
		}
	}
	$value = get_post_meta( $post_id, '_epc_' . $key, true );
	if ( '' !== $value && null !== $value ) {
		return $value;
	}
	return get_post_meta( $post_id, $key, true );
}

function epc_site_content_page_id( $key ) {
	$ids = get_posts(
		array(
			'post_type'        => 'page',
			'post_status'      => 'any',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'meta_key'         => '_epc_site_page',
			'meta_value'       => sanitize_key( $key ),
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	return $ids ? absint( $ids[0] ) : 0;
}

function epc_site_content_page_url( $key, $fallback = '' ) {
	$page_id = epc_site_content_page_id( $key );
	if ( $page_id ) {
		$url = get_permalink( $page_id );
		if ( $url ) {
			return $url;
		}
	}
	return $fallback ? home_url( '/' . ltrim( $fallback, '/' ) . '/' ) : home_url( '/' );
}

function epc_site_content_shortcode_blocks( $shortcodes ) {
	$blocks = array();
	foreach ( $shortcodes as $shortcode ) {
		$blocks[] = "<!-- wp:shortcode -->\n[" . $shortcode . "]\n<!-- /wp:shortcode -->";
	}
	return implode( "\n", $blocks );
}

function epc_site_content_upsert_page( $key, $title, $slug, $content, $force = false ) {
	$key = sanitize_key( $key );
	$page_id = epc_site_content_page_id( $key );
	if ( ! $page_id ) {
		$existing = get_page_by_path( $slug, OBJECT, 'page' );
		if ( $existing ) {
			$page_id = absint( $existing->ID );
		}
	}
	if ( ! $page_id ) {
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => $content,
				'post_author'  => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $page_id ) ) {
			return 0;
		}
		$page_id = absint( $page_id );
	} else {
		$page = get_post( $page_id );
		if ( $page && ( $force || '' === trim( (string) $page->post_content ) ) ) {
			wp_update_post(
				array(
					'ID'           => $page_id,
					'post_content' => $content,
				)
			);
		}
	}
	if ( $page_id ) {
		update_post_meta( $page_id, '_epc_site_page', $key );
	}
	return $page_id;
}

function epc_site_content_news_category_id() {
	$term = term_exists( 'news', 'category' );
	if ( ! $term ) {
		$term = wp_insert_term( 'Project news', 'category', array( 'slug' => 'news' ) );
	}
	if ( is_wp_error( $term ) ) {
		return 0;
	}
	if ( is_array( $term ) && isset( $term['term_id'] ) ) {
		return absint( $term['term_id'] );
	}
	return absint( $term );
}

function epc_site_content_upsert_demo_post( $key, $title, $excerpt, $content, $days_ago ) {
	$key = sanitize_key( $key );
	$ids = get_posts(
		array(
			'post_type'        => 'post',
			'post_status'      => 'any',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'meta_key'         => '_epc_news_key',
			'meta_value'       => $key,
			'suppress_filters' => true,
		)
	);
	if ( $ids ) {
		return absint( $ids[0] );
	}
	$timestamp = time() - ( absint( $days_ago ) * DAY_IN_SECONDS );
	$post_id = wp_insert_post(
		array(
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_excerpt' => $excerpt,
			'post_content' => $content,
			'post_date'    => gmdate( 'Y-m-d H:i:s', $timestamp ),
			'post_author'  => get_current_user_id(),
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		return 0;
	}
	$post_id = absint( $post_id );
	update_post_meta( $post_id, '_epc_news_key', $key );
	update_post_meta( $post_id, '_epc_demo_content', 1 );
	$category_id = epc_site_content_news_category_id();
	if ( $category_id ) {
		wp_set_post_terms( $post_id, array( $category_id ), 'category', false );
	}
	return $post_id;
}

function epc_site_content_ensure_demo_news() {
	$project_id = epc_site_content_project_id();
	$acronym = $project_id ? (string) epc_site_content_field( $project_id, 'acronym' ) : '';
	if ( '' === $acronym && $project_id ) {
		$acronym = get_the_title( $project_id );
	}
	if ( '' === $acronym ) {
		$acronym = get_bloginfo( 'name' );
	}
	$kickoff = '<p>All partners came together for the official kick-off of ' . esc_html( $acronym ) . '. The partners agreed on the work plan, shared responsibilities and the first milestones for the months ahead.</p><h2>A shared ambition</h2><p>Together, the partnership will build training resources, facilitate exchange and make the project results accessible to trainers, learners and organisations across Europe.</p><blockquote><p>This demo article can be edited or deleted once your real news is published.</p></blockquote>';
	$newsletter = '<p>Welcome to the first ' . esc_html( $acronym ) . ' newsletter. This edition introduces the partnership, the main objectives and the activities planned for the coming months.</p><h2>What is next?</h2><p>The next steps include the first partner meeting, the collection of good practices and the preparation of the first training contents. Stay tuned for the next edition.</p><ul><li>Meet the five partner organisations</li><li>Discover the planned deliverables</li><li>Follow upcoming events and training activities</li></ul>';
	$article = '<p>This demo article illustrates how a project site can share ideas, field experience and practical resources in a simple card-based format.</p><h2>Working across sectors</h2><p>By connecting education, training, prisons, employers and communities, the partnership creates new opportunities for people to develop skills and move towards employment.</p><p>Use this page as a model for future articles: a clear title, a short introduction, structured subheadings and links to related deliverables or partners.</p>';
	epc_site_content_upsert_demo_post( 'demo-kickoff', $acronym . ' kick-off: five partners launch the project', 'A look back at the first meeting, shared priorities and the work plan for the coming months.', $kickoff, 28 );
	epc_site_content_upsert_demo_post( 'demo-newsletter', $acronym . ' newsletter #1 — First steps and upcoming milestones', 'The first newsletter introduces the partnership, the project priorities and what comes next.', $newsletter, 14 );
	epc_site_content_upsert_demo_post( 'demo-article', 'Democase: how networked training can open pathways to work', 'A short illustrated article presenting the approach and the people at the heart of the project.', $article, 3 );
}

function epc_site_content_parallax_banner_block() {
	$image   = function_exists( 'epc_demo_image_url' ) ? epc_demo_image_url( 'demo-coaching-1200x800.jpg' ) : '';
	$contact = epc_site_content_contact_page_url();
	$eyebrow = esc_html__( 'Learning across Europe', 'erasmus-project-core' );
	$title   = esc_html__( 'Skills and opportunities that move with you', 'erasmus-project-core' );
	$lead    = esc_html__( 'A partnership connecting education, training, prisons and employers to open new pathways to work. Replace this photo with your own project image.', 'erasmus-project-core' );
	$cta1    = esc_html__( 'Discover the project', 'erasmus-project-core' );
	$cta2    = esc_html__( 'Contact us', 'erasmus-project-core' );
	$alt     = esc_attr__( 'Demo photo 1200 by 800 pixels, replace with your own image', 'erasmus-project-core' );
	$url     = esc_url( $image );
	$json    = wp_json_encode( $image );
	return '<!-- wp:cover {"url":' . $json . ',"dimRatio":60,"overlayColor":"primary","minHeight":460,"minHeightUnit":"px","align":"full","className":"epc-parallax epc-parallax--banner epc-pattern-banner epc-pattern-parallax"} -->' . "\n"
		. '<div class="wp-block-cover alignfull epc-parallax epc-parallax--banner epc-pattern-banner epc-pattern-parallax" style="min-height:460px"><span aria-hidden="true" class="wp-block-cover__background has-primary-background-color has-background-dim-60 has-background-dim"></span><img class="wp-block-cover__image-background" alt="' . $alt . '" src="' . $url . '" data-object-fit="cover" width="1200" height="800"/><div class="wp-block-cover__inner-container">' . "\n"
		. '<!-- wp:group {"layout":{"type":"constrained","contentSize":"760px"},"className":"epc-pattern-banner__content"} -->' . "\n"
		. '<div class="wp-block-group epc-pattern-banner__content"><!-- wp:paragraph {"className":"epc-pattern-eyebrow"} -->' . "\n"
		. '<p class="epc-pattern-eyebrow">' . $eyebrow . '</p>' . "\n"
		. '<!-- /wp:paragraph -->' . "\n\n"
		. '<!-- wp:heading {"level":2,"className":"epc-pattern-banner__title"} -->' . "\n"
		. '<h2 class="wp-block-heading epc-pattern-banner__title">' . $title . '</h2>' . "\n"
		. '<!-- /wp:heading -->' . "\n\n"
		. '<!-- wp:paragraph {"className":"epc-pattern-banner__lead"} -->' . "\n"
		. '<p class="epc-pattern-banner__lead">' . $lead . '</p>' . "\n"
		. '<!-- /wp:paragraph -->' . "\n\n"
		. '<!-- wp:buttons -->' . "\n"
		. '<div class="wp-block-buttons"><!-- wp:button {"className":"is-style-fill"} -->' . "\n"
		. '<div class="wp-block-button is-style-fill"><a class="wp-block-button__link wp-element-button" href="#project">' . $cta1 . '</a></div>' . "\n"
		. '<!-- /wp:button -->' . "\n\n"
		. '<!-- wp:button {"className":"is-style-outline"} -->' . "\n"
		. '<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $contact ) . '">' . $cta2 . '</a></div>' . "\n"
		. '<!-- /wp:button --></div>' . "\n"
		. '<!-- /wp:buttons --></div>' . "\n"
		. '<!-- /wp:group --></div></div>' . "\n"
		. '<!-- /wp:cover -->';
}

function epc_site_content_parallax_split_block() {
	$image   = function_exists( 'epc_demo_image_url' ) ? epc_demo_image_url( 'demo-workshop-1200x800.jpg' ) : '';
	$alt     = esc_attr__( 'Demo workshop image 1200 by 800 pixels, replace with your own photo', 'erasmus-project-core' );
	$eyebrow = esc_html__( 'From the field', 'erasmus-project-core' );
	$title   = esc_html__( 'Learning together, across borders', 'erasmus-project-core' );
	$text    = esc_html__( 'Use this section to tell a concrete story: a workshop, a shared practice or a result co-built by the partners. The image moves gently while you scroll; replace it with any 1200 × 800 px photo.', 'erasmus-project-core' );
	$cta     = esc_html__( 'See the results', 'erasmus-project-core' );
	$url     = esc_url( $image );
	return '<!-- wp:group {"align":"full","className":"epc-section epc-parallax-split-section epc-pattern-parallax-split","layout":{"type":"constrained","contentSize":"1240px"}} -->' . "\n"
		. '<div class="wp-block-group alignfull epc-section epc-parallax-split-section epc-pattern-parallax-split"><!-- wp:columns {"verticalAlignment":"center","className":"epc-parallax-split"} -->' . "\n"
		. '<div class="wp-block-columns are-vertically-aligned-center epc-parallax-split"><!-- wp:column {"width":"52%","className":"epc-parallax-media"} -->' . "\n"
		. '<div class="wp-block-column epc-parallax-media" style="flex-basis:52%"><!-- wp:image {"sizeSlug":"large","linkDestination":"none","className":"epc-parallax-media__image"} -->' . "\n"
		. '<figure class="wp-block-image size-large epc-parallax-media__image"><img src="' . $url . '" alt="' . $alt . '" width="1200" height="800"/></figure>' . "\n"
		. '<!-- /wp:image --></div>' . "\n"
		. '<!-- /wp:column -->' . "\n\n"
		. '<!-- wp:column {"width":"48%","className":"epc-parallax-split__content"} -->' . "\n"
		. '<div class="wp-block-column epc-parallax-split__content" style="flex-basis:48%"><!-- wp:paragraph {"className":"epc-pattern-eyebrow"} -->' . "\n"
		. '<p class="epc-pattern-eyebrow">' . $eyebrow . '</p>' . "\n"
		. '<!-- /wp:paragraph -->' . "\n\n"
		. '<!-- wp:heading {"level":2} -->' . "\n"
		. '<h2 class="wp-block-heading">' . $title . '</h2>' . "\n"
		. '<!-- /wp:heading -->' . "\n\n"
		. '<!-- wp:paragraph -->' . "\n"
		. '<p>' . $text . '</p>' . "\n"
		. '<!-- /wp:paragraph -->' . "\n\n"
		. '<!-- wp:buttons -->' . "\n"
		. '<div class="wp-block-buttons"><!-- wp:button {"className":"is-style-outline"} -->' . "\n"
		. '<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="#deliverables">' . $cta . '</a></div>' . "\n"
		. '<!-- /wp:button --></div>' . "\n"
		. '<!-- /wp:buttons --></div>' . "\n"
		. '<!-- /wp:column --></div>' . "\n"
		. '<!-- /wp:columns --></div>' . "\n"
		. '<!-- /wp:group -->';
}

function epc_site_content_home_parallax_blocks() {
	return epc_site_content_parallax_banner_block() . "\n" . epc_site_content_parallax_split_block();
}

function epc_site_content_maybe_add_home_parallax() {
	if ( '1.0.0' === get_option( 'epc_site_content_home_parallax' ) ) {
		return;
	}
	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	$home_id = epc_site_content_page_id( 'home' );
	if ( ! $home_id ) {
		return;
	}
	$content = (string) get_post_field( 'post_content', $home_id );
	if ( false === strpos( $content, 'epc-parallax' ) ) {
		$banner = epc_site_content_parallax_banner_block();
		$split  = epc_site_content_parallax_split_block();
		$hero   = '<!-- wp:shortcode -->' . "\n" . '[epc_home_actions]' . "\n" . '<!-- /wp:shortcode -->';
		$about  = '<!-- wp:shortcode -->' . "\n" . '[epc_home_about]' . "\n" . '<!-- /wp:shortcode -->';
		if ( false !== strpos( $content, $hero ) ) {
			$content = str_replace( $hero, $hero . "\n" . $banner, $content );
		} else {
			$content = $banner . "\n" . $content;
		}
		if ( false !== strpos( $content, $about ) ) {
			$content = str_replace( $about, $about . "\n" . $split, $content );
		} else {
			$content .= "\n" . $split;
		}
		wp_update_post( array( 'ID' => $home_id, 'post_content' => $content ) );
	}
	update_option( 'epc_site_content_home_parallax', '1.0.0' );
}
add_action( 'init', 'epc_site_content_maybe_add_home_parallax', 31 );


/**
 * Editable home intro: a slider assembled only from core Cover, Group, Heading,
 * Paragraph and Button blocks, so each slide is edited and translated in the
 * page editor. assets/js/slider.js enhances it progressively on the front end.
 */
function epc_site_content_slider_slide( $args ) {
	$args = array_merge(
		array(
			'class'    => 'epc-slide',
			'image'    => '',
			'alt'      => '',
			'width'    => 1200,
			'height'   => 800,
			'eyebrow'  => '',
			'title'    => '',
			'level'    => 2,
			'subtitle' => '',
			'lead'     => '',
			'buttons'  => array(),
		),
		$args
	);

	$level   = 1 === (int) $args['level'] ? 'h1' : 'h2';
	$buttons = '';
	foreach ( $args['buttons'] as $button ) {
		$class    = 'accent' === $button['style'] ? 'epc-slide__cta epc-slide__cta--accent' : 'epc-slide__cta epc-slide__cta--ghost';
		$buttons .= '<!-- wp:button {"className":"' . $class . '"} -->' . "\n"
			. '<div class="wp-block-button ' . $class . '"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $button['url'] ) . '">' . esc_html( $button['label'] ) . '</a></div>' . "\n"
			. '<!-- /wp:button -->' . "\n\n";
	}
	$buttons = trim( $buttons );

	$image = esc_url( $args['image'] );
	$class = esc_attr( $args['class'] );

	$html  = '<!-- wp:cover {"url":"' . $image . '","dimRatio":60,"overlayColor":"primary","minHeight":560,"minHeightUnit":"px","align":"full","className":"' . $class . '"} -->' . "\n";
	$html .= '<div class="wp-block-cover alignfull ' . $class . '" style="min-height:560px"><span aria-hidden="true" class="wp-block-cover__background has-primary-background-color has-background-dim-60 has-background-dim"></span><img class="wp-block-cover__image-background" alt="' . esc_attr( $args['alt'] ) . '" src="' . $image . '" data-object-fit="cover" width="' . absint( $args['width'] ) . '" height="' . absint( $args['height'] ) . '"/><div class="wp-block-cover__inner-container">' . "\n";
	$html .= '<!-- wp:group {"layout":{"type":"constrained","contentSize":"760px"},"className":"epc-slide__content"} -->' . "\n";
	$html .= '<div class="wp-block-group epc-slide__content">' . "\n";
	if ( '' !== $args['eyebrow'] ) {
		$html .= '<!-- wp:paragraph {"className":"epc-slide__eyebrow"} -->' . "\n" . '<p class="epc-slide__eyebrow">' . esc_html( $args['eyebrow'] ) . '</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n";
	}
	if ( '' !== $args['title'] ) {
		$html .= '<!-- wp:heading {"level":' . (int) $args['level'] . ',"className":"epc-slide__title"} -->' . "\n" . '<' . $level . ' class="wp-block-heading epc-slide__title">' . esc_html( $args['title'] ) . '</' . $level . '>' . "\n" . '<!-- /wp:heading -->' . "\n\n";
	}
	if ( '' !== $args['subtitle'] ) {
		$html .= '<!-- wp:paragraph {"className":"epc-slide__subtitle"} -->' . "\n" . '<p class="epc-slide__subtitle">' . esc_html( $args['subtitle'] ) . '</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n";
	}
	if ( '' !== $args['lead'] ) {
		$html .= '<!-- wp:paragraph {"className":"epc-slide__lead"} -->' . "\n" . '<p class="epc-slide__lead">' . esc_html( $args['lead'] ) . '</p>' . "\n" . '<!-- /wp:paragraph -->' . "\n\n";
	}
	if ( '' !== $buttons ) {
		$html .= '<!-- wp:buttons {"className":"epc-slide__actions"} -->' . "\n" . '<div class="wp-block-buttons epc-slide__actions">' . $buttons . '</div>' . "\n" . '<!-- /wp:buttons -->' . "\n";
	}
	$html .= '</div>' . "\n" . '<!-- /wp:group --></div></div>' . "\n" . '<!-- /wp:cover -->';

	return $html;
}

function epc_site_content_home_slider_block() {
	$project_id = epc_site_content_project_id();
	$acronym    = '';
	$summary    = '';
	$programme  = '';
	$title      = '';
	if ( $project_id ) {
		$project   = get_post( $project_id );
		$acronym   = trim( (string) epc_site_content_field( $project_id, 'acronym' ) );
		$programme = trim( (string) epc_site_content_field( $project_id, 'programme' ) );
		if ( $project ) {
			$title = get_the_title( $project_id );
			if ( '' === $acronym ) {
				$acronym = $title;
			}
			$summary = trim( (string) $project->post_excerpt );
			if ( '' === $summary ) {
				$summary = wp_trim_words( wp_strip_all_tags( (string) $project->post_content ), 32 );
			}
		}
	}
	if ( '' === $acronym ) {
		$acronym = get_bloginfo( 'name' );
	}
	if ( '' === $programme ) {
		$programme = __( 'Erasmus+ cooperation partnership', 'erasmus-project-core' );
	}
	if ( $title === $acronym ) {
		$title = '';
	}

	$image_1          = function_exists( 'epc_demo_image_url' ) ? epc_demo_image_url( 'demo-classroom-1200x800.jpg' ) : '';
	$image_2          = function_exists( 'epc_demo_image_url' ) ? epc_demo_image_url( 'demo-workshop-1200x800.jpg' ) : '';
	$image_3          = function_exists( 'epc_demo_image_url' ) ? epc_demo_image_url( 'demo-partners-1600x900.jpg' ) : '';
	$deliverables_url = epc_site_content_page_url( 'deliverables', 'project-deliverables' );
	$partners_url     = epc_site_content_page_url( 'partners', 'project-partners' );

	$slides = array(
		epc_site_content_slider_slide(
			array(
				'class'    => 'epc-slide epc-slide--identity',
				'image'    => $image_1,
				'alt'      => __( 'Demo photo: a vocational training classroom, replace with your own image', 'erasmus-project-core' ),
				'eyebrow'  => $programme,
				'title'    => $acronym,
				'level'    => 1,
				'subtitle' => $title,
				'lead'     => $summary,
				'buttons'  => array(
					array( 'label' => __( 'Explore the deliverables', 'erasmus-project-core' ), 'url' => $deliverables_url, 'style' => 'accent' ),
					array( 'label' => __( 'Meet the partners', 'erasmus-project-core' ), 'url' => $partners_url, 'style' => 'ghost' ),
				),
			)
		),
		epc_site_content_slider_slide(
			array(
				'class'   => 'epc-slide epc-slide--practice',
				'image'   => $image_2,
				'alt'     => __( 'Demo photo: a training workshop, replace with your own image', 'erasmus-project-core' ),
				'eyebrow' => __( 'Learning together', 'erasmus-project-core' ),
				'title'   => __( 'Training, exchange and shared practice', 'erasmus-project-core' ),
				'level'   => 2,
				'lead'    => __( 'The partners build training resources, exchange practices and open new pathways to employment for trainers, learners and organisations across Europe.', 'erasmus-project-core' ),
				'buttons' => array(
					array( 'label' => __( 'Discover the project', 'erasmus-project-core' ), 'url' => '#project', 'style' => 'accent' ),
				),
			)
		),
		epc_site_content_slider_slide(
			array(
				'class'   => 'epc-slide epc-slide--results',
				'image'   => $image_3,
				'width'   => 1600,
				'height'  => 900,
				'alt'     => __( 'Demo photo: partner organisations working together, replace with your own image', 'erasmus-project-core' ),
				'eyebrow' => __( 'Project results', 'erasmus-project-core' ),
				'title'   => __( 'Open resources you can use', 'erasmus-project-core' ),
				'level'   => 2,
				'lead'    => __( 'Explore the project deliverables: practical resources produced by the partnership for trainers, social operators and partner organisations.', 'erasmus-project-core' ),
				'buttons' => array(
					array( 'label' => __( 'See all deliverables', 'erasmus-project-core' ), 'url' => $deliverables_url, 'style' => 'accent' ),
				),
			)
		),
	);

	return '<!-- wp:group {"align":"full","className":"epc-slider epc-pattern-slider epc-home-intro","layout":{"type":"default"}} -->' . "\n"
		. '<div class="wp-block-group alignfull epc-slider epc-pattern-slider epc-home-intro">' . "\n"
		. implode( "\n", $slides ) . "\n"
		. '</div>' . "\n"
		. '<!-- /wp:group -->';
}

function epc_site_content_maybe_add_home_slider() {
	if ( '1.0.0' === get_option( 'epc_site_content_home_slider' ) ) {
		return;
	}
	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	$home_id = epc_site_content_page_id( 'home' );
	if ( ! $home_id ) {
		return;
	}
	$content = (string) get_post_field( 'post_content', $home_id );
	if ( false === strpos( $content, 'epc-slider' ) ) {
		$hero = '<!-- wp:shortcode -->' . "\n" . '[epc_home_hero]' . "\n" . '<!-- /wp:shortcode -->';
		if ( false !== strpos( $content, $hero ) ) {
			$content = trim( str_replace( $hero, '', $content ) );
		}
		$slider  = epc_site_content_home_slider_block();
		$content = '' === $content ? $slider : $slider . "\n" . $content;
		wp_update_post( array( 'ID' => $home_id, 'post_content' => $content ) );
	}
	update_option( 'epc_site_content_home_slider', '1.0.0' );
}
add_action( 'init', 'epc_site_content_maybe_add_home_slider', 33 );

function epc_site_content_ensure( $project_id = 0, $refresh = false ) {
	$project_id = $project_id ? absint( $project_id ) : epc_site_content_project_id();
	if ( ! $project_id ) {
		return false;
	}
	$home_content = epc_site_content_home_slider_block()
		. "\n" . epc_site_content_shortcode_blocks( array( 'epc_home_actions' ) )
		. "\n" . epc_site_content_parallax_banner_block()
		. "\n" . epc_site_content_shortcode_blocks( array( 'epc_home_about' ) )
		. "\n" . epc_site_content_parallax_split_block()
		. "\n" . epc_site_content_shortcode_blocks( array( 'epc_home_deliverables', 'epc_home_partners', 'epc_home_news', 'epc_contact_section compact="1"' ) );
	$home = epc_site_content_upsert_page(
		'home',
		'Home',
		'home',
		$home_content,
		$refresh
	);
	$deliverables = epc_site_content_upsert_page(
		'deliverables',
		'Deliverables',
		'project-deliverables',
		epc_site_content_deliverables_counters_block() . "\n" . epc_site_content_shortcode_blocks( array( 'epc_deliverables_overview' ) ),
		$refresh
	);
	$news = epc_site_content_upsert_page(
		'news',
		'News',
		'news',
		epc_site_content_shortcode_blocks( array( 'epc_news_cards limit="-1" title="Latest news" heading_level="1"' ) ),
		$refresh
	);
	$partners = epc_site_content_upsert_page(
		'partners',
		'Partners',
		'project-partners',
		epc_site_content_shortcode_blocks( array( 'epc_partners_grid limit="-1" title="Project partners" heading_level="1"' ) ),
		$refresh
	);
	$contact = epc_site_content_upsert_page(
		'contact',
		'Contact',
		'contact',
		epc_site_content_shortcode_blocks( array( 'epc_contact_section heading_level="1"' ) ),
		$refresh
	);
	epc_site_content_ensure_demo_news();
	if ( $home ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home );
	}
	update_option( 'epc_site_content_version', EPC_SITE_CONTENT_VERSION );
	if ( $home || $deliverables || $news || $partners || $contact ) {
		flush_rewrite_rules( false );
	}
	return array(
		'home' => $home,
		'deliverables' => $deliverables,
		'news' => $news,
		'partners' => $partners,
		'contact' => $contact,
	);
}

function epc_site_content_maybe_backfill() {
	if ( get_option( 'epc_site_content_version' ) === EPC_SITE_CONTENT_VERSION ) {
		return;
	}
	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	if ( ! epc_site_content_project_id() ) {
		return;
	}
	epc_site_content_ensure( 0, true );
}
add_action( 'init', 'epc_site_content_maybe_backfill', 30 );

function epc_site_content_body_class( $classes ) {
	if ( ( is_page() || is_front_page() ) && get_post_meta( get_queried_object_id(), '_epc_site_page', true ) ) {
		$classes[] = 'epc-site-page';
	}
	return $classes;
}
add_filter( 'body_class', 'epc_site_content_body_class' );

function epc_site_content_initials( $text ) {
	$words = preg_split( '/\s+/u', trim( wp_strip_all_tags( (string) $text ) ) );
	if ( ! $words ) {
		return '•';
	}
	$initials = '';
	foreach ( array_slice( $words, 0, 2 ) as $word ) {
		if ( '' === $word ) {
			continue;
		}
		$initials .= function_exists( 'mb_substr' ) ? mb_substr( $word, 0, 1 ) : substr( $word, 0, 1 );
	}
	return $initials ? strtoupper( $initials ) : '•';
}

function epc_site_content_period( $start, $end ) {
	$start = (string) $start;
	$end   = (string) $end;
	if ( '' === $start && '' === $end ) {
		return '';
	}
	if ( '' !== $start && '' !== $end ) {
		$s = substr( $start, 0, 4 );
		$e = substr( $end, 0, 4 );
		return $s === $e ? $s : $s . ' — ' . $e;
	}
	return '' !== $start ? substr( $start, 0, 4 ) : substr( $end, 0, 4 );
}

function epc_site_content_section_header( $title, $intro = '', $level = '2', $eyebrow = '' ) {
	$level = in_array( (string) $level, array( '1', '2', '3' ), true ) ? (string) $level : '2';
	$html  = '<header class="epc-section-head">';
	if ( '' !== $eyebrow ) {
		$html .= '<p class="epc-eyebrow">' . esc_html( $eyebrow ) . '</p>';
	}
	if ( '' !== $title ) {
		$html .= '<h' . $level . '>' . esc_html( $title ) . '</h' . $level . '>';
	}
	if ( '' !== $intro ) {
		$html .= '<p class="epc-section-lead">' . esc_html( $intro ) . '</p>';
	}
	return $html . '</header>';
}

function epc_home_hero_shortcode() {
	$project_id = epc_site_content_project_id();
	if ( ! $project_id ) {
		return '';
	}
	$project = get_post( $project_id );
	if ( ! $project ) {
		return '';
	}
	$acronym = (string) epc_site_content_field( $project_id, 'acronym' );
	$title   = get_the_title( $project_id );
	$summary = trim( (string) $project->post_excerpt );
	if ( '' === $summary ) {
		$summary = wp_trim_words( wp_strip_all_tags( (string) $project->post_content ), 42 );
	}
	$programme = (string) epc_site_content_field( $project_id, 'programme' );
	$period = epc_site_content_period( epc_site_content_field( $project_id, 'start_date' ), epc_site_content_field( $project_id, 'end_date' ) );
	$settings = function_exists( 'epc_get_settings' ) ? epc_get_settings() : array();
	$logo_id  = isset( $settings['project_logo_id'] ) ? absint( $settings['project_logo_id'] ) : 0;
	$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'large' ) : '';
	$deliverables = wp_count_posts( 'epc_deliverable' );
	$partners     = wp_count_posts( 'partner' );
	$deliverables_count = isset( $deliverables->publish ) ? absint( $deliverables->publish ) : 0;
	$partners_count     = isset( $partners->publish ) ? absint( $partners->publish ) : 0;
	$countries = array();
	$partner_ids = get_posts( array( 'post_type' => 'partner', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'suppress_filters' => true ) );
	foreach ( $partner_ids as $partner_id ) {
		$country = trim( wp_strip_all_tags( (string) epc_site_content_field( $partner_id, 'country' ) ) );
		if ( '' !== $country ) {
			$countries[ strtolower( $country ) ] = 1;
		}
	}
	$countries_count = count( $countries );
	$deliverables_url = epc_site_content_page_url( 'deliverables', 'project-deliverables' );
	$partners_url     = epc_site_content_page_url( 'partners', 'project-partners' );
	ob_start();
	?>
	<section class="epc-hero">
		<div class="epc-container epc-hero__grid">
			<div class="epc-hero__copy">
				<p class="epc-eyebrow epc-eyebrow--light"><?php echo esc_html( $programme ? $programme : __( 'Erasmus+ cooperation partnership', 'erasmus-project-core' ) ); ?></p>
				<h1><?php echo esc_html( $acronym ? $acronym : $title ); ?></h1>
				<?php if ( $title && $title !== $acronym ) : ?>
					<p class="epc-hero__title"><?php echo esc_html( $title ); ?></p>
				<?php endif; ?>
				<?php if ( $summary ) : ?>
					<p class="epc-hero__lead"><?php echo esc_html( $summary ); ?></p>
				<?php endif; ?>
				<div class="epc-hero__meta">
					<?php if ( $period ) : ?><span><?php echo esc_html( $period ); ?></span><?php endif; ?>
					<?php if ( $countries_count ) : ?><span><?php echo esc_html( sprintf( _n( '%d country', '%d countries', $countries_count, 'erasmus-project-core' ), $countries_count ) ); ?></span><?php endif; ?>
					<span><?php echo esc_html( sprintf( _n( '%d partner', '%d partners', $partners_count, 'erasmus-project-core' ), $partners_count ) ); ?></span>
				</div>
				<div class="epc-hero__actions">
					<a class="epc-btn epc-btn--accent" href="<?php echo esc_url( $deliverables_url ); ?>"><?php esc_html_e( 'Explore the deliverables', 'erasmus-project-core' ); ?></a>
					<a class="epc-btn epc-btn--ghost" href="<?php echo esc_url( $partners_url ); ?>"><?php esc_html_e( 'Meet the partners', 'erasmus-project-core' ); ?></a>
				</div>
			</div>
			<div class="epc-hero__panel">
				<div class="epc-hero__logo-wrap">
					<?php if ( $logo_url ) : ?>
						<img class="epc-hero__logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="eager" decoding="async">
					<?php else : ?>
						<span class="epc-hero__monogram" aria-hidden="true"><?php echo esc_html( epc_site_content_initials( $acronym ? $acronym : $title ) ); ?></span>
					<?php endif; ?>
				</div>
				<div class="epc-hero__stats">
					<div class="epc-hero__stat"><strong><?php echo esc_html( (string) $partners_count ); ?></strong><span><?php esc_html_e( 'partners', 'erasmus-project-core' ); ?></span></div>
					<div class="epc-hero__stat"><strong><?php echo esc_html( (string) $deliverables_count ); ?></strong><span><?php esc_html_e( 'deliverables', 'erasmus-project-core' ); ?></span></div>
					<div class="epc-hero__stat"><strong><?php echo esc_html( (string) $countries_count ); ?></strong><span><?php esc_html_e( 'countries', 'erasmus-project-core' ); ?></span></div>
				</div>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'epc_home_hero', 'epc_home_hero_shortcode' );

function epc_home_actions_shortcode() {
	$deliverables = wp_count_posts( 'epc_deliverable' );
	$partners     = wp_count_posts( 'partner' );
	$posts        = wp_count_posts( 'post' );
	$dc = isset( $deliverables->publish ) ? absint( $deliverables->publish ) : 0;
	$pc = isset( $partners->publish ) ? absint( $partners->publish ) : 0;
	$nc = isset( $posts->publish ) ? absint( $posts->publish ) : 0;
	$cards = array(
		array( '01', __( 'Deliverables', 'erasmus-project-core' ), sprintf( _n( '%d concrete project result to discover and use.', '%d concrete project results to discover and use.', $dc, 'erasmus-project-core' ), $dc ), epc_site_content_page_url( 'deliverables', 'project-deliverables' ), __( 'Browse all deliverables', 'erasmus-project-core' ) ),
		array( '02', __( 'Partners', 'erasmus-project-core' ), __( 'Meet the organisations working together across Europe.', 'erasmus-project-core' ), epc_site_content_page_url( 'partners', 'project-partners' ), sprintf( __( 'Discover %d partners', 'erasmus-project-core' ), $pc ) ),
		array( '03', __( 'News', 'erasmus-project-core' ), sprintf( _n( '%d story to follow the project milestones.', '%d stories to follow the project milestones.', $nc, 'erasmus-project-core' ), $nc ), epc_site_content_page_url( 'news', 'news' ), __( 'Read the latest news', 'erasmus-project-core' ) ),
		array( '04', __( 'Contact', 'erasmus-project-core' ), __( 'Have a question, an idea or an event to share?', 'erasmus-project-core' ), epc_site_content_page_url( 'contact', 'contact' ), __( 'Get in touch', 'erasmus-project-core' ) ),
	);
	ob_start();
	?>
	<section class="epc-section epc-actions-section">
		<div class="epc-container">
			<?php echo epc_site_content_section_header( __( 'Take action', 'erasmus-project-core' ), __( 'Four direct entry points to explore the project and its results.', 'erasmus-project-core' ), '2', __( 'Start here', 'erasmus-project-core' ) ); ?>
			<div class="epc-actions-grid">
				<?php foreach ( $cards as $card ) : ?>
					<a class="epc-action-card" href="<?php echo esc_url( $card[3] ); ?>">
						<span class="epc-action-card__number"><?php echo esc_html( $card[0] ); ?></span>
						<span class="epc-action-card__content">
							<span class="epc-action-card__title"><?php echo esc_html( $card[1] ); ?></span>
							<span class="epc-action-card__text"><?php echo esc_html( $card[2] ); ?></span>
							<span class="epc-action-card__link"><?php echo esc_html( $card[4] ); ?> <span aria-hidden="true">→</span></span>
						</span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'epc_home_actions', 'epc_home_actions_shortcode' );

function epc_home_about_shortcode() {
	$project_id = epc_site_content_project_id();
	if ( ! $project_id ) {
		return '';
	}
	$project = get_post( $project_id );
	if ( ! $project ) {
		return '';
	}
	$acronym = (string) epc_site_content_field( $project_id, 'acronym' );
	$programme = (string) epc_site_content_field( $project_id, 'programme' );
	$coordinator = (string) epc_site_content_field( $project_id, 'coordinator' );
	$period = epc_site_content_period( epc_site_content_field( $project_id, 'start_date' ), epc_site_content_field( $project_id, 'end_date' ) );
	$website = (string) epc_site_content_field( $project_id, 'website' );
	$content = apply_filters( 'the_content', $project->post_content );
	ob_start();
	?>
	<section id="project" class="epc-section epc-about-section">
		<div class="epc-container epc-about-grid">
			<div class="epc-about-copy">
				<p class="epc-eyebrow"><?php esc_html_e( 'The project', 'erasmus-project-core' ); ?></p>
				<h2><?php echo esc_html( sprintf( __( 'About %s', 'erasmus-project-core' ), $acronym ? $acronym : get_the_title( $project_id ) ) ); ?></h2>
				<div class="epc-prose"><?php echo wp_kses_post( $content ); ?></div>
			</div>
			<aside class="epc-fact-card">
				<h3><?php esc_html_e( 'At a glance', 'erasmus-project-core' ); ?></h3>
				<dl>
					<?php if ( $programme ) : ?><div><dt><?php esc_html_e( 'Programme', 'erasmus-project-core' ); ?></dt><dd><?php echo esc_html( $programme ); ?></dd></div><?php endif; ?>
					<?php if ( $coordinator ) : ?><div><dt><?php esc_html_e( 'Coordinator', 'erasmus-project-core' ); ?></dt><dd><?php echo esc_html( $coordinator ); ?></dd></div><?php endif; ?>
					<?php if ( $period ) : ?><div><dt><?php esc_html_e( 'Period', 'erasmus-project-core' ); ?></dt><dd><?php echo esc_html( $period ); ?></dd></div><?php endif; ?>
					<?php if ( $website ) : ?><div><dt><?php esc_html_e( 'Website', 'erasmus-project-core' ); ?></dt><dd><a href="<?php echo esc_url( $website ); ?>"><?php echo esc_html( $website ); ?></a></dd></div><?php endif; ?>
				</dl>
			</aside>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'epc_home_about', 'epc_home_about_shortcode' );

function epc_site_content_deliverable_card( $deliverable_id, $detailed = false ) {
	$post = get_post( $deliverable_id );
	if ( ! $post ) {
		return '';
	}
	$type = (string) epc_site_content_field( $post->ID, 'deliverable_type' );
	$summary = trim( (string) $post->post_excerpt );
	if ( '' === $summary ) {
		$summary = wp_trim_words( wp_strip_all_tags( (string) $post->post_content ), $detailed ? 42 : 22 );
	}
	$period = epc_site_content_period( get_post_meta( $post->ID, '_epc_start_date', true ), get_post_meta( $post->ID, '_epc_end_date', true ) );
	$url = get_permalink( $post->ID );
	ob_start();
	?>
	<article class="epc-filterable-card epc-deliverable-card<?php echo $detailed ? ' epc-deliverable-card--detail' : ''; ?>">
		<div class="epc-card-meta">
			<?php if ( $type ) : ?><span class="epc-badge"><?php echo esc_html( ucwords( str_replace( array( '_', '-' ), ' ', $type ) ) ); ?></span><?php endif; ?>
		</div>
		<h3><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a></h3>
		<?php if ( $summary ) : ?><p><?php echo esc_html( $summary ); ?></p><?php endif; ?>
		<div class="epc-card-footer">
			<?php if ( $period ) : ?><span class="epc-period"><?php echo esc_html( $period ); ?></span><?php endif; ?>
			<a class="epc-text-link" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'View deliverable', 'erasmus-project-core' ); ?> <span aria-hidden="true">→</span></a>
		</div>
	</article>
	<?php
	return ob_get_clean();
}

/**
 * Hide the redundant leading work package code (WP1, WP2...) in deliverable titles on the public site.
 * The work package remains available in the editor and in the deliverables overview grouping.
 */
function epc_site_content_clean_deliverable_title( $title, $post_id = 0 ) {
	if ( is_admin() ) {
		return $title;
	}
	$post = get_post( $post_id );
	if ( ! $post || 'epc_deliverable' !== $post->post_type ) {
		return $title;
	}
	$clean = preg_replace( '/^\s*WP\s*\d+\s*(?:[:\x{2013}\x{2014}-]\s*)?/iu', '', (string) $title );
	return ( is_string( $clean ) && '' !== trim( $clean ) ) ? $clean : $title;
}
add_filter( 'the_title', 'epc_site_content_clean_deliverable_title', 10, 2 );

function epc_home_deliverables_shortcode() {
	$deliverables = get_posts(
		array(
			'post_type'      => 'epc_deliverable',
			'post_status'    => 'publish',
			'posts_per_page' => 6,
			'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			'suppress_filters' => true,
		)
	);
	if ( empty( $deliverables ) ) {
		return '';
	}
	$url = epc_site_content_page_url( 'deliverables', 'project-deliverables' );
	ob_start();
	?>
	<section id="deliverables" class="epc-section epc-section--tint epc-deliverables-section">
		<div class="epc-container">
			<div class="epc-section-head-row">
				<?php echo epc_site_content_section_header( __( 'Results and deliverables', 'erasmus-project-core' ), __( 'Training modules, guides and resources produced by the partnership.', 'erasmus-project-core' ), '2', __( 'Project outputs', 'erasmus-project-core' ) ); ?>
				<a class="epc-btn epc-btn--outline" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'All deliverables', 'erasmus-project-core' ); ?> <span aria-hidden="true">→</span></a>
			</div>
			<div class="epc-cards-grid epc-deliverables-grid">
				<?php foreach ( $deliverables as $deliverable ) { echo epc_site_content_deliverable_card( $deliverable->ID ); } ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'epc_home_deliverables', 'epc_home_deliverables_shortcode' );

function epc_site_content_deliverables_counters_block() {
	$replacements = array(
		'%%EYEBROW%%' => esc_html__( 'Project in numbers', 'erasmus-project-core' ),
		'%%TITLE%%'   => esc_html__( 'Training that makes a difference', 'erasmus-project-core' ),
		'%%V1%%'      => esc_html__( '80', 'erasmus-project-core' ),
		'%%L1%%'      => esc_html__( 'Trainers and social operators', 'erasmus-project-core' ),
		'%%V2%%'      => esc_html__( '15 h', 'erasmus-project-core' ),
		'%%L2%%'      => esc_html__( 'Hours of training', 'erasmus-project-core' ),
		'%%V3%%'      => esc_html__( '5', 'erasmus-project-core' ),
		'%%L3%%'      => esc_html__( 'Partner organisations', 'erasmus-project-core' ),
	);
	$html = <<<'HTML'
<!-- wp:group {"align":"full","className":"epc-counters-section epc-counters-section--band epc-pattern-counters-band","layout":{"type":"constrained","contentSize":"1240px"}} -->
<div class="wp-block-group alignfull epc-counters-section epc-counters-section--band epc-pattern-counters-band"><!-- wp:paragraph {"className":"epc-pattern-eyebrow"} -->
<p class="epc-pattern-eyebrow">%%EYEBROW%%</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":2,"className":"epc-counters-section__title"} -->
<h2 class="wp-block-heading epc-counters-section__title">%%TITLE%%</h2>
<!-- /wp:heading -->

<!-- wp:columns {"className":"epc-counters-grid"} -->
<div class="wp-block-columns epc-counters-grid"><!-- wp:column {"className":"epc-counter"} -->
<div class="wp-block-column epc-counter"><!-- wp:heading {"level":3,"className":"epc-counter__value"} -->
<h3 class="wp-block-heading epc-counter__value">%%V1%%</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"epc-counter__label"} -->
<p class="epc-counter__label">%%L1%%</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"className":"epc-counter"} -->
<div class="wp-block-column epc-counter"><!-- wp:heading {"level":3,"className":"epc-counter__value"} -->
<h3 class="wp-block-heading epc-counter__value">%%V2%%</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"epc-counter__label"} -->
<p class="epc-counter__label">%%L2%%</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"className":"epc-counter"} -->
<div class="wp-block-column epc-counter"><!-- wp:heading {"level":3,"className":"epc-counter__value"} -->
<h3 class="wp-block-heading epc-counter__value">%%V3%%</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"epc-counter__label"} -->
<p class="epc-counter__label">%%L3%%</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->
HTML;
	return strtr( $html, $replacements );
}

function epc_site_content_maybe_add_deliverables_counters() {
	if ( '1.0.0' === get_option( 'epc_site_content_deliverables_counters' ) ) {
		return;
	}
	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	$page_id = epc_site_content_page_id( 'deliverables' );
	if ( ! $page_id ) {
		return;
	}
	$content = (string) get_post_field( 'post_content', $page_id );
	if ( false === strpos( $content, 'epc-counters-section--band' ) ) {
		$block     = epc_site_content_deliverables_counters_block();
		$shortcode = '<!-- wp:shortcode -->' . "\n" . '[epc_deliverables_overview]' . "\n" . '<!-- /wp:shortcode -->';
		if ( false !== strpos( $content, $shortcode ) ) {
			$content = str_replace( $shortcode, $block . "\n" . $shortcode, $content );
		} else {
			$content = $block . "\n" . $content;
		}
		wp_update_post( array( 'ID' => $page_id, 'post_content' => $content ) );
	}
	update_option( 'epc_site_content_deliverables_counters', '1.0.0' );
}
add_action( 'init', 'epc_site_content_maybe_add_deliverables_counters', 32 );

function epc_deliverables_overview_shortcode() {
	$deliverables = get_posts(
		array(
			'post_type'      => 'epc_deliverable',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			'suppress_filters' => true,
		)
	);
	if ( empty( $deliverables ) ) {
		return '<section class="epc-section"><div class="epc-container"><p>' . esc_html__( 'Deliverables will be published soon.', 'erasmus-project-core' ) . '</p></div></section>';
	}
	$groups = array();
	foreach ( $deliverables as $deliverable ) {
		$wp_number = absint( get_post_meta( $deliverable->ID, '_epc_work_package', true ) );
		$group_key = $wp_number ? 'wp-' . $wp_number : 'other';
		if ( ! isset( $groups[ $group_key ] ) ) {
			$groups[ $group_key ] = array( 'number' => $wp_number, 'items' => array() );
		}
		$groups[ $group_key ]['items'][] = $deliverable;
	}
	ob_start();
	?>
	<section class="epc-section epc-deliverables-overview">
		<div class="epc-container">
			<?php echo epc_site_content_section_header( __( 'Deliverables', 'erasmus-project-core' ), __( 'Explore all the resources produced by the partnership, organised by work package.', 'erasmus-project-core' ), '1', __( 'Project results', 'erasmus-project-core' ) ); ?>
			<nav class="epc-anchor-nav" aria-label="<?php esc_attr_e( 'Deliverables by work package', 'erasmus-project-core' ); ?>">
				<?php foreach ( $groups as $anchor => $group ) : ?>
					<a href="#<?php echo esc_attr( $anchor ); ?>"><?php echo esc_html( $group['number'] ? sprintf( __( 'Work package %d', 'erasmus-project-core' ), $group['number'] ) : __( 'Other resources', 'erasmus-project-core' ) ); ?> <span><?php echo esc_html( (string) count( $group['items'] ) ); ?></span></a>
				<?php endforeach; ?>
			</nav>
			<?php foreach ( $groups as $anchor => $group ) : ?>
				<section id="<?php echo esc_attr( $anchor ); ?>" class="epc-wp-block">
					<div class="epc-wp-head">
						<h2><?php echo esc_html( $group['number'] ? sprintf( __( 'Work package %d', 'erasmus-project-core' ), $group['number'] ) : __( 'Other resources', 'erasmus-project-core' ) ); ?></h2>
						<span><?php echo esc_html( sprintf( _n( '%d deliverable', '%d deliverables', count( $group['items'] ), 'erasmus-project-core' ), count( $group['items'] ) ) ); ?></span>
					</div>
					<div class="epc-cards-grid epc-deliverables-grid epc-deliverables-grid--detail">
						<?php foreach ( $group['items'] as $deliverable ) { echo epc_site_content_deliverable_card( $deliverable->ID, true ); } ?>
					</div>
				</section>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'epc_deliverables_overview', 'epc_deliverables_overview_shortcode' );

function epc_site_content_partner_logo( $partner_id ) {
	$logo = epc_site_content_field( $partner_id, 'logo' );
	if ( is_array( $logo ) && isset( $logo['ID'] ) ) {
		$logo = $logo['ID'];
	}
	$logo_id = $logo ? absint( $logo ) : get_post_thumbnail_id( $partner_id );
	if ( $logo_id ) {
		return wp_get_attachment_image( $logo_id, 'medium', false, array( 'class' => 'epc-partner-logo', 'alt' => get_the_title( $partner_id ), 'loading' => 'lazy', 'decoding' => 'async' ) );
	}
	if ( function_exists( 'epc_partner_bundled_logo' ) ) {
		$bundled = epc_partner_bundled_logo( $partner_id );
		if ( ! empty( $bundled['url'] ) ) {
			$size   = ( ! empty( $bundled['path'] ) && is_readable( $bundled['path'] ) ) ? @getimagesize( $bundled['path'] ) : false;
			$width  = ( is_array( $size ) && ! empty( $size[0] ) ) ? absint( $size[0] ) : 320;
			$height = ( is_array( $size ) && ! empty( $size[1] ) ) ? absint( $size[1] ) : 160;
			return '<img class="epc-partner-logo epc-partner-logo--bundled" src="' . esc_url( $bundled['url'] ) . '" alt="' . esc_attr( get_the_title( $partner_id ) ) . '" width="' . esc_attr( (string) $width ) . '" height="' . esc_attr( (string) $height ) . '" loading="lazy" decoding="async">';
		}
	}
	return '<span class="epc-partner-monogram" aria-hidden="true">' . esc_html( epc_site_content_initials( get_the_title( $partner_id ) ) ) . '</span>';
}

function epc_site_content_partner_flag( $partner_id ) {
	$code = (string) epc_site_content_field( $partner_id, 'flag_code' );
	if ( function_exists( 'epc_valid_partner_flag_code' ) ) {
		$code = (string) epc_valid_partner_flag_code( $code );
	}
	if ( '' === $code ) {
		return '';
	}
	$src = function_exists( 'epc_asset_url' ) ? epc_asset_url( 'flags/4x3/' . $code . '.svg' ) : plugins_url( 'assets/flags/4x3/' . $code . '.svg', EPC_PATH . 'erasmus-project-core.php' );
	$label = function_exists( 'epc_partner_flag_label' ) ? epc_partner_flag_label( $partner_id, $code ) : __( 'Partner country flag', 'erasmus-project-core' );
	return '<img class="epc-partner-flag" src="' . esc_url( $src ) . '" alt="' . esc_attr( $label ) . '" width="32" height="24" loading="lazy" decoding="async">';
}

function epc_site_content_partner_card( $partner, $detailed = true ) {
	if ( is_numeric( $partner ) ) {
		$partner = get_post( $partner );
	}
	if ( ! $partner ) {
		return '';
	}
	$partner_id = (int) $partner->ID;
	$title      = get_the_title( $partner );
	$country    = trim( wp_strip_all_tags( (string) epc_site_content_field( $partner_id, 'country' ) ) );
	$location   = trim( (string) epc_site_content_field( $partner_id, 'location' ) );
	if ( '' === $location && function_exists( 'epc_partner_map_point' ) ) {
		$point = epc_partner_map_point( $partner_id );
		if ( $point && ! empty( $point['label'] ) ) {
			$location = (string) $point['label'];
		}
	}
	$website  = function_exists( 'epc_valid_social_url' ) ? epc_valid_social_url( epc_site_content_field( $partner_id, 'website' ) ) : '';
	$facebook = function_exists( 'epc_valid_social_url' ) ? epc_valid_social_url( epc_site_content_field( $partner_id, 'facebook_page' ) ) : '';
	$contact  = trim( (string) epc_site_content_field( $partner_id, 'contact-name' ) );
	$role     = trim( (string) epc_site_content_field( $partner_id, 'function' ) );
	$email    = trim( (string) epc_site_content_field( $partner_id, 'contact_mail' ) );
	if ( '' === $email ) {
		$email = trim( (string) epc_site_content_field( $partner_id, 'contact_email' ) );
	}
	$description = '';
	if ( $detailed ) {
		$raw_content = trim( (string) $partner->post_content );
		$raw_excerpt = trim( (string) $partner->post_excerpt );
		if ( '' !== $raw_content ) {
			$description = apply_filters( 'the_content', $partner->post_content );
		} elseif ( '' !== $raw_excerpt ) {
			$description = '<p>' . esc_html( $raw_excerpt ) . '</p>';
		}
	} else {
		$excerpt = trim( (string) $partner->post_excerpt );
		if ( '' === $excerpt ) {
			$excerpt = wp_trim_words( wp_strip_all_tags( (string) $partner->post_content ), 26 );
		}
		if ( '' !== $excerpt ) {
			$description = '<p>' . esc_html( $excerpt ) . '</p>';
		}
	}
	$partners_url = epc_site_content_page_url( 'partners', 'project-partners' );
	$facts        = array();
	if ( $contact ) {
		$contact_html = esc_html( $contact );
		if ( $role ) {
			$contact_html .= ' <span class="epc-partner-card__role">' . esc_html( $role ) . '</span>';
		}
		$facts[] = '<div><dt>' . esc_html__( 'Contact', 'erasmus-project-core' ) . '</dt><dd>' . $contact_html . '</dd></div>';
	}
	if ( $email && is_email( $email ) ) {
		$facts[] = '<div><dt>' . esc_html__( 'Email', 'erasmus-project-core' ) . '</dt><dd><a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a></dd></div>';
	}
	if ( $website ) {
		$facts[] = '<div><dt>' . esc_html__( 'Website', 'erasmus-project-core' ) . '</dt><dd><a href="' . esc_url( $website ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $website ) . '</a></dd></div>';
	}
	if ( $facebook ) {
		$facts[] = '<div><dt>' . esc_html__( 'Facebook', 'erasmus-project-core' ) . '</dt><dd><a href="' . esc_url( $facebook ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $facebook ) . '</a></dd></div>';
	}
	ob_start();
	?>
	<article class="epc-filterable-card epc-partner-card<?php echo $detailed ? ' epc-partner-card--detailed' : ''; ?>"<?php echo $detailed ? ' id="partner-' . esc_attr( (string) $partner_id ) . '"' : ''; ?>>
		<div class="epc-partner-card__top">
			<div class="epc-partner-card__logo"><?php echo wp_kses_post( epc_site_content_partner_logo( $partner_id ) ); ?></div>
			<div class="epc-partner-card__country"><?php echo wp_kses_post( epc_site_content_partner_flag( $partner_id ) ); ?><span><?php echo esc_html( $country ? $country : __( 'Partner', 'erasmus-project-core' ) ); ?></span></div>
		</div>
		<h3><?php echo esc_html( $title ); ?></h3>
		<?php if ( $location ) : ?><p class="epc-partner-card__location"><span class="epc-partner-card__pin" aria-hidden="true"></span><?php echo esc_html( $location ); ?></p><?php endif; ?>
		<?php if ( $description ) : ?><div class="epc-partner-card__description"><?php echo wp_kses_post( $description ); ?></div><?php endif; ?>
		<?php if ( $detailed && $facts ) : ?><dl class="epc-partner-card__facts"><?php echo wp_kses_post( implode( '', $facts ) ); ?></dl><?php endif; ?>
		<?php if ( ! $detailed ) : ?>
			<div class="epc-card-footer"><a class="epc-text-link" href="<?php echo esc_url( $partners_url . '#partner-' . $partner_id ); ?>"><?php esc_html_e( 'See partner details', 'erasmus-project-core' ); ?> <span aria-hidden="true">→</span></a></div>
		<?php endif; ?>
	</article>
	<?php
	return ob_get_clean();
}

function epc_partners_grid_shortcode( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'limit'         => -1,
			'title'         => 'Project partners',
			'heading_level' => '2',
			'intro'         => '',
			'show_map'      => '1',
			'detailed'      => '1',
		),
		$atts,
		'epc_partners_grid'
	);
	$limit    = intval( $atts['limit'] );
	$detailed = filter_var( $atts['detailed'], FILTER_VALIDATE_BOOLEAN );
	$show_map = filter_var( $atts['show_map'], FILTER_VALIDATE_BOOLEAN );
	$partners = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => 'publish',
			'posts_per_page'   => $limit ? $limit : -1,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	if ( empty( $partners ) ) {
		return '';
	}
	$intro = (string) $atts['intro'];
	if ( '' === $intro ) {
		$intro = __( 'A complementary partnership combining education and training, social inclusion, sport and employment expertise.', 'erasmus-project-core' );
	}
	$map_html = '';
	if ( $show_map && function_exists( 'epc_partners_map_shortcode' ) ) {
		$map_html = epc_partners_map_shortcode( array( 'embedded' => '1' ) );
	}
	ob_start();
	?>
	<section id="partners" class="epc-section epc-partners-section<?php echo $detailed ? ' epc-partners-section--directory' : ''; ?>">
		<div class="epc-container">
			<?php echo epc_site_content_section_header( (string) $atts['title'], $intro, (string) $atts['heading_level'], __( 'The partnership', 'erasmus-project-core' ) ); ?>
			<?php echo $map_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in shortcode. ?>
			<div class="epc-cards-grid epc-partners-grid<?php echo $detailed ? ' epc-partners-grid--detailed' : ''; ?>">
				<?php foreach ( $partners as $partner ) : ?>
					<?php echo epc_site_content_partner_card( $partner, $detailed ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'epc_partners_grid', 'epc_partners_grid_shortcode' );

function epc_home_partners_shortcode() {
	return epc_partners_grid_shortcode( array( 'limit' => 5, 'title' => __( 'The partnership', 'erasmus-project-core' ), 'heading_level' => '2', 'detailed' => '0', 'show_map' => '1' ) );
}
add_shortcode( 'epc_home_partners', 'epc_home_partners_shortcode' );


function epc_news_cards_shortcode( $atts = array() ) {
	$atts = shortcode_atts( array( 'limit' => 3, 'title' => 'Latest news', 'heading_level' => '2', 'intro' => '' ), $atts, 'epc_news_cards' );
	$limit = intval( $atts['limit'] );
	$posts = get_posts(
		array(
			'post_type'        => 'post',
			'post_status'      => 'publish',
			'posts_per_page'   => $limit ? $limit : -1,
			'orderby'          => 'date',
			'order'            => 'DESC',
			'suppress_filters' => true,
		)
	);
	if ( empty( $posts ) ) {
		return '';
	}
	$intro = (string) $atts['intro'];
	if ( '' === $intro ) {
		$intro = __( 'Milestones, events and stories from the partnership.', 'erasmus-project-core' );
	}
	ob_start();
	?>
	<section id="news" class="epc-section epc-section--tint epc-news-section">
		<div class="epc-container">
			<?php echo epc_site_content_section_header( (string) $atts['title'], $intro, (string) $atts['heading_level'], __( 'News & stories', 'erasmus-project-core' ) ); ?>
			<div class="epc-cards-grid epc-news-grid">
				<?php foreach ( $posts as $index => $news_post ) : ?>
					<?php $excerpt = trim( (string) $news_post->post_excerpt ); if ( '' === $excerpt ) { $excerpt = wp_trim_words( wp_strip_all_tags( (string) $news_post->post_content ), 24 ); } ?>
					<article class="epc-filterable-card epc-news-card">
						<div class="epc-news-card__visual epc-news-card__visual--<?php echo esc_attr( (string) ( ( $index % 3 ) + 1 ) ); ?>">
							<span class="epc-badge"><?php esc_html_e( 'Project news', 'erasmus-project-core' ); ?></span>
						</div>
						<div class="epc-news-card__body">
							<time datetime="<?php echo esc_attr( get_the_date( 'c', $news_post ) ); ?>"><?php echo esc_html( get_the_date( '', $news_post ) ); ?></time>
							<h3><a href="<?php echo esc_url( get_permalink( $news_post->ID ) ); ?>"><?php echo esc_html( get_the_title( $news_post ) ); ?></a></h3>
							<p><?php echo esc_html( $excerpt ); ?></p>
							<a class="epc-text-link" href="<?php echo esc_url( get_permalink( $news_post->ID ) ); ?>"><?php esc_html_e( 'Read article', 'erasmus-project-core' ); ?> <span aria-hidden="true">→</span></a>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'epc_news_cards', 'epc_news_cards_shortcode' );

function epc_home_news_shortcode() {
	return epc_news_cards_shortcode( array( 'limit' => 3, 'title' => __( 'Latest news', 'erasmus-project-core' ), 'heading_level' => '2' ) );
}
add_shortcode( 'epc_home_news', 'epc_home_news_shortcode' );

function epc_site_content_contact_details() {
	$project_id = epc_site_content_project_id();
	$coordinator = $project_id ? (string) epc_site_content_field( $project_id, 'coordinator' ) : '';
	$email = '';
	$contact_name = '';
	$partner_ids = get_posts( array( 'post_type' => 'partner', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'title', 'order' => 'ASC', 'suppress_filters' => true ) );
	foreach ( $partner_ids as $partner_id ) {
		$partner_title = get_the_title( $partner_id );
		$candidate = (string) epc_site_content_field( $partner_id, 'contact_mail' );
		if ( ! is_email( $candidate ) ) {
			continue;
		}
		if ( '' !== $coordinator && false !== stripos( $partner_title, $coordinator ) ) {
			$email = $candidate;
			$contact_name = (string) epc_site_content_field( $partner_id, 'contact-name' );
			break;
		}
		if ( '' === $email ) {
			$email = $candidate;
			$contact_name = (string) epc_site_content_field( $partner_id, 'contact-name' );
		}
	}
	return array( 'coordinator' => $coordinator, 'email' => $email, 'contact_name' => $contact_name );
}

function epc_site_content_contact_page_url() {
	$url = '';
	$page = get_page_by_path( 'contact' );
	if ( $page ) {
		$page_id = (int) $page->ID;
		if ( function_exists( 'pll_get_post' ) ) {
			$translated = (int) pll_get_post( $page_id );
			if ( $translated ) {
				$page_id = $translated;
			}
		}
		$url = (string) get_permalink( $page_id );
	}
	return $url ? $url : home_url( '/contact/' );
}

function epc_contact_section_shortcode( $atts = array() ) {
	$atts = shortcode_atts( array( 'heading_level' => '2', 'compact' => '0' ), $atts, 'epc_contact_section' );
	$project_id = epc_site_content_project_id();
	$acronym = $project_id ? (string) epc_site_content_field( $project_id, 'acronym' ) : '';
	$details = epc_site_content_contact_details();
	$level = in_array( (string) $atts['heading_level'], array( '1', '2', '3' ), true ) ? (string) $atts['heading_level'] : '2';
	$compact = ! empty( $atts['compact'] );
	$on_contact = is_page( 'contact' );
	$cta_url = $on_contact && $details['email'] ? 'mailto:' . $details['email'] : epc_site_content_contact_page_url();
	$cta_label = $on_contact ? __( 'Email us', 'erasmus-project-core' ) : __( 'Contact us', 'erasmus-project-core' );
	ob_start();
	?>
	<section id="contact" class="epc-section epc-contact-section">
		<div class="epc-container epc-contact-grid epc-contact-grid--cta">
			<div class="epc-contact-copy">
				<p class="epc-eyebrow"><?php esc_html_e( 'Get in touch', 'erasmus-project-core' ); ?></p>
				<h<?php echo esc_attr( $level ); ?>><?php echo esc_html( $compact ? __( 'Take part in the project', 'erasmus-project-core' ) : sprintf( __( 'Contact %s', 'erasmus-project-core' ), $acronym ? $acronym : get_bloginfo( 'name' ) ) ); ?></h<?php echo esc_attr( $level ); ?>>
				<p><?php esc_html_e( 'For questions about the project, its results, events or partnership opportunities, contact the coordination team.', 'erasmus-project-core' ); ?></p>
				<?php if ( $cta_url ) : ?><a class="epc-btn epc-btn--accent" href="<?php echo esc_url( $cta_url ); ?>"><?php echo esc_html( $cta_label ); ?></a><?php endif; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'epc_contact_section', 'epc_contact_section_shortcode' );
