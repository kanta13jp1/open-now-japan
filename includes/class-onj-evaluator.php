<?php
/**
 * Business hours status evaluator (PHP + JS config parity).
 *
 * @package OpenNowJapan
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ONJ_Evaluator {

	/**
	 * Weekday key map keyed by PHP date('w') 0=Sun..6=Sat.
	 *
	 * @var array<int, string>
	 */
	public static $day_keys = array(
		0 => 'sun',
		1 => 'mon',
		2 => 'tue',
		3 => 'wed',
		4 => 'thu',
		5 => 'fri',
		6 => 'sat',
	);

	/**
	 * Parse multiline special rules text into normalized rule arrays.
	 *
	 * Supported formats per line (comments start with #):
	 *   YYYY-MM-DD|closed|Reason
	 *   YYYY-MM-DD..YYYY-MM-DD|closed|Reason
	 *   YYYY-MM-DD|11:00-20:00|Reason
	 *   YYYY-MM-DD|11:00-20:00|19:30|Reason
	 *
	 * @param string $raw Raw multiline rules.
	 * @return array<int, array<string, mixed>>
	 */
	public static function parse_special_rules( $raw ) {
		$rules = array();
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return $rules;
		}

		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				continue;
			}
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 2 ) {
				continue;
			}

			$date_expr = $parts[0];
			$start     = '';
			$end       = '';
			if ( preg_match( '/^(\d{4}-\d{2}-\d{2})\.\.(\d{4}-\d{2}-\d{2})$/', $date_expr, $m ) ) {
				$start = $m[1];
				$end   = $m[2];
			} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_expr ) ) {
				$start = $date_expr;
				$end   = $date_expr;
			} else {
				continue;
			}

			if ( ! self::is_valid_ymd( $start ) || ! self::is_valid_ymd( $end ) ) {
				continue;
			}

			if ( $end < $start ) {
				$tmp   = $start;
				$start = $end;
				$end   = $tmp;
			}

			$mode_raw = strtolower( $parts[1] );
			if ( 'closed' === $mode_raw || 'close' === $mode_raw ) {
				$reason  = isset( $parts[2] ) ? $parts[2] : '';
				$rules[] = array(
					'start'  => $start,
					'end'    => $end,
					'closed' => true,
					'slots'  => array(),
					'reason' => $reason,
				);
				continue;
			}

			if ( preg_match( '/^(\d{2}:\d{2})-(\d{2}:\d{2})$/', $parts[1], $tm ) ) {
				$open  = $tm[1];
				$close = $tm[2];
				$lo    = '';
				$reason = '';
				if ( isset( $parts[2] ) && preg_match( '/^\d{2}:\d{2}$/', $parts[2] ) ) {
					$lo     = $parts[2];
					$reason = isset( $parts[3] ) ? $parts[3] : '';
				} else {
					$reason = isset( $parts[2] ) ? $parts[2] : '';
				}
				$rules[] = array(
					'start'  => $start,
					'end'    => $end,
					'closed' => false,
					'slots'  => array(
						array(
							'open'       => $open,
							'close'      => $close,
							'last_order' => $lo,
						),
					),
					'reason' => $reason,
				);
			}
		}

		return $rules;
	}

	/**
	 * Convert HH:MM to minutes from midnight.
	 *
	 * @param string $hhmm Time string.
	 * @return int|null
	 */
	public static function time_to_minutes( $hhmm ) {
		if ( ! is_string( $hhmm ) || ! preg_match( '/^(\d{2}):(\d{2})$/', $hhmm, $m ) ) {
			return null;
		}
		$h = (int) $m[1];
		$i = (int) $m[2];
		if ( $h < 0 || $h > 23 || $i < 0 || $i > 59 ) {
			return null;
		}
		return ( $h * 60 ) + $i;
	}

	/**
	 * Resolve effective language ('ja' or 'en').
	 *
	 * @param string $setting_lang Configured language ('auto', 'ja', 'en').
	 * @return string
	 */
	public static function resolve_language( $setting_lang = 'auto' ) {
		if ( 'ja' === $setting_lang || 'en' === $setting_lang ) {
			return $setting_lang;
		}
		if ( function_exists( 'determine_locale' ) ) {
			$locale = determine_locale();
			if ( is_string( $locale ) && 0 === strpos( $locale, 'ja' ) ) {
				return 'ja';
			}
		}
		return 'en';
	}

	/**
	 * Validate a YYYY-MM-DD string against the Gregorian calendar.
	 *
	 * @param string $date_ymd Date string.
	 * @return bool
	 */
	private static function is_valid_ymd( $date_ymd ) {
		if ( ! is_string( $date_ymd ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date_ymd, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Resolve a DateTimeZone instance, falling back to Asia/Tokyo if invalid.
	 *
	 * @param string $tz_id Timezone identifier.
	 * @return DateTimeZone
	 */
	public static function resolve_timezone( $tz_id ) {
		$candidate = is_string( $tz_id ) && '' !== trim( $tz_id ) ? trim( $tz_id ) : 'Asia/Tokyo';
		try {
			return new DateTimeZone( $candidate );
		} catch ( Exception $e ) {
			return new DateTimeZone( 'Asia/Tokyo' );
		}
	}

	/**
	 * Evaluate schedule for a single calendar date (without current-minute state).
	 *
	 * @param array<string, mixed> $settings Normalized settings.
	 * @param string               $date_ymd Date YYYY-MM-DD.
	 * @param string               $lang     'ja' or 'en'.
	 * @return array<string, mixed>
	 */
	public static function evaluate_date_schedule( $settings, $date_ymd, $lang = 'ja' ) {
		$tz           = self::resolve_timezone( isset( $settings['timezone'] ) ? $settings['timezone'] : 'Asia/Tokyo' );
		$dt           = DateTimeImmutable::createFromFormat( 'Y-m-d', $date_ymd, $tz );
		$w            = $dt ? (int) $dt->format( 'w' ) : 0;
		$day_key      = isset( self::$day_keys[ $w ] ) ? self::$day_keys[ $w ] : 'sun';
		$day_of_month = $dt ? (int) $dt->format( 'j' ) : 1;
		$nth_week     = (int) floor( ( $day_of_month - 1 ) / 7 ) + 1;
		$holiday_name = ONJ_Holidays::get_holiday_name( $date_ymd, $lang );

		// 1. Special date override (highest priority).
		$special_rules = self::parse_special_rules( isset( $settings['special_rules'] ) ? $settings['special_rules'] : '' );
		foreach ( $special_rules as $rule ) {
			if ( $date_ymd >= $rule['start'] && $date_ymd <= $rule['end'] ) {
				return array(
					'source'         => 'special',
					'closed'         => ! empty( $rule['closed'] ),
					'slots'          => isset( $rule['slots'] ) ? $rule['slots'] : array(),
					'reason'         => isset( $rule['reason'] ) ? $rule['reason'] : '',
					'holiday_name'   => $holiday_name,
					'day_key'        => $day_key,
					'nth_week'       => $nth_week,
				);
			}
		}

		// 2. Japanese national holiday rule.
		$holiday_mode = isset( $settings['holiday_mode'] ) ? $settings['holiday_mode'] : 'closed';
		if ( null !== $holiday_name && 'normal' !== $holiday_mode ) {
			if ( 'holiday_hours' === $holiday_mode ) {
				$h_open  = ! empty( $settings['holiday_open'] ) ? $settings['holiday_open'] : '10:00';
				$h_close = ! empty( $settings['holiday_close'] ) ? $settings['holiday_close'] : '17:00';
				$h_lo    = isset( $settings['holiday_lo'] ) ? $settings['holiday_lo'] : '';
				return array(
					'source'       => 'holiday',
					'closed'       => false,
					'slots'        => array(
						array(
							'open'       => $h_open,
							'close'      => $h_close,
							'last_order' => $h_lo,
						),
					),
					'reason'       => $holiday_name,
					'holiday_name' => $holiday_name,
					'day_key'      => $day_key,
					'nth_week'     => $nth_week,
				);
			}
			return array(
				'source'       => 'holiday',
				'closed'       => true,
				'slots'        => array(),
				'reason'       => $holiday_name,
				'holiday_name' => $holiday_name,
				'day_key'      => $day_key,
				'nth_week'     => $nth_week,
			);
		}

		// 3. Nth-weekday closure rule (e.g. "1_wed", "3_wed").
		$nth_code     = $nth_week . '_' . $day_key;
		$nth_closures = isset( $settings['nth_closures'] ) && is_array( $settings['nth_closures'] ) ? $settings['nth_closures'] : array();
		if ( in_array( $nth_code, $nth_closures, true ) ) {
			return array(
				'source'       => 'nth_weekday',
				'closed'       => true,
				'slots'        => array(),
				'reason'       => $nth_code,
				'holiday_name' => $holiday_name,
				'day_key'      => $day_key,
				'nth_week'     => $nth_week,
			);
		}

		// 4. Regular weekly schedule.
		$weekly  = isset( $settings['weekly'] ) && is_array( $settings['weekly'] ) ? $settings['weekly'] : array();
		$day_cfg = isset( $weekly[ $day_key ] ) ? $weekly[ $day_key ] : array( 'closed' => true, 'slots' => array() );
		$slots   = ! empty( $day_cfg['slots'] ) && is_array( $day_cfg['slots'] ) ? $day_cfg['slots'] : array();

		return array(
			'source'       => 'regular',
			'closed'       => ! empty( $day_cfg['closed'] ) || empty( $slots ),
			'slots'        => $slots,
			'reason'       => '',
			'holiday_name' => $holiday_name,
			'day_key'      => $day_key,
			'nth_week'     => $nth_week,
		);
	}

	/**
	 * Evaluate full status at a given DateTimeImmutable (defaults to current JST/configured timezone).
	 *
	 * @param array<string, mixed>   $settings Normalized settings.
	 * @param DateTimeImmutable|null $now      Optional evaluation timestamp.
	 * @return array<string, mixed>
	 */
	public static function evaluate_now( $settings, $now = null ) {
		$tz = self::resolve_timezone( isset( $settings['timezone'] ) ? $settings['timezone'] : 'Asia/Tokyo' );
		if ( ! $now instanceof DateTimeImmutable ) {
			$now = new DateTimeImmutable( 'now', $tz );
		} else {
			$now = $now->setTimezone( $tz );
		}

		$lang     = self::resolve_language( isset( $settings['language'] ) ? $settings['language'] : 'auto' );
		$date_ymd = $now->format( 'Y-m-d' );
		$time_hm  = $now->format( 'H:i' );
		$now_min  = ( (int) $now->format( 'G' ) * 60 ) + (int) $now->format( 'i' );
		$today    = self::evaluate_date_schedule( $settings, $date_ymd, $lang );

		$next_open = self::find_next_opening( $settings, $now, $lang );

		if ( $today['closed'] ) {
			$state  = 'closed_regular';
			$badge  = 'ja' === $lang ? '本日定休日' : 'Closed Today';
			$detail = '';
			if ( 'special' === $today['source'] ) {
				$state  = 'closed_special';
				$badge  = 'ja' === $lang ? '臨時休業' : 'Temporary Closure';
				$detail = ! empty( $today['reason'] ) ? $today['reason'] : $badge;
			} elseif ( 'holiday' === $today['source'] ) {
				$state  = 'closed_holiday';
				$badge  = 'ja' === $lang ? '祝日休業' : 'Holiday Closure';
				$detail = $today['holiday_name'] ? $today['holiday_name'] : $badge;
			} elseif ( 'nth_weekday' === $today['source'] ) {
				$state  = 'closed_nth_weekday';
				$badge  = 'ja' === $lang ? '定期休業日' : 'Scheduled Closure';
				$detail = self::format_nth_label( $today['nth_week'], $today['day_key'], $lang );
			}
			return array(
				'state'          => $state,
				'tone'           => 'closed',
				'badge_label'    => $badge,
				'detail_text'    => $detail,
				'today_slots'    => array(),
				'next_open_text' => $next_open,
				'holiday_name'   => $today['holiday_name'],
				'special_reason' => 'special' === $today['source'] ? $today['reason'] : '',
				'evaluated_date' => $date_ymd,
				'evaluated_time' => $time_hm,
				'timezone'       => $tz->getName(),
				'lang'           => $lang,
			);
		}

		// Sort today's slots chronologically.
		$slots = $today['slots'];
		usort(
			$slots,
			function ( $a, $b ) {
				return strcmp( $a['open'], $b['open'] );
			}
		);

		$state  = 'closed_hours';
		$tone   = 'closed';
		$badge  = 'ja' === $lang ? '営業時間外' : 'Closed Now';
		$detail = self::format_slots_text( $slots );

		$active_slot_found = false;
		$upcoming_today    = null;
		$passed_today      = false;

		foreach ( $slots as $slot ) {
			$open_m  = self::time_to_minutes( $slot['open'] );
			$close_m = self::time_to_minutes( $slot['close'] );
			$lo_m    = ! empty( $slot['last_order'] ) ? self::time_to_minutes( $slot['last_order'] ) : null;
			if ( null === $open_m || null === $close_m ) {
				continue;
			}
			if ( $now_min >= $open_m && $now_min < $close_m ) {
				$active_slot_found = true;
				if ( null !== $lo_m && $lo_m > $open_m && $lo_m < $close_m && $now_min >= $lo_m ) {
					$state = 'last_order_passed';
					$tone  = 'warning';
					$badge = 'ja' === $lang ? 'L.O.終了（営業中）' : 'Last Order Passed';
					$detail = 'ja' === $lang
						? sprintf( '閉店 %s（L.O. %s 終了）', $slot['close'], $slot['last_order'] )
						: sprintf( 'Closes at %s (Last order %s ended)', $slot['close'], $slot['last_order'] );
				} else {
					$state = 'open';
					$tone  = 'open';
					$badge = 'ja' === $lang ? '営業中' : 'Open Now';
					if ( null !== $lo_m && $lo_m > $open_m && $lo_m < $close_m ) {
						$detail = 'ja' === $lang
							? sprintf( '〜%s（L.O. %s）', $slot['close'], $slot['last_order'] )
							: sprintf( 'Until %s (L.O. %s)', $slot['close'], $slot['last_order'] );
					} else {
						$detail = 'ja' === $lang
							? sprintf( '〜%s まで営業', $slot['close'] )
							: sprintf( 'Open until %s', $slot['close'] );
					}
				}
				break;
			}
			if ( $now_min < $open_m && null === $upcoming_today ) {
				$upcoming_today = $slot;
			}
			if ( $now_min >= $close_m ) {
				$passed_today = true;
			}
		}

		if ( ! $active_slot_found ) {
			if ( $passed_today && null !== $upcoming_today ) {
				$state  = 'break';
				$tone   = 'warning';
				$badge  = 'ja' === $lang ? '中休み中' : 'On Break';
				$detail = 'ja' === $lang
					? sprintf( '次の営業：%s〜%s', $upcoming_today['open'], $upcoming_today['close'] )
					: sprintf( 'Reopens %s-%s', $upcoming_today['open'], $upcoming_today['close'] );
			} elseif ( null !== $upcoming_today ) {
				$detail = 'ja' === $lang
					? sprintf( '本日の営業：%s〜%s', $upcoming_today['open'], $upcoming_today['close'] )
					: sprintf( 'Opens today at %s', $upcoming_today['open'] );
			}
		}

		if ( 'special' === $today['source'] && ! empty( $today['reason'] ) && 'open' === $state ) {
			$detail = $today['reason'] . ' / ' . $detail;
		} elseif ( 'holiday' === $today['source'] && ! empty( $today['holiday_name'] ) && 'open' === $state ) {
			$detail = $today['holiday_name'] . ' / ' . $detail;
		}

		return array(
			'state'          => $state,
			'tone'           => $tone,
			'badge_label'    => $badge,
			'detail_text'    => $detail,
			'today_slots'    => $slots,
			'next_open_text' => $next_open,
			'holiday_name'   => $today['holiday_name'],
			'special_reason' => 'special' === $today['source'] ? $today['reason'] : '',
			'evaluated_date' => $date_ymd,
			'evaluated_time' => $time_hm,
			'timezone'       => $tz->getName(),
			'lang'           => $lang,
		);
	}

	/**
	 * Find upcoming holiday or special closure notice within the next 14 days.
	 *
	 * @param array<string, mixed>   $settings Normalized settings.
	 * @param DateTimeImmutable|null $now      Optional timestamp.
	 * @return string
	 */
	public static function get_upcoming_notice( $settings, $now = null ) {
		$tz = self::resolve_timezone( isset( $settings['timezone'] ) ? $settings['timezone'] : 'Asia/Tokyo' );
		if ( ! $now instanceof DateTimeImmutable ) {
			$now = new DateTimeImmutable( 'now', $tz );
		} else {
			$now = $now->setTimezone( $tz );
		}
		$lang = self::resolve_language( isset( $settings['language'] ) ? $settings['language'] : 'auto' );

		for ( $i = 0; $i < 14; $i++ ) {
			$probe    = $now->modify( '+' . $i . ' days' );
			$date_ymd = $probe->format( 'Y-m-d' );
			$sched    = self::evaluate_date_schedule( $settings, $date_ymd, $lang );
			if ( in_array( $sched['source'], array( 'special', 'holiday', 'nth_weekday' ), true ) ) {
				$day_disp = 'ja' === $lang
					? $probe->format( 'n/j' ) . '(' . self::weekday_label( $sched['day_key'], 'ja' ) . ')'
					: $probe->format( 'M j' ) . ' (' . self::weekday_label( $sched['day_key'], 'en' ) . ')';
				if ( 'special' === $sched['source'] ) {
					$note = ! empty( $sched['reason'] ) ? $sched['reason'] : ( $sched['closed'] ? ( 'ja' === $lang ? '臨時休業' : 'Temporary closure' ) : ( 'ja' === $lang ? '特別営業' : 'Special hours' ) );
					$hrs  = $sched['closed'] ? ( 'ja' === $lang ? '休業' : 'Closed' ) : self::format_slots_text( $sched['slots'] );
					return sprintf( '%s %s: %s (%s)', $day_disp, $note, $hrs, 'ja' === $lang ? '特別日程' : 'Notice' );
				}
				if ( 'holiday' === $sched['source'] ) {
					$hrs = $sched['closed'] ? ( 'ja' === $lang ? '祝日休業' : 'Closed' ) : self::format_slots_text( $sched['slots'] );
					return sprintf( '%s %s: %s', $day_disp, $sched['holiday_name'], $hrs );
				}
				if ( 'nth_weekday' === $sched['source'] ) {
					return sprintf( '%s %s', $day_disp, self::format_nth_label( $sched['nth_week'], $sched['day_key'], $lang ) );
				}
			}
		}

		return '';
	}

	/**
	 * Find the next opening window string within the next 14 days.
	 *
	 * @param array<string, mixed> $settings Normalized settings.
	 * @param DateTimeImmutable    $now      Current timestamp in target TZ.
	 * @param string               $lang     'ja' or 'en'.
	 * @return string
	 */
	private static function find_next_opening( $settings, $now, $lang ) {
		$now_min = ( (int) $now->format( 'G' ) * 60 ) + (int) $now->format( 'i' );

		for ( $i = 0; $i < 14; $i++ ) {
			$probe    = $now->modify( '+' . $i . ' days' );
			$date_ymd = $probe->format( 'Y-m-d' );
			$sched    = self::evaluate_date_schedule( $settings, $date_ymd, $lang );
			if ( $sched['closed'] || empty( $sched['slots'] ) ) {
				continue;
			}
			$slots = $sched['slots'];
			usort(
				$slots,
				function ( $a, $b ) {
					return strcmp( $a['open'], $b['open'] );
				}
			);
			foreach ( $slots as $slot ) {
				$open_m = self::time_to_minutes( $slot['open'] );
				if ( null === $open_m ) {
					continue;
				}
				if ( 0 === $i && $now_min >= $open_m ) {
					continue;
				}
				if ( 0 === $i ) {
					return 'ja' === $lang
						? sprintf( '次回営業：本日 %s〜', $slot['open'] )
						: sprintf( 'Next open: Today %s', $slot['open'] );
				}
				if ( 1 === $i ) {
					return 'ja' === $lang
						? sprintf( '次回営業：明日 %s〜', $slot['open'] )
						: sprintf( 'Next open: Tomorrow %s', $slot['open'] );
				}
				$wd = self::weekday_label( $sched['day_key'], $lang );
				return 'ja' === $lang
					? sprintf( '次回営業：%s(%s) %s〜', $probe->format( 'n/j' ), $wd, $slot['open'] )
					: sprintf( 'Next open: %s (%s) %s', $probe->format( 'M j' ), $wd, $slot['open'] );
			}
		}

		return '';
	}

	/**
	 * Format slots list as compact display text.
	 *
	 * @param array<int, array<string, string>> $slots Slot list.
	 * @return string
	 */
	public static function format_slots_text( $slots ) {
		if ( empty( $slots ) ) {
			return '';
		}
		$parts = array();
		foreach ( $slots as $slot ) {
			$text = $slot['open'] . '-' . $slot['close'];
			if ( ! empty( $slot['last_order'] ) ) {
				$text .= ' (L.O. ' . $slot['last_order'] . ')';
			}
			$parts[] = $text;
		}
		return implode( ' / ', $parts );
	}

	/**
	 * Localized short weekday label.
	 *
	 * @param string $day_key mon..sun.
	 * @param string $lang    ja or en.
	 * @return string
	 */
	public static function weekday_label( $day_key, $lang = 'ja' ) {
		$ja = array(
			'mon' => '月',
			'tue' => '火',
			'wed' => '水',
			'thu' => '木',
			'fri' => '金',
			'sat' => '土',
			'sun' => '日',
		);
		$en = array(
			'mon' => 'Mon',
			'tue' => 'Tue',
			'wed' => 'Wed',
			'thu' => 'Thu',
			'fri' => 'Fri',
			'sat' => 'Sat',
			'sun' => 'Sun',
		);
		$map = 'ja' === $lang ? $ja : $en;
		return isset( $map[ $day_key ] ) ? $map[ $day_key ] : $day_key;
	}

	/**
	 * Localized Nth-weekday closure label.
	 *
	 * @param int    $nth     1..5.
	 * @param string $day_key mon..sun.
	 * @param string $lang    ja or en.
	 * @return string
	 */
	private static function format_nth_label( $nth, $day_key, $lang ) {
		$wd = self::weekday_label( $day_key, $lang );
		if ( 'ja' === $lang ) {
			return sprintf( '第%d%s曜日定休', (int) $nth, $wd );
		}
		$suffix = array( 1 => 'st', 2 => 'nd', 3 => 'rd' );
		$ord    = $nth . ( isset( $suffix[ $nth ] ) ? $suffix[ $nth ] : 'th' );
		return sprintf( 'Closed %s %s', $ord, $wd );
	}
}
