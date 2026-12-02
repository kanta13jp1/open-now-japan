<?php
/**
 * Schema.org LocalBusiness JSON-LD builder and wp_head printer.
 *
 * @package OpenNowJapan
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ONJ_Jsonld {

	/**
	 * Schema.org DayOfWeek URLs keyed by day_key.
	 *
	 * @var array<string, string>
	 */
	private static $schema_days = array(
		'mon' => 'https://schema.org/Monday',
		'tue' => 'https://schema.org/Tuesday',
		'wed' => 'https://schema.org/Wednesday',
		'thu' => 'https://schema.org/Thursday',
		'fri' => 'https://schema.org/Friday',
		'sat' => 'https://schema.org/Saturday',
		'sun' => 'https://schema.org/Sunday',
	);

	/**
	 * Allowed Schema.org LocalBusiness @type values.
	 *
	 * @return array<string, string>
	 */
	public static function get_allowed_types() {
		return array(
			'LocalBusiness'           => 'LocalBusiness (General Store / Office)',
			'Restaurant'              => 'Restaurant',
			'CafeOrCoffeeShop'        => 'CafeOrCoffeeShop',
			'Store'                   => 'Store / Retail',
			'MedicalClinic'           => 'MedicalClinic',
			'BeautySalon'             => 'BeautySalon',
			'AutomotiveBusiness'      => 'AutomotiveBusiness',
			'SportsActivityLocation'  => 'SportsActivityLocation',
		);
	}

	/**
	 * Build Schema.org LocalBusiness structured data array.
	 *
	 * @param array<string, mixed>   $settings Normalized settings.
	 * @param string                 $home_url Site URL.
	 * @param DateTimeImmutable|null $now      Optional evaluation timestamp.
	 * @return array<string, mixed>
	 */
	public static function build_payload( $settings, $home_url = '', $now = null ) {
		$tz_id = ! empty( $settings['timezone'] ) ? $settings['timezone'] : 'Asia/Tokyo';
		$tz    = new DateTimeZone( $tz_id );
		if ( ! $now instanceof DateTimeImmutable ) {
			$now = new DateTimeImmutable( 'now', $tz );
		} else {
			$now = $now->setTimezone( $tz );
		}

		$allowed_types = self::get_allowed_types();
		$schema_type   = ! empty( $settings['schema_type'] ) && isset( $allowed_types[ $settings['schema_type'] ] )
			? $settings['schema_type']
			: 'LocalBusiness';

		$name = ! empty( $settings['business_name'] ) ? $settings['business_name'] : 'Local Business';
		$data = array(
			'@context' => 'https://schema.org',
			'@type'    => $schema_type,
			'name'     => $name,
		);

		if ( ! empty( $home_url ) ) {
			$data['url'] = $home_url;
		}
		if ( ! empty( $settings['telephone'] ) ) {
			$data['telephone'] = $settings['telephone'];
		}
		if ( ! empty( $settings['street_address'] ) || ! empty( $settings['address_locality'] ) || ! empty( $settings['address_region'] ) || ! empty( $settings['postal_code'] ) ) {
			$address = array(
				'@type'          => 'PostalAddress',
				'addressCountry' => 'JP',
			);
			if ( ! empty( $settings['postal_code'] ) ) {
				$address['postalCode'] = $settings['postal_code'];
			}
			if ( ! empty( $settings['address_region'] ) ) {
				$address['addressRegion'] = $settings['address_region'];
			}
			if ( ! empty( $settings['address_locality'] ) ) {
				$address['addressLocality'] = $settings['address_locality'];
			}
			if ( ! empty( $settings['street_address'] ) ) {
				$address['streetAddress'] = $settings['street_address'];
			}
			$data['address'] = $address;
		}

		// Regular weekly openingHoursSpecification.
		$specs  = array();
		$weekly = isset( $settings['weekly'] ) && is_array( $settings['weekly'] ) ? $settings['weekly'] : array();
		foreach ( self::$schema_days as $day_key => $schema_day ) {
			$day_cfg = isset( $weekly[ $day_key ] ) ? $weekly[ $day_key ] : array();
			if ( ! empty( $day_cfg['closed'] ) || empty( $day_cfg['slots'] ) ) {
				continue;
			}
			foreach ( $day_cfg['slots'] as $slot ) {
				if ( empty( $slot['open'] ) || empty( $slot['close'] ) ) {
					continue;
				}
				$specs[] = array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => $schema_day,
					'opens'     => $slot['open'],
					'closes'    => $slot['close'],
				);
			}
		}
		if ( ! empty( $specs ) ) {
			$data['openingHoursSpecification'] = $specs;
		}

		// Upcoming 60-day special/holiday/nth-weekday overrides.
		$special_specs = array();
		$lang          = ONJ_Evaluator::resolve_language( isset( $settings['language'] ) ? $settings['language'] : 'auto' );
		for ( $i = 0; $i < 60; $i++ ) {
			$probe    = $now->modify( '+' . $i . ' days' );
			$date_ymd = $probe->format( 'Y-m-d' );
			$sched    = ONJ_Evaluator::evaluate_date_schedule( $settings, $date_ymd, $lang );
			if ( ! in_array( $sched['source'], array( 'special', 'holiday', 'nth_weekday' ), true ) ) {
				continue;
			}
			if ( $sched['closed'] || empty( $sched['slots'] ) ) {
				$special_specs[] = array(
					'@type'        => 'OpeningHoursSpecification',
					'validFrom'    => $date_ymd,
					'validThrough' => $date_ymd,
					'opens'        => '00:00',
					'closes'       => '00:00',
				);
			} else {
				foreach ( $sched['slots'] as $slot ) {
					$special_specs[] = array(
						'@type'        => 'OpeningHoursSpecification',
						'validFrom'    => $date_ymd,
						'validThrough' => $date_ymd,
						'opens'        => $slot['open'],
						'closes'       => $slot['close'],
					);
				}
			}
		}
		if ( ! empty( $special_specs ) ) {
			$data['specialOpeningHoursSpecification'] = $special_specs;
		}

		return $data;
	}

	/**
	 * Print LocalBusiness JSON-LD inside wp_head when enabled.
	 *
	 * @return void
	 */
	public static function print_head_jsonld() {
		$settings = ONJ_Settings::get_settings();
		if ( empty( $settings['enable_jsonld'] ) ) {
			return;
		}
		$payload = self::build_payload( $settings, home_url( '/' ) );
		if ( function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag(
				wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				array( 'type' => 'application/ld+json' )
			);
		}
	}
}
