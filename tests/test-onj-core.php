<?php
/**
 * Standalone PHP CLI test suite for Open Now Japan core logic.
 * Run with: php tests/test-onj-core.php
 *
 * @package OpenNowJapan
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

require_once dirname( __DIR__ ) . '/includes/class-onj-holidays.php';
require_once dirname( __DIR__ ) . '/includes/class-onj-evaluator.php';
require_once dirname( __DIR__ ) . '/includes/class-onj-jsonld.php';
require_once dirname( __DIR__ ) . '/includes/class-onj-settings.php';

$failures = 0;

function onj_assert( $condition, $message ) {
	global $failures;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		++$failures;
	} else {
		echo "PASS: {$message}\n";
	}
}

$tz = new DateTimeZone( 'Asia/Tokyo' );

// 1. Official Cabinet Office holiday checks (2025-2027).
onj_assert( '元日' === ONJ_Holidays::get_holiday_name( '2026-01-01', 'ja' ), '2026-01-01 is Ganjitsu' );
onj_assert( '休日' === ONJ_Holidays::get_holiday_name( '2026-05-06', 'ja' ), '2026-05-06 is substitute holiday' );
onj_assert( '休日' === ONJ_Holidays::get_holiday_name( '2026-09-22', 'ja' ), '2026-09-22 is Citizen holiday' );
onj_assert( '休日' === ONJ_Holidays::get_holiday_name( '2027-03-22', 'ja' ), '2027-03-22 is substitute holiday' );
onj_assert( null === ONJ_Holidays::get_holiday_name( '2026-12-02', 'ja' ), '2026-12-02 is not a national holiday' );

// 2. Statutory calculation parity against Cabinet Office CSV for 2025, 2026, 2027.
foreach ( array( 2025, 2026, 2027 ) as $yr ) {
	$official   = ONJ_Holidays::get_year_holidays( $yr );
	$calculated = ONJ_Holidays::calculate_year_holidays( $yr );
	onj_assert( $official === $calculated, "Statutory holiday calculation matches Cabinet Office CSV 100% for {$yr}" );
}
$h2028 = ONJ_Holidays::get_year_holidays( 2028 );
onj_assert( isset( $h2028['2028-01-10'] ) && '成人の日' === $h2028['2028-01-10'], '2028 Coming of Age Day computed on 2nd Monday' );

// Base test settings: Mon-Fri 11:30-14:30 (L.O.14:00) & 17:30-21:00 (L.O.20:30), Sat 12:00-20:00, Sun closed.
$settings = ONJ_Settings::get_defaults();
$settings['business_name'] = 'Kanda Bistro Test';
$settings['language']      = 'ja';
$settings['weekly']['mon'] = array(
	'closed' => false,
	'slots'  => array(
		array( 'open' => '11:30', 'close' => '14:30', 'last_order' => '14:00' ),
		array( 'open' => '17:30', 'close' => '21:00', 'last_order' => '20:30' ),
	),
);
$settings['weekly']['wed'] = array(
	'closed' => false,
	'slots'  => array(
		array( 'open' => '10:00', 'close' => '19:00', 'last_order' => '18:30' ),
	),
);
$settings['nth_closures']  = array( '1_wed', '3_wed' );
$settings['holiday_mode']  = 'closed';
$settings['special_rules'] = "2026-12-29..2027-01-03|closed|年末年始休業\n2026-12-06|11:00-16:00|15:30|特別営業";

// 3. Normal Open (2026-12-07 Monday 12:00 JST).
$res_open = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-07 12:00:00', $tz ) );
onj_assert( 'open' === $res_open['state'], 'Mon 12:00 evaluates to open' );

// 4. Last Order Passed (2026-12-07 Monday 14:15 JST).
$res_lo = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-07 14:15:00', $tz ) );
onj_assert( 'last_order_passed' === $res_lo['state'], 'Mon 14:15 evaluates to last_order_passed' );

// 5. Split-shift break (2026-12-07 Monday 15:30 JST).
$res_break = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-07 15:30:00', $tz ) );
onj_assert( 'break' === $res_break['state'], 'Mon 15:30 evaluates to break' );

// 6. Regular after-hours closed (2026-12-07 Monday 22:00 JST).
$res_after = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-07 22:00:00', $tz ) );
onj_assert( 'closed_hours' === $res_after['state'] && '' !== $res_after['next_open_text'], 'Mon 22:00 evaluates to closed_hours with next_open_text' );

// 7. Nth-weekday closure: 2026-12-02 is 1st Wednesday -> closed_nth_weekday.
$res_nth = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-02 12:00:00', $tz ) );
onj_assert( 'closed_nth_weekday' === $res_nth['state'], '2026-12-02 (1st Wed) evaluates to closed_nth_weekday' );

// 8. Non-Nth Wednesday: 2026-12-09 is 2nd Wednesday -> open.
$res_wed2 = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-09 12:00:00', $tz ) );
onj_assert( 'open' === $res_wed2['state'], '2026-12-09 (2nd Wed) evaluates to open' );

// 9. National Holiday closed (2026-11-23 Monday Labor Thanksgiving Day).
$res_hol = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-11-23 12:00:00', $tz ) );
onj_assert( 'closed_holiday' === $res_hol['state'] && '勤労感謝の日' === $res_hol['holiday_name'], '2026-11-23 evaluates to closed_holiday' );

// 10. National Holiday with holiday_hours mode.
$settings_hol_hrs                 = $settings;
$settings_hol_hrs['holiday_mode'] = 'holiday_hours';
$res_hol_open                     = ONJ_Evaluator::evaluate_now( $settings_hol_hrs, new DateTimeImmutable( '2026-11-23 12:00:00', $tz ) );
onj_assert( 'open' === $res_hol_open['state'], 'holiday_hours mode opens on national holiday' );

// 11. Temporary closure range (2026-12-30).
$res_temp = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-30 12:00:00', $tz ) );
onj_assert( 'closed_special' === $res_temp['state'] && '年末年始休業' === $res_temp['special_reason'], '2026-12-30 evaluates to closed_special with reason' );

// 12. Special override open on a normally closed Sunday (2026-12-06).
$res_sp_open = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-06 13:00:00', $tz ) );
onj_assert( 'open' === $res_sp_open['state'] && '特別営業' === $res_sp_open['special_reason'], '2026-12-06 special override opens on Sunday' );

// 13. Schema.org LocalBusiness JSON-LD verification.
$jsonld = ONJ_Jsonld::build_payload( $settings, 'https://example.jp/', new DateTimeImmutable( '2026-12-01 12:00:00', $tz ) );
onj_assert( 'LocalBusiness' === $jsonld['@type'] && ! empty( $jsonld['openingHoursSpecification'] ) && ! empty( $jsonld['specialOpeningHoursSpecification'] ), 'LocalBusiness JSON-LD includes regular and specialOpeningHoursSpecification' );

// 14. Special rules date validation and reversed range normalization.
$parsed_rules = ONJ_Evaluator::parse_special_rules(
	"2026-02-31|closed|Invalid Feb date\n" .
	"2026-13-01|closed|Invalid month\n" .
	"2026-02-28..2026-02-31|closed|Invalid range end\n" .
	"2026-12-31..2026-12-29|closed|Reversed range\n" .
	"2026-06-01|10:00-18:00|Valid single date"
);
onj_assert(
	2 === count( $parsed_rules )
		&& '2026-12-29' === $parsed_rules[0]['start']
		&& '2026-12-31' === $parsed_rules[0]['end']
		&& '2026-06-01' === $parsed_rules[1]['start'],
	'parse_special_rules ignores invalid calendar dates and normalizes reversed ranges'
);

// 15. Invalid and empty timezone fallback to Asia/Tokyo without throwing.
onj_assert( 'Asia/Tokyo' === ONJ_Evaluator::resolve_timezone( 'Invalid/Timezone' )->getName(), 'resolve_timezone falls back to Asia/Tokyo for invalid timezone' );
onj_assert( 'Asia/Tokyo' === ONJ_Evaluator::resolve_timezone( '' )->getName(), 'resolve_timezone falls back to Asia/Tokyo for empty timezone' );
$settings_bad_tz             = $settings;
$settings_bad_tz['timezone'] = 'Invalid/Timezone';
$res_bad_tz                  = ONJ_Evaluator::evaluate_now( $settings_bad_tz, new DateTimeImmutable( '2026-12-07 12:00:00', $tz ) );
onj_assert( 'Asia/Tokyo' === $res_bad_tz['timezone'] && 'open' === $res_bad_tz['state'], 'evaluate_now falls back to Asia/Tokyo on invalid timezone' );
$notice_bad_tz = ONJ_Evaluator::get_upcoming_notice( $settings_bad_tz, new DateTimeImmutable( '2026-12-01 12:00:00', $tz ) );
onj_assert( '' !== $notice_bad_tz, 'get_upcoming_notice falls back to Asia/Tokyo on invalid timezone' );

// 16. Misconfigured last_order <= open is ignored so slot remains open.
$settings_bad_lo                  = $settings;
$settings_bad_lo['weekly']['mon'] = array(
	'closed' => false,
	'slots'  => array(
		array( 'open' => '11:30', 'close' => '14:30', 'last_order' => '11:00' ),
	),
);
$res_bad_lo = ONJ_Evaluator::evaluate_now( $settings_bad_lo, new DateTimeImmutable( '2026-12-07 12:00:00', $tz ) );
onj_assert( 'open' === $res_bad_lo['state'] && false === strpos( $res_bad_lo['detail_text'], 'L.O.' ), 'last_order before open keeps slot open and omits L.O.' );
$settings_eq_lo                  = $settings;
$settings_eq_lo['weekly']['mon'] = array(
	'closed' => false,
	'slots'  => array(
		array( 'open' => '11:30', 'close' => '14:30', 'last_order' => '11:30' ),
	),
);
$res_eq_lo = ONJ_Evaluator::evaluate_now( $settings_eq_lo, new DateTimeImmutable( '2026-12-07 12:00:00', $tz ) );
onj_assert( 'open' === $res_eq_lo['state'] && false === strpos( $res_eq_lo['detail_text'], 'L.O.' ), 'last_order equal to open keeps slot open and omits L.O.' );

// 17. Exact slot boundary minutes on Monday (11:30-14:30, L.O. 14:00, evening 17:30-21:00).
$res_1129 = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-07 11:29:00', $tz ) );
$res_1130 = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-07 11:30:00', $tz ) );
$res_1400 = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-07 14:00:00', $tz ) );
$res_1430 = ONJ_Evaluator::evaluate_now( $settings, new DateTimeImmutable( '2026-12-07 14:30:00', $tz ) );
onj_assert(
	'closed_hours' === $res_1129['state']
		&& 'open' === $res_1130['state']
		&& 'last_order_passed' === $res_1400['state']
		&& 'break' === $res_1430['state'],
	'Exact boundary minutes transition cleanly (11:29/11:30/14:00/14:30)'
);

// 18. English output labels.
$settings_en             = $settings;
$settings_en['language'] = 'en';
$res_en_open             = ONJ_Evaluator::evaluate_now( $settings_en, new DateTimeImmutable( '2026-12-07 12:00:00', $tz ) );
$res_en_lo               = ONJ_Evaluator::evaluate_now( $settings_en, new DateTimeImmutable( '2026-12-07 14:15:00', $tz ) );
$res_en_special          = ONJ_Evaluator::evaluate_now( $settings_en, new DateTimeImmutable( '2026-12-30 12:00:00', $tz ) );
onj_assert(
	'Open Now' === $res_en_open['badge_label']
		&& 'Last Order Passed' === $res_en_lo['badge_label']
		&& 'Temporary Closure' === $res_en_special['badge_label'],
	'English language setting renders expected badge labels'
);

// 19. get_upcoming_notice covers nth-weekday, special, holiday, and empty cases.
$notice_nth     = ONJ_Evaluator::get_upcoming_notice( $settings, new DateTimeImmutable( '2026-12-01 12:00:00', $tz ) );
$notice_special = ONJ_Evaluator::get_upcoming_notice( $settings, new DateTimeImmutable( '2026-12-05 12:00:00', $tz ) );
$notice_holiday = ONJ_Evaluator::get_upcoming_notice( $settings, new DateTimeImmutable( '2026-11-22 12:00:00', $tz ) );
$settings_none                  = ONJ_Settings::get_defaults();
$settings_none['holiday_mode']  = 'normal';
$settings_none['nth_closures']  = array();
$settings_none['special_rules'] = '';
$notice_none                    = ONJ_Evaluator::get_upcoming_notice( $settings_none, new DateTimeImmutable( '2026-12-07 12:00:00', $tz ) );
onj_assert(
	false !== strpos( $notice_nth, '第1水曜日定休' )
		&& false !== strpos( $notice_special, '特別営業' )
		&& false !== strpos( $notice_holiday, '勤労感謝の日' )
		&& '' === $notice_none,
	'get_upcoming_notice reports nth-weekday, special, holiday, and returns empty when none exist'
);

echo "\nTotal failures: {$failures}\n";
exit( $failures > 0 ? 1 : 0 );
