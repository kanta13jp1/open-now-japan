# Open Now Japan

Lightweight WordPress plugin displaying real-time business status (`Open Now`, `Last Order Passed`, `On Break`, `Holiday Closure`, `Temporary Closure`, `Closed Today`), upcoming Japanese holiday/closure notices, weekly business hours, and Schema.org `LocalBusiness` JSON-LD.

## Key Capabilities

- **Official Japanese Holidays**: Bundles Cabinet Office (`syukujitsu.csv`) 2025–2027 dates plus statutory calculation for 2028+ with zero external HTTP calls.
- **Nth-Weekday & Temporary Overrides**: 1st–5th weekday closure checkboxes + multiline date/range overrides (`YYYY-MM-DD|closed|Reason`, `YYYY-MM-DD..YYYY-MM-DD|closed|Break`, `YYYY-MM-DD|11:00-18:00|17:30|Special`).
- **Split Shifts & Last Order**: Supports up to 2 slots per day and automatic `On Break` / `Last Order Passed` states.
- **Cache-Proof Client Evaluation**: Vanilla JS (`Intl.DateTimeFormat` in `Asia/Tokyo`) updates the status badge even on statically cached pages.
- **Schema.org JSON-LD**: Emits `LocalBusiness` (or chosen subtype) `openingHoursSpecification` and 60-day `specialOpeningHoursSpecification`.

## Local Checks

```bash
php tests/test-onj-core.php
npm ci
npm run lint:js
npm run lint:css
npm run build
npm run plugin-zip
```
