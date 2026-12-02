<?php
/**
 * Settings API configuration page for Open Now Japan.
 *
 * @package OpenNowJapan
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ONJ_Settings {

	const OPTION_KEY = 'onj_settings';

	/**
	 * Default settings merged at runtime.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults() {
		return array(
			'business_name'    => '',
			'schema_type'      => 'LocalBusiness',
			'enable_jsonld'    => true,
			'timezone'         => 'Asia/Tokyo',
			'language'         => 'auto',
			'telephone'        => '',
			'postal_code'      => '',
			'address_region'   => '',
			'address_locality' => '',
			'street_address'   => '',
			'weekly'           => array(
				'mon' => array(
					'closed' => false,
					'slots'  => array(
						array( 'open' => '10:00', 'close' => '19:00', 'last_order' => '18:30' ),
					),
				),
				'tue' => array(
					'closed' => false,
					'slots'  => array(
						array( 'open' => '10:00', 'close' => '19:00', 'last_order' => '18:30' ),
					),
				),
				'wed' => array(
					'closed' => false,
					'slots'  => array(
						array( 'open' => '10:00', 'close' => '19:00', 'last_order' => '18:30' ),
					),
				),
				'thu' => array(
					'closed' => false,
					'slots'  => array(
						array( 'open' => '10:00', 'close' => '19:00', 'last_order' => '18:30' ),
					),
				),
				'fri' => array(
					'closed' => false,
					'slots'  => array(
						array( 'open' => '10:00', 'close' => '19:00', 'last_order' => '18:30' ),
					),
				),
				'sat' => array(
					'closed' => false,
					'slots'  => array(
						array( 'open' => '10:00', 'close' => '17:00', 'last_order' => '16:30' ),
					),
				),
				'sun' => array(
					'closed' => true,
					'slots'  => array(),
				),
			),
			'nth_closures'     => array(),
			'holiday_mode'     => 'closed',
			'holiday_open'     => '10:00',
			'holiday_close'    => '17:00',
			'holiday_lo'       => '16:30',
			'special_rules'    => '',
		);
	}

	/**
	 * Retrieve normalized plugin settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$defaults = self::get_defaults();
		$saved    = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$merged = array_merge( $defaults, $saved );
		if ( '' === $merged['business_name'] && function_exists( 'get_bloginfo' ) ) {
			$merged['business_name'] = (string) get_bloginfo( 'name' );
		}

		$weekly = array();
		foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ) as $day_key ) {
			if ( isset( $saved['weekly'][ $day_key ] ) && is_array( $saved['weekly'][ $day_key ] ) ) {
				$weekly[ $day_key ] = array(
					'closed' => ! empty( $saved['weekly'][ $day_key ]['closed'] ),
					'slots'  => isset( $saved['weekly'][ $day_key ]['slots'] ) && is_array( $saved['weekly'][ $day_key ]['slots'] )
						? $saved['weekly'][ $day_key ]['slots']
						: array(),
				);
			} else {
				$weekly[ $day_key ] = $defaults['weekly'][ $day_key ];
			}
		}
		$merged['weekly'] = $weekly;

		return $merged;
	}

	/**
	 * Initialize admin menu and settings registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
	}

	/**
	 * Register Settings submenu page.
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_options_page(
			__( 'Open Now Japan', 'open-now-japan' ),
			__( 'Open Now Japan', 'open-now-japan' ),
			'manage_options',
			'open-now-japan',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register single option array with strict sanitizer.
	 *
	 * @return void
	 */
	public static function register_setting() {
		register_setting(
			'onj_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
			)
		);
	}

	/**
	 * Sanitize incoming settings form values.
	 *
	 * @param mixed $input Raw POST input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			return self::get_defaults();
		}

		$allowed_types = ONJ_Jsonld::get_allowed_types();
		$schema_type   = isset( $input['schema_type'] ) ? sanitize_text_field( wp_unslash( $input['schema_type'] ) ) : 'LocalBusiness';
		if ( ! isset( $allowed_types[ $schema_type ] ) ) {
			$schema_type = 'LocalBusiness';
		}

		$tz_raw   = isset( $input['timezone'] ) ? sanitize_text_field( wp_unslash( $input['timezone'] ) ) : 'Asia/Tokyo';
		$tz_valid = in_array( $tz_raw, timezone_identifiers_list(), true ) ? $tz_raw : 'Asia/Tokyo';

		$lang_raw = isset( $input['language'] ) ? sanitize_text_field( wp_unslash( $input['language'] ) ) : 'auto';
		$lang     = in_array( $lang_raw, array( 'auto', 'ja', 'en' ), true ) ? $lang_raw : 'auto';

		$holiday_mode_raw = isset( $input['holiday_mode'] ) ? sanitize_text_field( wp_unslash( $input['holiday_mode'] ) ) : 'closed';
		$holiday_mode     = in_array( $holiday_mode_raw, array( 'closed', 'normal', 'holiday_hours' ), true ) ? $holiday_mode_raw : 'closed';

		$weekly = array();
		foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ) as $day_key ) {
			$row    = isset( $input['weekly'][ $day_key ] ) && is_array( $input['weekly'][ $day_key ] ) ? $input['weekly'][ $day_key ] : array();
			$closed = ! empty( $row['closed'] );
			$slots  = array();
			if ( ! $closed && isset( $row['slots'] ) && is_array( $row['slots'] ) ) {
				foreach ( array_slice( $row['slots'], 0, 2 ) as $slot ) {
					$o  = self::sanitize_hhmm( isset( $slot['open'] ) ? wp_unslash( $slot['open'] ) : '' );
					$c  = self::sanitize_hhmm( isset( $slot['close'] ) ? wp_unslash( $slot['close'] ) : '' );
					$lo = self::sanitize_hhmm( isset( $slot['last_order'] ) ? wp_unslash( $slot['last_order'] ) : '' );
					if ( '' !== $o && '' !== $c ) {
						$slots[] = array(
							'open'       => $o,
							'close'      => $c,
							'last_order' => $lo,
						);
					}
				}
			}
			$weekly[ $day_key ] = array(
				'closed' => $closed || empty( $slots ),
				'slots'  => $slots,
			);
		}

		$nth_closures = array();
		if ( isset( $input['nth_closures'] ) && is_array( $input['nth_closures'] ) ) {
			foreach ( $input['nth_closures'] as $item ) {
				$clean = sanitize_text_field( wp_unslash( $item ) );
				if ( preg_match( '/^[1-5]_(mon|tue|wed|thu|fri|sat|sun)$/', $clean ) ) {
					$nth_closures[] = $clean;
				}
			}
		}

		$h_open  = self::sanitize_hhmm( isset( $input['holiday_open'] ) ? wp_unslash( $input['holiday_open'] ) : '10:00' );
		$h_close = self::sanitize_hhmm( isset( $input['holiday_close'] ) ? wp_unslash( $input['holiday_close'] ) : '17:00' );
		$h_lo    = self::sanitize_hhmm( isset( $input['holiday_lo'] ) ? wp_unslash( $input['holiday_lo'] ) : '16:30' );

		return array(
			'business_name'    => isset( $input['business_name'] ) ? sanitize_text_field( wp_unslash( $input['business_name'] ) ) : '',
			'schema_type'      => $schema_type,
			'enable_jsonld'    => ! empty( $input['enable_jsonld'] ),
			'timezone'         => $tz_valid,
			'language'         => $lang,
			'telephone'        => isset( $input['telephone'] ) ? sanitize_text_field( wp_unslash( $input['telephone'] ) ) : '',
			'postal_code'      => isset( $input['postal_code'] ) ? sanitize_text_field( wp_unslash( $input['postal_code'] ) ) : '',
			'address_region'   => isset( $input['address_region'] ) ? sanitize_text_field( wp_unslash( $input['address_region'] ) ) : '',
			'address_locality' => isset( $input['address_locality'] ) ? sanitize_text_field( wp_unslash( $input['address_locality'] ) ) : '',
			'street_address'   => isset( $input['street_address'] ) ? sanitize_text_field( wp_unslash( $input['street_address'] ) ) : '',
			'weekly'           => $weekly,
			'nth_closures'     => array_values( array_unique( $nth_closures ) ),
			'holiday_mode'     => $holiday_mode,
			'holiday_open'     => '' !== $h_open ? $h_open : '10:00',
			'holiday_close'    => '' !== $h_close ? $h_close : '17:00',
			'holiday_lo'       => $h_lo,
			'special_rules'    => isset( $input['special_rules'] ) ? sanitize_textarea_field( wp_unslash( $input['special_rules'] ) ) : '',
		);
	}

	/**
	 * Validate HH:MM time input.
	 *
	 * @param string $val Raw input.
	 * @return string
	 */
	private static function sanitize_hhmm( $val ) {
		$val = trim( (string) $val );
		if ( null === ONJ_Evaluator::time_to_minutes( $val ) ) {
			return '';
		}
		return $val;
	}

	/**
	 * Render admin settings screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings      = self::get_settings();
		$allowed_types = ONJ_Jsonld::get_allowed_types();
		$days          = array(
			'mon' => __( 'Monday', 'open-now-japan' ),
			'tue' => __( 'Tuesday', 'open-now-japan' ),
			'wed' => __( 'Wednesday', 'open-now-japan' ),
			'thu' => __( 'Thursday', 'open-now-japan' ),
			'fri' => __( 'Friday', 'open-now-japan' ),
			'sat' => __( 'Saturday', 'open-now-japan' ),
			'sun' => __( 'Sunday', 'open-now-japan' ),
		);
		$preview       = ONJ_Evaluator::evaluate_now( $settings );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Open Now Japan Settings', 'open-now-japan' ); ?></h1>
			<p>
				<strong><?php esc_html_e( 'Current Evaluated Status:', 'open-now-japan' ); ?></strong>
				<?php echo esc_html( $preview['badge_label'] . ( '' !== $preview['detail_text'] ? ' — ' . $preview['detail_text'] : '' ) ); ?>
				<code>(<?php echo esc_html( $preview['evaluated_date'] . ' ' . $preview['evaluated_time'] . ' ' . $preview['timezone'] ); ?>)</code>
			</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'onj_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="onj-business-name"><?php esc_html_e( 'Business Name', 'open-now-japan' ); ?></label></th>
						<td><input id="onj-business-name" type="text" class="regular-text" name="onj_settings[business_name]" value="<?php echo esc_attr( $settings['business_name'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="onj-schema-type"><?php esc_html_e( 'Schema.org Type & JSON-LD', 'open-now-japan' ); ?></label></th>
						<td>
							<select id="onj-schema-type" name="onj_settings[schema_type]">
								<?php foreach ( $allowed_types as $type_key => $type_label ) : ?>
									<option value="<?php echo esc_attr( $type_key ); ?>" <?php selected( $settings['schema_type'], $type_key ); ?>><?php echo esc_html( $type_label ); ?></option>
								<?php endforeach; ?>
							</select>
							<label style="margin-left:12px;">
								<input type="checkbox" name="onj_settings[enable_jsonld]" value="1" <?php checked( ! empty( $settings['enable_jsonld'] ) ); ?> />
								<?php esc_html_e( 'Output LocalBusiness JSON-LD in <head>', 'open-now-japan' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="onj-timezone"><?php esc_html_e( 'Timezone / Language', 'open-now-japan' ); ?></label></th>
						<td>
							<input id="onj-timezone" type="text" class="regular-text" name="onj_settings[timezone]" value="<?php echo esc_attr( $settings['timezone'] ); ?>" style="width:180px;" />
							<select name="onj_settings[language]">
								<option value="auto" <?php selected( $settings['language'], 'auto' ); ?>><?php esc_html_e( 'Auto (WordPress locale)', 'open-now-japan' ); ?></option>
								<option value="ja" <?php selected( $settings['language'], 'ja' ); ?>>日本語 (Japanese)</option>
								<option value="en" <?php selected( $settings['language'], 'en' ); ?>>English</option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Weekly Business Hours', 'open-now-japan' ); ?></th>
						<td>
							<table class="widefat striped" style="max-width:780px;">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Day', 'open-now-japan' ); ?></th>
										<th><?php esc_html_e( 'Closed', 'open-now-japan' ); ?></th>
										<th><?php esc_html_e( 'Slot 1 (Open / Close / L.O.)', 'open-now-japan' ); ?></th>
										<th><?php esc_html_e( 'Slot 2 (Optional Split Shift)', 'open-now-japan' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $days as $day_key => $day_label ) : ?>
										<?php
										$dcfg = $settings['weekly'][ $day_key ];
										$s1   = isset( $dcfg['slots'][0] ) ? $dcfg['slots'][0] : array( 'open' => '', 'close' => '', 'last_order' => '' );
										$s2   = isset( $dcfg['slots'][1] ) ? $dcfg['slots'][1] : array( 'open' => '', 'close' => '', 'last_order' => '' );
										?>
										<tr>
											<td><strong><?php echo esc_html( $day_label ); ?></strong></td>
											<td><input type="checkbox" name="onj_settings[weekly][<?php echo esc_attr( $day_key ); ?>][closed]" value="1" <?php checked( ! empty( $dcfg['closed'] ) ); ?> /></td>
											<td>
												<input type="text" size="5" placeholder="10:00" name="onj_settings[weekly][<?php echo esc_attr( $day_key ); ?>][slots][0][open]" value="<?php echo esc_attr( $s1['open'] ); ?>" /> -
												<input type="text" size="5" placeholder="19:00" name="onj_settings[weekly][<?php echo esc_attr( $day_key ); ?>][slots][0][close]" value="<?php echo esc_attr( $s1['close'] ); ?>" />
												L.O. <input type="text" size="5" placeholder="18:30" name="onj_settings[weekly][<?php echo esc_attr( $day_key ); ?>][slots][0][last_order]" value="<?php echo esc_attr( $s1['last_order'] ); ?>" />
											</td>
											<td>
												<input type="text" size="5" placeholder="17:30" name="onj_settings[weekly][<?php echo esc_attr( $day_key ); ?>][slots][1][open]" value="<?php echo esc_attr( $s2['open'] ); ?>" /> -
												<input type="text" size="5" placeholder="21:00" name="onj_settings[weekly][<?php echo esc_attr( $day_key ); ?>][slots][1][close]" value="<?php echo esc_attr( $s2['close'] ); ?>" />
												L.O. <input type="text" size="5" placeholder="20:30" name="onj_settings[weekly][<?php echo esc_attr( $day_key ); ?>][slots][1][last_order]" value="<?php echo esc_attr( $s2['last_order'] ); ?>" />
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Nth-Weekday Closures', 'open-now-japan' ); ?></th>
						<td>
							<?php foreach ( array( 1, 2, 3, 4, 5 ) as $nth_num ) : ?>
								<div>
									<strong><?php echo esc_html( sprintf( '#%d:', $nth_num ) ); ?></strong>
									<?php foreach ( $days as $day_key => $day_label ) : ?>
										<?php $code = $nth_num . '_' . $day_key; ?>
										<label style="margin-right:10px;">
											<input type="checkbox" name="onj_settings[nth_closures][]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $settings['nth_closures'], true ) ); ?> />
											<?php echo esc_html( substr( $day_label, 0, 3 ) ); ?>
										</label>
									<?php endforeach; ?>
								</div>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Japanese National Holidays', 'open-now-japan' ); ?></th>
						<td>
							<select name="onj_settings[holiday_mode]">
								<option value="closed" <?php selected( $settings['holiday_mode'], 'closed' ); ?>><?php esc_html_e( 'Closed on Japanese National Holidays', 'open-now-japan' ); ?></option>
								<option value="normal" <?php selected( $settings['holiday_mode'], 'normal' ); ?>><?php esc_html_e( 'Follow Normal Weekday Schedule', 'open-now-japan' ); ?></option>
								<option value="holiday_hours" <?php selected( $settings['holiday_mode'], 'holiday_hours' ); ?>><?php esc_html_e( 'Use Special Holiday Hours Below', 'open-now-japan' ); ?></option>
							</select>
							<div style="margin-top:8px;">
								<?php esc_html_e( 'Holiday Hours:', 'open-now-japan' ); ?>
								<input type="text" size="5" name="onj_settings[holiday_open]" value="<?php echo esc_attr( $settings['holiday_open'] ); ?>" /> -
								<input type="text" size="5" name="onj_settings[holiday_close]" value="<?php echo esc_attr( $settings['holiday_close'] ); ?>" />
								L.O. <input type="text" size="5" name="onj_settings[holiday_lo]" value="<?php echo esc_attr( $settings['holiday_lo'] ); ?>" />
							</div>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="onj-special-rules"><?php esc_html_e( 'Special Closures & Overrides', 'open-now-japan' ); ?></label></th>
						<td>
							<textarea id="onj-special-rules" name="onj_settings[special_rules]" rows="5" cols="60" class="large-text code"><?php echo esc_textarea( $settings['special_rules'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One rule per line: YYYY-MM-DD|closed|Reason OR YYYY-MM-DD..YYYY-MM-DD|closed|Holiday Break OR YYYY-MM-DD|11:00-18:00|17:30|Special Hours', 'open-now-japan' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Optional Contact / Address (JSON-LD)', 'open-now-japan' ); ?></th>
						<td>
							<input type="text" placeholder="03-0000-0000" name="onj_settings[telephone]" value="<?php echo esc_attr( $settings['telephone'] ); ?>" style="width:160px;" />
							<input type="text" placeholder="100-0001" name="onj_settings[postal_code]" value="<?php echo esc_attr( $settings['postal_code'] ); ?>" style="width:110px;" />
							<input type="text" placeholder="Tokyo" name="onj_settings[address_region]" value="<?php echo esc_attr( $settings['address_region'] ); ?>" style="width:120px;" />
							<input type="text" placeholder="Chiyoda-ku" name="onj_settings[address_locality]" value="<?php echo esc_attr( $settings['address_locality'] ); ?>" style="width:140px;" />
							<input type="text" placeholder="1-1-1" name="onj_settings[street_address]" value="<?php echo esc_attr( $settings['street_address'] ); ?>" style="width:180px;" />
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
