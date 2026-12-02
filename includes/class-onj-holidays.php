<?php
/**
 * Japanese national holidays provider (Cabinet Office CSV 2025-2027 + statutory fallback).
 *
 * @package OpenNowJapan
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ONJ_Holidays {

	/**
	 * Official Cabinet Office syukujitsu.csv entries for 2025-2027.
	 *
	 * @var array<string, string>
	 */
	private static $official_holidays = array(
		'2025-01-01' => '元日',
		'2025-01-13' => '成人の日',
		'2025-02-11' => '建国記念の日',
		'2025-02-23' => '天皇誕生日',
		'2025-02-24' => '休日',
		'2025-03-20' => '春分の日',
		'2025-04-29' => '昭和の日',
		'2025-05-03' => '憲法記念日',
		'2025-05-04' => 'みどりの日',
		'2025-05-05' => 'こどもの日',
		'2025-05-06' => '休日',
		'2025-07-21' => '海の日',
		'2025-08-11' => '山の日',
		'2025-09-15' => '敬老の日',
		'2025-09-23' => '秋分の日',
		'2025-10-13' => 'スポーツの日',
		'2025-11-03' => '文化の日',
		'2025-11-23' => '勤労感謝の日',
		'2025-11-24' => '休日',
		'2026-01-01' => '元日',
		'2026-01-12' => '成人の日',
		'2026-02-11' => '建国記念の日',
		'2026-02-23' => '天皇誕生日',
		'2026-03-20' => '春分の日',
		'2026-04-29' => '昭和の日',
		'2026-05-03' => '憲法記念日',
		'2026-05-04' => 'みどりの日',
		'2026-05-05' => 'こどもの日',
		'2026-05-06' => '休日',
		'2026-07-20' => '海の日',
		'2026-08-11' => '山の日',
		'2026-09-21' => '敬老の日',
		'2026-09-22' => '休日',
		'2026-09-23' => '秋分の日',
		'2026-10-12' => 'スポーツの日',
		'2026-11-03' => '文化の日',
		'2026-11-23' => '勤労感謝の日',
		'2027-01-01' => '元日',
		'2027-01-11' => '成人の日',
		'2027-02-11' => '建国記念の日',
		'2027-02-23' => '天皇誕生日',
		'2027-03-21' => '春分の日',
		'2027-03-22' => '休日',
		'2027-04-29' => '昭和の日',
		'2027-05-03' => '憲法記念日',
		'2027-05-04' => 'みどりの日',
		'2027-05-05' => 'こどもの日',
		'2027-07-19' => '海の日',
		'2027-08-11' => '山の日',
		'2027-09-20' => '敬老の日',
		'2027-09-23' => '秋分の日',
		'2027-10-11' => 'スポーツの日',
		'2027-11-03' => '文化の日',
		'2027-11-23' => '勤労感謝の日',
	);

	/**
	 * English labels for statutory Japanese holidays.
	 *
	 * @var array<string, string>
	 */
	private static $english_labels = array(
		'元日'       => "New Year's Day",
		'成人の日'   => 'Coming of Age Day',
		'建国記念の日' => 'National Foundation Day',
		'天皇誕生日' => "The Emperor's Birthday",
		'春分の日'   => 'Vernal Equinox Day',
		'昭和の日'   => 'Showa Day',
		'憲法記念日' => 'Constitution Memorial Day',
		'みどりの日' => 'Greenery Day',
		'こどもの日' => "Children's Day",
		'海の日'     => 'Marine Day',
		'山の日'     => 'Mountain Day',
		'敬老の日'   => 'Respect for the Aged Day',
		'秋分の日'   => 'Autumnal Equinox Day',
		'スポーツの日' => 'Sports Day',
		'文化の日'   => 'Culture Day',
		'勤労感謝の日' => 'Labor Thanksgiving Day',
		'休日'       => 'Substitute / Citizen Holiday',
	);

	/**
	 * Get holiday name in requested language for a YYYY-MM-DD date, or null if not a holiday.
	 *
	 * @param string $date_ymd Date string in YYYY-MM-DD format.
	 * @param string $lang     Language code ('ja' or 'en').
	 * @return string|null
	 */
	public static function get_holiday_name( $date_ymd, $lang = 'ja' ) {
		if ( ! preg_match( '/^(\d{4})-\d{2}-\d{2}$/', $date_ymd, $matches ) ) {
			return null;
		}
		$year     = (int) $matches[1];
		$holidays = self::get_year_holidays( $year );
		if ( ! isset( $holidays[ $date_ymd ] ) ) {
			return null;
		}
		$ja_name = $holidays[ $date_ymd ];
		if ( 'en' === $lang ) {
			return isset( self::$english_labels[ $ja_name ] ) ? self::$english_labels[ $ja_name ] : $ja_name;
		}
		return $ja_name;
	}

	/**
	 * Return all holidays for a calendar year as [ 'YYYY-MM-DD' => '祝日名' ].
	 *
	 * @param int $year Calendar year.
	 * @return array<string, string>
	 */
	public static function get_year_holidays( $year ) {
		$year = (int) $year;
		if ( $year >= 2025 && $year <= 2027 ) {
			$prefix = sprintf( '%04d-', $year );
			$out    = array();
			foreach ( self::$official_holidays as $date_key => $label ) {
				if ( 0 === strpos( $date_key, $prefix ) ) {
					$out[ $date_key ] = $label;
				}
			}
			return $out;
		}
		return self::calculate_year_holidays( $year );
	}

	/**
	 * Deterministically compute Japanese national holidays (including substitute & citizen holidays).
	 *
	 * @param int $year Calendar year (2020+).
	 * @return array<string, string>
	 */
	public static function calculate_year_holidays( $year ) {
		$year     = (int) $year;
		$national = array();

		// Fixed-date national holidays (current law, 2020+).
		$national[ sprintf( '%04d-01-01', $year ) ] = '元日';
		$national[ sprintf( '%04d-02-11', $year ) ] = '建国記念の日';
		$national[ sprintf( '%04d-02-23', $year ) ] = '天皇誕生日';
		$national[ sprintf( '%04d-04-29', $year ) ] = '昭和の日';
		$national[ sprintf( '%04d-05-03', $year ) ] = '憲法記念日';
		$national[ sprintf( '%04d-05-04', $year ) ] = 'みどりの日';
		$national[ sprintf( '%04d-05-05', $year ) ] = 'こどもの日';
		$national[ sprintf( '%04d-08-11', $year ) ] = '山の日';
		$national[ sprintf( '%04d-11-03', $year ) ] = '文化の日';
		$national[ sprintf( '%04d-11-23', $year ) ] = '勤労感謝の日';

		// Happy Monday system.
		$national[ self::nth_weekday_date( $year, 1, 1, 2 ) ]  = '成人の日';
		$national[ self::nth_weekday_date( $year, 7, 1, 3 ) ]  = '海の日';
		$national[ self::nth_weekday_date( $year, 9, 1, 3 ) ]  = '敬老の日';
		$national[ self::nth_weekday_date( $year, 10, 1, 2 ) ] = 'スポーツの日';

		// Astronomical equinox approximations valid 1980-2099.
		$vernal_day   = (int) floor( 20.8431 + 0.242194 * ( $year - 1980 ) - floor( ( $year - 1980 ) / 4 ) );
		$autumnal_day = (int) floor( 23.2488 + 0.242194 * ( $year - 1980 ) - floor( ( $year - 1980 ) / 4 ) );

		$national[ sprintf( '%04d-03-%02d', $year, $vernal_day ) ]   = '春分の日';
		$national[ sprintf( '%04d-09-%02d', $year, $autumnal_day ) ] = '秋分の日';

		ksort( $national );
		$all = $national;

		// Substitute holidays (振替休日): if a national holiday falls on Sunday, next non-holiday day becomes '休日'.
		$tz = new DateTimeZone( 'Asia/Tokyo' );
		foreach ( array_keys( $national ) as $date_key ) {
			$dt = DateTimeImmutable::createFromFormat( 'Y-m-d', $date_key, $tz );
			if ( $dt && '0' === $dt->format( 'w' ) ) {
				$probe = $dt->modify( '+1 day' );
				while ( isset( $national[ $probe->format( 'Y-m-d' ) ] ) ) {
					$probe = $probe->modify( '+1 day' );
				}
				$probe_key = $probe->format( 'Y-m-d' );
				if ( (int) $probe->format( 'Y' ) === $year && ! isset( $all[ $probe_key ] ) ) {
					$all[ $probe_key ] = '休日';
				}
			}
		}

		// Citizen's holiday (国民の休日): non-holiday day sandwiched between two national holidays.
		$cursor = DateTimeImmutable::createFromFormat( 'Y-m-d', sprintf( '%04d-01-02', $year ), $tz );
		$end    = DateTimeImmutable::createFromFormat( 'Y-m-d', sprintf( '%04d-12-30', $year ), $tz );
		while ( $cursor && $end && $cursor <= $end ) {
			$cur_key  = $cursor->format( 'Y-m-d' );
			$prev_key = $cursor->modify( '-1 day' )->format( 'Y-m-d' );
			$next_key = $cursor->modify( '+1 day' )->format( 'Y-m-d' );
			if ( ! isset( $all[ $cur_key ] ) && isset( $national[ $prev_key ] ) && isset( $national[ $next_key ] ) ) {
				$all[ $cur_key ] = '休日';
			}
			$cursor = $cursor->modify( '+1 day' );
		}

		ksort( $all );
		return $all;
	}

	/**
	 * Compute the YYYY-MM-DD date of the Nth weekday (0=Sun..6=Sat) in a given month.
	 *
	 * @param int $year    Year.
	 * @param int $month   Month (1-12).
	 * @param int $weekday Day of week (0=Sun..6=Sat).
	 * @param int $nth     Occurrence (1-5).
	 * @return string
	 */
	private static function nth_weekday_date( $year, $month, $weekday, $nth ) {
		$tz       = new DateTimeZone( 'Asia/Tokyo' );
		$first    = DateTimeImmutable::createFromFormat( 'Y-n-j', $year . '-' . $month . '-1', $tz );
		$first_w  = (int) $first->format( 'w' );
		$offset   = ( $weekday - $first_w + 7 ) % 7;
		$day      = 1 + $offset + ( ( $nth - 1 ) * 7 );
		return sprintf( '%04d-%02d-%02d', $year, $month, $day );
	}
}
