import DateFilter from '../../common/DateFilter';

import type { DatePresetId } from '../../common/DateFilter';

const DAY_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

export function localToday(): string {
	const now = new Date();
	const pad = (n: number) => String(n).padStart(2, '0');

	return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

export function startOfLocalDay(day: string): string {
	const [year, month, date] = day.split('-').map(Number);
	const start = new Date(0);

	// setFullYear, unlike the Date constructor, doesn't read years 0-99 as 19xx.
	start.setFullYear(year, month - 1, date);
	start.setHours(0, 0, 0, 0);

	return start.toISOString().replace(/\.\d{3}Z$/, 'Z');
}

/**
 * Each end is converted on its own: a day across a DST change isn't 24 hours.
 */
export function localDayRange(start: string, endExclusive: string): string {
	return `${startOfLocalDay(start)}..${startOfLocalDay(endExclusive)}`;
}

export function addDays(day: string, days: number): string {
	const date = new Date(`${day}T00:00:00Z`);
	date.setUTCDate(date.getUTCDate() + days);

	return date.toISOString().slice(0, 10);
}

/**
 * Whether the value is a real calendar day written as YYYY-MM-DD.
 */
export function isValidDay(value?: string): value is string {
	if (!value || !DAY_PATTERN.test(value)) return false;

	const date = new Date(`${value}T00:00:00Z`);

	// Kept to days whose bounds stay within four-digit years in any timezone, as on the server.
	return !isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value && value >= '1000-01-01' && value <= '9998-12-31';
}

export function createPresetDateRange(preset: DatePresetId): string | null {
	if (preset === DateFilter.DEFAULT_DATE_PRESET) return null;

	const today = localToday();

	let start: string;
	let endExclusive: string;

	switch (preset) {
		case 'today':
			start = today;
			endExclusive = addDays(today, 1);
			break;

		case 'yesterday':
			start = addDays(today, -1);
			endExclusive = today;
			break;

		case 'past-7-days':
			start = addDays(today, -6);
			endExclusive = addDays(today, 1);
			break;

		case 'past-30-days':
			start = addDays(today, -29);
			endExclusive = addDays(today, 1);
			break;

		case 'past-365-days':
			start = addDays(today, -364);
			endExclusive = addDays(today, 1);
			break;

		default:
			return null;
	}

	return localDayRange(start, endExclusive);
}

export function createCustomDateRange(start?: string, end?: string): string | null {
	if (!isValidDay(start) || !isValidDay(end)) return null;

	// YYYY-MM-DD strings sort in date order.
	if (end < start) return null;

	return localDayRange(start, addDays(end, 1));
}
