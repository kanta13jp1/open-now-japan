<?php
/**
 * Front-end renderer and [open_now_japan] shortcode handler.
 *
 * @package OpenNowJapan
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ONJ_Renderer {

	/**
	 * Register shortcode hook.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'open_now_japan', array( __CLASS__, 'render_shortcode' ) );
	}

	/**
	 * Shortcode callback for [open_now_japan].
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'table'   => '1',
				'notice'  => '1',
				'compact' => '0',
			),
			is_array( $atts ) ? $atts : array(),
			'open_now_japan'
		);

		$show_table  = in_array( strtolower( (string) $atts['table'] ), array( '1', 'true', 'yes' ), true );
		$show_notice = in_array( strtolower( (string) $atts['notice'] ), array( '1', 'true', 'yes' ), true );
		$compact     = in_array( strtolower( (string) $atts['compact'] ), array( '1', 'true', 'yes' ), true );

		return self::render_widget(
			array(
				'showWeeklyTable' => $show_table,
				'showNextNotice'  => $show_notice,
				'compact'         => $compact,
			)
		);
	}

	/**
	 * Render status badge widget HTML.
	 *
	 * @param array<string, mixed> $args Display options.
	 * @return string
	 */
	public static function render_widget( $args = array() ) {
		$settings    = ONJ_Settings::get_settings();
		$status      = ONJ_Evaluator::evaluate_now( $settings );
		$lang        = $status['lang'];
		$show_table  = isset( $args['showWeeklyTable'] ) ? (bool) $args['showWeeklyTable'] : true;
		$show_notice = isset( $args['showNextNotice'] ) ? (bool) $args['showNextNotice'] : true;
		$compact     = ! empty( $args['compact'] );

		if ( function_exists( 'wp_enqueue_style' ) ) {
			if ( wp_style_is( 'open-now-japan-status-badge-style', 'registered' ) ) {
				wp_enqueue_style( 'open-now-japan-status-badge-style' );
			} elseif ( defined( 'ONJ_PLUGIN_DIR' ) ) {
				wp_enqueue_style(
					'onj-widget-style',
					plugins_url( 'build/open-now-japan/style-index.css', ONJ_PLUGIN_DIR . 'open-now-japan.php' ),
					array(),
					defined( 'ONJ_VERSION' ) ? ONJ_VERSION : '0.1.0'
				);
			}
		}
		if ( function_exists( 'wp_enqueue_script' ) ) {
			if ( wp_script_is( 'open-now-japan-status-badge-view-script', 'registered' ) ) {
				wp_enqueue_script( 'open-now-japan-status-badge-view-script' );
			} elseif ( defined( 'ONJ_PLUGIN_DIR' ) ) {
				wp_enqueue_script(
					'onj-widget-view',
					plugins_url( 'build/open-now-japan/view.js', ONJ_PLUGIN_DIR . 'open-now-japan.php' ),
					array(),
					defined( 'ONJ_VERSION' ) ? ONJ_VERSION : '0.1.0',
					true
				);
			}
		}

		$client_config = self::build_client_config( $settings, $lang );
		$config_json   = function_exists( 'wp_json_encode' )
			? wp_json_encode( $client_config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
			: json_encode( $client_config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		$region_label  = 'ja' === $lang ? '現在の営業状況' : 'Business Hours Status';
		$classes       = 'onj-widget' . ( $compact ? ' onj-is-compact' : '' );
		$tone_class    = 'onj-tone-' . sanitize_html_class( $status['tone'] );
		$tz_obj        = new DateTimeZone( $status['timezone'] );
		$today_dt      = new DateTimeImmutable( 'now', $tz_obj );
		$today_w       = (int) $today_dt->format( 'w' );
		$today_day_key = isset( ONJ_Evaluator::$day_keys[ $today_w ] ) ? ONJ_Evaluator::$day_keys[ $today_w ] : '';

		ob_start();
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" role="region" aria-label="<?php echo esc_attr( $region_label ); ?>" data-onj-config="<?php echo esc_attr( $config_json ); ?>">
			<div class="onj-status-row">
				<span class="onj-badge <?php echo esc_attr( $tone_class ); ?>" role="status" aria-live="polite" data-onj-badge>
					<span class="onj-dot" aria-hidden="true"></span>
					<span data-onj-badge-text><?php echo esc_html( $status['badge_label'] ); ?></span>
				</span>
				<span class="onj-detail" data-onj-detail>
					<?php echo esc_html( $status['detail_text'] ); ?>
				</span>
			</div>
			<?php if ( '' !== $status['next_open_text'] && 'open' !== $status['state'] ) : ?>
				<p class="onj-next-open" data-onj-next><?php echo esc_html( $status['next_open_text'] ); ?></p>
			<?php else : ?>
				<p class="onj-next-open" data-onj-next hidden></p>
			<?php endif; ?>

			<?php
			if ( $show_notice && ! $compact ) :
				$notice = ONJ_Evaluator::get_upcoming_notice( $settings );
				if ( '' !== $notice ) :
					?>
					<p class="onj-notice"><?php echo esc_html( $notice ); ?></p>
					<?php
				endif;
			endif;
			?>

			<?php if ( $show_table && ! $compact ) : ?>
				<table class="onj-schedule-table">
					<thead>
						<tr>
							<th><?php echo esc_html( 'ja' === $lang ? '曜日' : 'Day' ); ?></th>
							<th><?php echo esc_html( 'ja' === $lang ? '営業時間' : 'Hours' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						$order = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
						foreach ( $order as $day_key ) :
							$dcfg       = isset( $settings['weekly'][ $day_key ] ) ? $settings['weekly'][ $day_key ] : array( 'closed' => true, 'slots' => array() );
							$hours_text = ( ! empty( $dcfg['closed'] ) || empty( $dcfg['slots'] ) )
								? ( 'ja' === $lang ? '定休日' : 'Closed' )
								: ONJ_Evaluator::format_slots_text( $dcfg['slots'] );
							?>
							<tr data-onj-day="<?php echo esc_attr( $day_key ); ?>"<?php echo $day_key === $today_day_key ? ' class="onj-is-today"' : ''; ?>>
								<th><?php echo esc_html( ONJ_Evaluator::weekday_label( $day_key, $lang ) ); ?></th>
								<td><?php echo esc_html( $hours_text ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Build lightweight config payload for cache-proof client-side updates.
	 *
	 * @param array<string, mixed> $settings Normalized settings.
	 * @param string               $lang     'ja' or 'en'.
	 * @return array<string, mixed>
	 */
	private static function build_client_config( $settings, $lang ) {
		$tz   = new DateTimeZone( ! empty( $settings['timezone'] ) ? $settings['timezone'] : 'Asia/Tokyo' );
		$now  = new DateTimeImmutable( 'now', $tz );
		$y1   = (int) $now->format( 'Y' );
		$hols = array_merge( ONJ_Holidays::get_year_holidays( $y1 ), ONJ_Holidays::get_year_holidays( $y1 + 1 ) );
		if ( 'en' === $lang ) {
			$mapped = array();
			foreach ( $hols as $d => $_ ) {
				$mapped[ $d ] = ONJ_Holidays::get_holiday_name( $d, 'en' );
			}
			$hols = $mapped;
		}

		return array(
			'timezone'     => ! empty( $settings['timezone'] ) ? $settings['timezone'] : 'Asia/Tokyo',
			'lang'         => $lang,
			'weekly'       => $settings['weekly'],
			'nthClosures'  => isset( $settings['nth_closures'] ) ? $settings['nth_closures'] : array(),
			'holidayMode'  => isset( $settings['holiday_mode'] ) ? $settings['holiday_mode'] : 'closed',
			'holidaySlots' => array(
				array(
					'open'       => isset( $settings['holiday_open'] ) ? $settings['holiday_open'] : '10:00',
					'close'      => isset( $settings['holiday_close'] ) ? $settings['holiday_close'] : '17:00',
					'last_order' => isset( $settings['holiday_lo'] ) ? $settings['holiday_lo'] : '',
				),
			),
			'holidays'     => $hols,
			'specialRules' => ONJ_Evaluator::parse_special_rules( isset( $settings['special_rules'] ) ? $settings['special_rules'] : '' ),
		);
	}
}
