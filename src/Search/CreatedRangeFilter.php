<?php

/*
 * This file is part of glowingblue/date-filters.
 *
 * Copyright (c) Glowing Blue AG.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace GlowingBlue\DateFilters\Search;

use DateTimeImmutable;
use DateTimeZone;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\RefineFilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;
use Illuminate\Database\Eloquent\Builder;

/**
 * Discussions started from `start` up to, but not including, `end`: two
 * ISO 8601 instants joined by `..`. Instants rather than days, so a client
 * can bound the days in the viewer's own timezone.
 *
 * @implements RefineFilterInterface<DatabaseSearchState>
 */
class CreatedRangeFilter implements RefineFilterInterface
{
    use ValidateFilterTrait;

    // Whole seconds, as discussions store them.
    private const INSTANT = '\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)';

    public function getFilterKey(): string
    {
        return 'createdRange';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $range = self::parse($this->asString($value));

        if (!$range) {
            $this->throwValidationException('glowingblue-date-filters.api.invalid_created_range_message');
        }

        [$start, $end] = $range;

        $query = $state->getQuery();
        $column = $query->getModel()->qualifyColumn('created_at');

        $constraint = fn (Builder $query) => $query->where($column, '>=', $start)->where($column, '<', $end);

        $negate ? $query->whereNot($constraint) : $query->where($constraint);
    }

    /**
     * @return array{string, string}|null the bounds as UTC datetimes, as discussions store them
     */
    public static function parse(string $value): ?array
    {
        if (!preg_match('/^('.self::INSTANT.')\.\.('.self::INSTANT.')$/', $value, $matches)) {
            return null;
        }

        $start = self::parseInstant($matches[1]);
        $end = self::parseInstant($matches[2]);

        if (!$start || !$end || $end <= $start) {
            return null;
        }

        return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
    }

    private static function parseInstant(string $value): ?DateTimeImmutable
    {
        try {
            $instant = new DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }

        // Out-of-range parts such as 31 February roll over rather than fail.
        if (DateTimeImmutable::getLastErrors()) {
            return null;
        }

        $instant = $instant->setTimezone(new DateTimeZone('UTC'));
        $year = (int) $instant->format('Y');

        // Year 0 (no such year in PostgreSQL) and five-digit years can't be compared with stored dates.
        return $year >= 1 && $year <= 9999 ? $instant : null;
    }
}
