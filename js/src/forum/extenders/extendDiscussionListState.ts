import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import DiscussionListState from 'flarum/forum/states/DiscussionListState';
import DateFilter from '../../common/DateFilter';
import { createCustomDateRange, createPresetDateRange } from '../utils/createDateRangeUtil';

import type { PaginatedListParams } from 'flarum/common/states/PaginatedListState';
import type { DatePresetId } from '../../common/DateFilter';

export default function extendDiscussionListState() {
	DiscussionListState.prototype.dateFilterMap = function (): Record<DatePresetId, string> {
		return {
			allTime: 'allTime',
			today: 'today',
			yesterday: 'yesterday',
			'past-7-days': 'past-7-days',
			'past-30-days': 'past-30-days',
			'past-365-days': 'past-365-days',
		};
	};

	extend(DiscussionListState.prototype, 'requestParams', function (params: PaginatedListParams) {
		const selectedPreset = app.search.state.params().date ?? DateFilter.DEFAULT_DATE_PRESET;

		let created: string | null = null;

		if (selectedPreset === DateFilter.CUSTOM_DATE_PRESET) {
			created = createCustomDateRange(app.search.state.params().start, app.search.state.params().end);
		} else {
			const preset = (selectedPreset in app.discussions.dateFilterMap() ? selectedPreset : DateFilter.DEFAULT_DATE_PRESET) as DatePresetId;
			created = createPresetDateRange(preset);
		}

		params.filter ||= {};

		if (created) {
			// Turn gambits in the search (such as a typed `created:`) into filters
			// now, rather than when the store sends the request, so the selected
			// range replaces a typed one.
			if (params.filter.q) {
				params.filter = app.search.gambits.apply('discussions', params.filter);
			}

			delete params.filter.created;
			params.filter.createdRange = created;
		}
	});

	// The server renders a date-filtered list with UTC days, not knowing the
	// browser's timezone, so that list is requested again. The rest of the
	// preloaded document, such as a tag page's tags, still goes to the store.
	override(DiscussionListState.prototype, 'refresh', function (this: DiscussionListState, original: (page?: number) => Promise<void>, page?: number) {
		const filter = this.requestParams().filter as Record<string, unknown> | undefined;

		if (app.search.state.params().date && filter?.createdRange) {
			app.preloadedApiDocument();
		}

		return original(page);
	});
}
