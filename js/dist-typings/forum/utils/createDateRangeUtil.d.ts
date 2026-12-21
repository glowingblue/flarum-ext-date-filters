import type { DatePresetId } from '../../common/DateFilter';
export declare function localToday(): string;
export declare function startOfLocalDay(day: string): string;
/**
 * Each end is converted on its own: a day across a DST change isn't 24 hours.
 */
export declare function localDayRange(start: string, endExclusive: string): string;
export declare function addDays(day: string, days: number): string;
/**
 * Whether the value is a real calendar day written as YYYY-MM-DD.
 */
export declare function isValidDay(value?: string): value is string;
export declare function createPresetDateRange(preset: DatePresetId): string | null;
export declare function createCustomDateRange(start?: string, end?: string): string | null;
