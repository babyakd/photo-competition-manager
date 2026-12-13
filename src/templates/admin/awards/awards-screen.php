<?php
/**
 * The Awards page, where the organiser enters the awards the judges decide
 * on. The judges see it, so it shows no authors' names.
 *
 * Reads $data['options']: the competitions that give awards (url, selected,
 * title), and $data['competition_id'] (int): the one shown, or 0 when the
 * one asked for gives none; the keys below are set only when it's shown.
 * $data['tabs']: its categories and grades with images (url, label with how
 * many awards are given, active). $data['category'] and $data['grade']: the
 * selected one's slugs. $data['locked'] (string): why the awards can't
 * change, or '' when they can. $data['awards']: award => its label and image,
 * null while empty. $data['shortlist']: the images to pick from, best first,
 * each with the label of the award it holds, or ''. An image has id, number,
 * score and thumb ('' when its file is missing). $data['action_url'].
 *
 * Each image is a radio button and each award a submit button, so picking an
 * image then an award works without JavaScript; admin-awards.js adds picking
 * the award first.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

$picture = static function ( array $image ): void {
	/* translators: %d: image number */
	$name = sprintf( __( 'Image %d', 'photo-competition-manager' ), $image['number'] );
	if ( '' !== $image['thumb'] ) {
		echo '<img src="' . esc_url( $image['thumb'] ) . '" alt="' . esc_attr( $name ) . '" />';
	} else {
		echo '<span class="photo-comp-awards-missing">' . esc_html__( 'Image unavailable', 'photo-competition-manager' ) . '</span>';
	}
	echo '<span class="photo-comp-awards-meta"><span>#' . esc_html( (string) $image['number'] ) . '</span> <span>';
	/* translators: %s: total score */
	echo esc_html( sprintf( _n( '%s point', '%s points', $image['score'], 'photo-competition-manager' ), number_format_i18n( $image['score'] ) ) );
	echo '</span></span>';
};

echo '<div class="wrap photo-comp-awards">';
echo '<h1>' . esc_html__( 'Awards', 'photo-competition-manager' ) . '</h1>';

if ( $data['options'] ) {
	echo '<p><label for="photo-comp-awards-competition"><strong>' . esc_html__( 'Competition:', 'photo-competition-manager' ) . '</strong></label> ';
	echo '<select id="photo-comp-awards-competition">';
	if ( ! $data['competition_id'] ) {
		echo '<option value="" selected>' . esc_html__( 'Choose a competition', 'photo-competition-manager' ) . '</option>';
	}
	foreach ( $data['options'] as $option ) {
		echo '<option value="' . esc_url( $option['url'] ) . '"' . selected( $option['selected'], true, false ) . '>' . esc_html( $option['title'] ) . '</option>';
	}
	echo '</select></p>';
}

if ( ! $data['competition_id'] ) {
	echo '<p>' . esc_html__( 'That competition doesn\'t give awards. Turn on Give awards in its settings to use this page.', 'photo-competition-manager' ) . '</p></div>';
	return;
}

if ( ! $data['tabs'] ) {
	echo '<p>' . esc_html__( 'This competition has no images to give awards to yet.', 'photo-competition-manager' ) . '</p></div>';
	return;
}

echo '<p class="photo-comp-awards-groups">';
foreach ( $data['tabs'] as $group_tab ) {
	echo '<a href="' . esc_url( $group_tab['url'] ) . '" class="button' . ( $group_tab['active'] ? ' button-primary" aria-current="page' : '' ) . '">' . esc_html( $group_tab['label'] ) . '</a> ';
}
echo '</p>';

echo '<p>' . esc_html( '' !== $data['locked'] ? $data['locked'] : __( 'Click an image, then its award, or the award first, then the image. Click a filled award to empty it.', 'photo-competition-manager' ) ) . '</p>';

echo '<form method="post" action="' . esc_url( $data['action_url'] ) . '" autocomplete="off">';
wp_nonce_field( 'photo_comp_awards_' . $data['competition_id'], 'photo_comp_awards_nonce' );
echo '<input type="hidden" name="photo_competition_action" value="give_award" />';
echo '<input type="hidden" name="competition_id" value="' . esc_attr( (string) $data['competition_id'] ) . '" />';
echo '<input type="hidden" name="category" value="' . esc_attr( $data['category'] ) . '" />';
echo '<input type="hidden" name="grade" value="' . esc_attr( $data['grade'] ) . '" />';
echo '<fieldset' . disabled( '' !== $data['locked'], true, false ) . '>';

echo '<div class="photo-comp-awards-slots">';
foreach ( $data['awards'] as $award => $slot ) {
	echo '<button type="submit" name="award" value="' . esc_attr( $award ) . '" class="photo-comp-awards-slot" data-filled="' . ( $slot['image'] ? '1' : '0' ) . '">';
	echo '<span class="photo-comp-award photo-comp-award-' . esc_attr( $award ) . '">' . esc_html( $slot['label'] ) . '</span>';
	if ( $slot['image'] ) {
		$picture( $slot['image'] );
	} else {
		echo '<span>' . esc_html__( 'Empty', 'photo-competition-manager' ) . '</span>';
	}
	echo '</button>';
}
echo '</div>';

echo '<div class="photo-comp-awards-shortlist">';
foreach ( $data['shortlist'] as $image ) {
	echo '<label class="photo-comp-awards-image' . ( '' !== $image['award'] ? ' has-award' : '' ) . '">';
	echo '<input type="radio" name="entry_id" value="' . esc_attr( (string) $image['id'] ) . '" />';
	$picture( $image );
	if ( '' !== $image['award'] ) {
		echo '<span class="screen-reader-text">' . esc_html( $image['award'] ) . '</span>';
	}
	echo '</label>';
}
echo '</div>';

echo '</fieldset></form></div>';
