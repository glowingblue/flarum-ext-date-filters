<?php

/*
 * This file is part of glowingblue/date-filters.
 *
 * Copyright (c) Glowing Blue AG.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace GlowingBlue\DateFilters\Middleware;

use Carbon\CarbonImmutable;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Support\Arr;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class DateFilterMiddleware implements MiddlewareInterface
{
    // The viewer's timezone isn't known here: with a date filter, the forum
    // frontend loads the list again with days bounded in the browser's timezone.
    private const TZ = 'UTC';
    private const FORMAT = 'Y-m-d';
    private const INSTANT = 'Y-m-d\\TH:i:s\\Z';

    // Days whose bounds stay within four-digit years in any timezone.
    private const FIRST_DAY = '1000-01-01';
    private const LAST_DAY = '9998-12-31';

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $params = $request->getQueryParams();

        if (!$this->isDiscussionListPath($request)) {
            return $handler->handle($request);
        }

        if (!$this->shouldApplyDateFilter($params)) {
            return $handler->handle($request);
        }

        $dateKey = $params['date'] ?? null;

        $createdValue = $this->createdValueFromDateKey($dateKey, $params);

        Arr::pull($params, 'date');
        Arr::pull($params, 'start');
        Arr::pull($params, 'end');

        if (!$createdValue) {
            return $handler->handle($request->withQueryParams($params));
        }

        $params = $this->applyCreatedToFilter($params, $createdValue);

        return $handler->handle($request->withQueryParams($params));
    }

    private function shouldApplyDateFilter(array $params): bool
    {
        return is_string($params['date'] ?? null) && $params['date'] !== '' && !isset($params['filter']['createdRange']);
    }

    private function createdValueFromDateKey(?string $dateKey, array $params): ?string
    {
        if (!is_string($dateKey) || $dateKey === '') {
            return null;
        }

        if ($dateKey === 'custom') {
            return $this->customRangeValue($params);
        }

        $now = CarbonImmutable::now(self::TZ)->startOfDay();

        $ranges = [
            'today'         => fn (CarbonImmutable $n) => [$n, $n->addDay()],
            'yesterday'     => fn (CarbonImmutable $n) => [$n->subDay(), $n],
            'past-7-days'   => fn (CarbonImmutable $n) => [$n->subDays(6), $n->addDay()],
            'past-30-days'  => fn (CarbonImmutable $n) => [$n->subDays(29), $n->addDay()],
            'past-365-days' => fn (CarbonImmutable $n) => [$n->subDays(364), $n->addDay()],
        ];

        if (!isset($ranges[$dateKey])) {
            return null;
        }

        [$start, $endExclusive] = $ranges[$dateKey]($now);

        return $this->rangeValue($start, $endExclusive);
    }

    private function rangeValue(CarbonImmutable $start, CarbonImmutable $endExclusive): string
    {
        return $start->utc()->format(self::INSTANT).'..'.$endExclusive->utc()->format(self::INSTANT);
    }

    private function applyCreatedToFilter(array $params, string $createdValue): array
    {
        $filter = is_array($params['filter'] ?? null) ? $params['filter'] : [];

        // The selected range replaces a typed `created:`, as in the frontend.
        unset($filter['created']);

        $params['filter'] = array_merge($filter, [
            'createdRange' => $createdValue,
        ]);

        return $params;
    }

    private function customRangeValue(array $params): ?string
    {
        $startRaw = $params['start'] ?? null;
        $endRaw = $params['end'] ?? null;

        if (!is_string($startRaw) || !is_string($endRaw)) {
            return null;
        }

        $start = $this->parseDate($startRaw);
        $end = $this->parseDate($endRaw);

        if (!$start || !$end) {
            return null;
        }

        if ($end->lessThan($start)) {
            return null;
        }

        return $this->rangeValue($start, $end->addDay());
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat(self::FORMAT, $value, self::TZ);
        } catch (\Throwable) {
            return null;
        }

        if (!$date) {
            return null;
        }

        if ($date->format(self::FORMAT) !== $value || $value < self::FIRST_DAY || $value > self::LAST_DAY) {
            return null;
        }

        return $date->startOfDay();
    }

    private function isDiscussionListPath(ServerRequestInterface $request): bool
    {
        $path = $request->getAttribute('originalUri')->getPath();

        // Check for the 'index' route (showing all discussions)
        $settings = resolve(SettingsRepositoryInterface::class);
        $defaultRoute = $settings->get('default_route');

        if ($defaultRoute === '/all') {
            if ($path === '/') {
                return true;
            }
        } elseif ($path === '/all') {
            return true;
        }

        // Check for the 'tag' route (tag page)
        if (substr($path, 0, 2) === '/t') {
            return true;
        }

        return false;
    }
}
