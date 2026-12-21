import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import setRouteWithForcedRefresh from 'flarum/common/utils/setRouteWithForcedRefresh';
import GlobalSearchState from 'flarum/forum/states/GlobalSearchState';
import DateFilter from '../../common/DateFilter';

export default function extendGlobalSearchState() {
	extend(GlobalSearchState.prototype, 'stickyParams', function (params: Record<string, string>): void {
		const date = m.route.param('date');
		const custom = date === DateFilter.CUSTOM_DATE_PRESET;

		// Kept without a value, as core does for sort: PaginatedListState.paramsChanged()
		// compares only the keys it is given, so a dropped key would keep the old range.
		params.date = date || undefined;
		params.start = (custom && m.route.param('start')) || undefined;
		params.end = (custom && m.route.param('end')) || undefined;
	});

	GlobalSearchState.prototype.changeDate = function (date: string, range?: { start?: string; end?: string }): void {
		const params = this.params();

		if (date === DateFilter.DEFAULT_DATE_PRESET) {
			delete params.date;
			delete params.start;
			delete params.end;
		} else {
			params.date = date;

			if (date === DateFilter.CUSTOM_DATE_PRESET) {
				if (range?.start) params.start = range.start;
				else delete params.start;

				if (range?.end) params.end = range.end;
				else delete params.end;
			} else {
				delete params.start;
				delete params.end;
			}
		}

		setRouteWithForcedRefresh(app.route(app.current.get('routeName'), params));
	};
}
