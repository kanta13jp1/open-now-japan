( function () {
	const DAY_KEYS = [ 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ];

	function toMinutes( hhmm ) {
		if ( ! hhmm || ! /^\d{2}:\d{2}$/.test( hhmm ) ) {
			return null;
		}
		const [ h, m ] = hhmm.split( ':' ).map( Number );
		if ( h < 0 || h > 23 || m < 0 || m > 59 ) {
			return null;
		}
		return h * 60 + m;
	}

	function getPartsInTz( date, timeZone ) {
		const fmt = new Intl.DateTimeFormat( 'en-CA', {
			timeZone,
			year: 'numeric',
			month: '2-digit',
			day: '2-digit',
			hour: '2-digit',
			minute: '2-digit',
			weekday: 'short',
			hour12: false,
		} );
		const parts = {};
		for ( const part of fmt.formatToParts( date ) ) {
			parts[ part.type ] = part.value;
		}
		const wkMap = {
			Sun: 0,
			Mon: 1,
			Tue: 2,
			Wed: 3,
			Thu: 4,
			Fri: 5,
			Sat: 6,
		};
		const hourNum = Number( parts.hour ) === 24 ? 0 : Number( parts.hour );
		const minNum = Number( parts.minute );
		const dateYmd = `${ parts.year }-${ parts.month }-${ parts.day }`;
		const dayOfMonth = Number( parts.day );
		const nthWeek = Math.floor( ( dayOfMonth - 1 ) / 7 ) + 1;
		const w = wkMap[ parts.weekday ] ?? 0;
		return {
			dateYmd,
			nowMin: hourNum * 60 + minNum,
			dayKey: DAY_KEYS[ w ],
			nthWeek,
		};
	}

	function evalSchedule( cfg, dateYmd, dayKey, nthWeek ) {
		const rules = Array.isArray( cfg.specialRules ) ? cfg.specialRules : [];
		for ( const rule of rules ) {
			if ( dateYmd >= rule.start && dateYmd <= rule.end ) {
				return {
					source: 'special',
					closed: Boolean( rule.closed ),
					slots: rule.slots || [],
					reason: rule.reason || '',
				};
			}
		}

		const holidays = cfg.holidays || {};
		const holName = holidays[ dateYmd ] || null;
		if ( holName && cfg.holidayMode !== 'normal' ) {
			if ( cfg.holidayMode === 'holiday_hours' ) {
				return {
					source: 'holiday',
					closed: false,
					slots: cfg.holidaySlots || [],
					reason: holName,
				};
			}
			return {
				source: 'holiday',
				closed: true,
				slots: [],
				reason: holName,
			};
		}

		const nthCode = `${ nthWeek }_${ dayKey }`;
		const nthList = Array.isArray( cfg.nthClosures ) ? cfg.nthClosures : [];
		if ( nthList.includes( nthCode ) ) {
			return {
				source: 'nth_weekday',
				closed: true,
				slots: [],
				reason: nthCode,
			};
		}

		const dayCfg = ( cfg.weekly && cfg.weekly[ dayKey ] ) || {
			closed: true,
			slots: [],
		};
		const slots = Array.isArray( dayCfg.slots ) ? dayCfg.slots : [];
		return {
			source: 'regular',
			closed: Boolean( dayCfg.closed ) || slots.length === 0,
			slots,
			reason: '',
		};
	}

	function formatNth( reason, lang ) {
		const [ nth, dk ] = reason.split( '_' );
		const ja = {
			mon: '月',
			tue: '火',
			wed: '水',
			thu: '木',
			fri: '金',
			sat: '土',
			sun: '日',
		};
		const en = {
			mon: 'Mon',
			tue: 'Tue',
			wed: 'Wed',
			thu: 'Thu',
			fri: 'Fri',
			sat: 'Sat',
			sun: 'Sun',
		};
		if ( lang === 'ja' ) {
			return `第${ nth }${ ja[ dk ] || dk }曜日定休`;
		}
		const sfx = { 1: 'st', 2: 'nd', 3: 'rd' };
		return `Closed ${ nth }${ sfx[ nth ] || 'th' } ${ en[ dk ] || dk }`;
	}

	function updateWidget( widget ) {
		const raw = widget.getAttribute( 'data-onj-config' );
		if ( ! raw ) {
			return;
		}
		let cfg;
		try {
			cfg = JSON.parse( raw );
		} catch {
			return;
		}

		const badgeEl = widget.querySelector( '[data-onj-badge]' );
		const badgeTextEl = widget.querySelector( '[data-onj-badge-text]' );
		const detailEl = widget.querySelector( '[data-onj-detail]' );
		if ( ! badgeEl || ! badgeTextEl || ! detailEl ) {
			return;
		}

		const tz = cfg.timezone || 'Asia/Tokyo';
		const lang = cfg.lang === 'ja' ? 'ja' : 'en';
		const nowParts = getPartsInTz( new Date(), tz );
		const sched = evalSchedule(
			cfg,
			nowParts.dateYmd,
			nowParts.dayKey,
			nowParts.nthWeek
		);

		let tone = 'closed';
		let badge = lang === 'ja' ? '営業時間外' : 'Closed Now';
		let detail = '';

		if ( sched.closed ) {
			if ( sched.source === 'special' ) {
				badge = lang === 'ja' ? '臨時休業' : 'Temporary Closure';
				detail = sched.reason || badge;
			} else if ( sched.source === 'holiday' ) {
				badge = lang === 'ja' ? '祝日休業' : 'Holiday Closure';
				detail = sched.reason || badge;
			} else if ( sched.source === 'nth_weekday' ) {
				badge = lang === 'ja' ? '定期休業日' : 'Scheduled Closure';
				detail = formatNth( sched.reason, lang );
			} else {
				badge = lang === 'ja' ? '本日定休日' : 'Closed Today';
			}
		} else {
			const slots = [ ...sched.slots ].sort( ( a, b ) =>
				a.open.localeCompare( b.open )
			);
			let active = false;
			let passed = false;
			let upcoming = null;
			for ( const s of slots ) {
				const om = toMinutes( s.open );
				const cm = toMinutes( s.close );
				const lom = toMinutes( s.last_order );
				if ( om === null || cm === null ) {
					continue;
				}
				if ( nowParts.nowMin >= om && nowParts.nowMin < cm ) {
					active = true;
					if ( lom !== null && lom < cm && nowParts.nowMin >= lom ) {
						tone = 'warning';
						badge =
							lang === 'ja'
								? 'L.O.終了（営業中）'
								: 'Last Order Passed';
						detail =
							lang === 'ja'
								? `閉店 ${ s.close }（L.O. ${ s.last_order } 終了）`
								: `Closes at ${ s.close } (Last order ${ s.last_order } ended)`;
					} else {
						tone = 'open';
						badge = lang === 'ja' ? '営業中' : 'Open Now';
						if ( lom !== null && lom < cm ) {
							detail =
								lang === 'ja'
									? `〜${ s.close }（L.O. ${ s.last_order }）`
									: `Until ${ s.close } (L.O. ${ s.last_order })`;
						} else {
							detail =
								lang === 'ja'
									? `〜${ s.close } まで営業`
									: `Open until ${ s.close }`;
						}
					}
					break;
				}
				if ( nowParts.nowMin < om && ! upcoming ) {
					upcoming = s;
				}
				if ( nowParts.nowMin >= cm ) {
					passed = true;
				}
			}

			if ( ! active ) {
				if ( passed && upcoming ) {
					tone = 'warning';
					badge = lang === 'ja' ? '中休み中' : 'On Break';
					detail =
						lang === 'ja'
							? `次の営業：${ upcoming.open }〜${ upcoming.close }`
							: `Reopens ${ upcoming.open }-${ upcoming.close }`;
				} else if ( upcoming ) {
					detail =
						lang === 'ja'
							? `本日の営業：${ upcoming.open }〜${ upcoming.close }`
							: `Opens today at ${ upcoming.open }`;
				}
			} else if ( sched.reason && tone === 'open' ) {
				detail = `${ sched.reason } / ${ detail }`;
			}
		}

		badgeEl.classList.remove(
			'onj-tone-open',
			'onj-tone-warning',
			'onj-tone-closed'
		);
		badgeEl.classList.add( `onj-tone-${ tone }` );
		badgeTextEl.textContent = badge;
		detailEl.textContent = detail;

		const rows = widget.querySelectorAll( '[data-onj-day]' );
		for ( const row of rows ) {
			row.classList.toggle(
				'onj-is-today',
				row.getAttribute( 'data-onj-day' ) === nowParts.dayKey
			);
		}
	}

	function initAll() {
		const widgets = document.querySelectorAll(
			'.onj-widget[data-onj-config]'
		);
		for ( const w of widgets ) {
			updateWidget( w );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initAll );
	} else {
		initAll();
	}
} )();
