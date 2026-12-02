<?php
/**
 * Dynamic render callback for Open Now Japan Gutenberg block.
 *
 * @package OpenNowJapan
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$onj_args = array(
	'showWeeklyTable' => isset( $attributes['showWeeklyTable'] ) ? (bool) $attributes['showWeeklyTable'] : true,
	'showNextNotice'  => isset( $attributes['showNextNotice'] ) ? (bool) $attributes['showNextNotice'] : true,
	'compact'         => ! empty( $attributes['compact'] ),
);

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside ONJ_Renderer::render_widget().
echo ONJ_Renderer::render_widget( $onj_args );
