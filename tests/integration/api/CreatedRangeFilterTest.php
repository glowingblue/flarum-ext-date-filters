<?php

/*
 * This file is part of glowingblue/date-filters.
 *
 * Copyright (c) Glowing Blue AG.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace GlowingBlue\DateFilters\Tests\integration\api;

use Flarum\Discussion\Discussion;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class CreatedRangeFilterTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'flarum-sticky', 'flarum-subscriptions', 'glowingblue-date-filters');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
            ],
            Tag::class => [
                ['id' => 1, 'name' => 'General', 'slug' => 'general', 'position' => 0],
                ['id' => 2, 'name' => 'Hidden', 'slug' => 'hidden', 'position' => 1, 'is_hidden' => true],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Late on the 18th in UTC, the 19th in Berlin', 'created_at' => '2026-12-18 23:30:00', 'last_posted_at' => '2026-12-18 23:30:00', 'user_id' => 1, 'comment_count' => 1],
                ['id' => 2, 'title' => 'Midday on the 19th', 'created_at' => '2026-12-19 12:00:00', 'last_posted_at' => '2026-12-19 12:00:00', 'user_id' => 1, 'comment_count' => 1],
                ['id' => 3, 'title' => 'Late on the 19th in UTC, the 20th in Berlin', 'created_at' => '2026-12-19 23:30:00', 'last_posted_at' => '2026-12-19 23:30:00', 'user_id' => 1, 'comment_count' => 1],
                ['id' => 4, 'title' => 'Sticky, earlier on the 19th', 'created_at' => '2026-12-19 06:00:00', 'last_posted_at' => '2026-12-19 06:00:00', 'user_id' => 1, 'comment_count' => 1, 'is_sticky' => true],
                ['id' => 5, 'title' => 'In a hidden tag', 'created_at' => '2026-12-19 13:00:00', 'last_posted_at' => '2026-12-19 13:00:00', 'user_id' => 1, 'comment_count' => 1],
                ['id' => 6, 'title' => 'Ignored by the member', 'created_at' => '2026-12-19 14:00:00', 'last_posted_at' => '2026-12-19 14:00:00', 'user_id' => 1, 'comment_count' => 1],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
                ['discussion_id' => 2, 'tag_id' => 1],
                ['discussion_id' => 3, 'tag_id' => 1],
                ['discussion_id' => 4, 'tag_id' => 1],
                ['discussion_id' => 5, 'tag_id' => 2],
                ['discussion_id' => 6, 'tag_id' => 1],
            ],
            'discussion_user' => [
                ['discussion_id' => 6, 'user_id' => 2, 'subscription' => 'ignore'],
            ],
        ]);
    }

    public static function rangeProvider(): array
    {
        return [
            'a UTC day'                            => ['2026-12-19T00:00:00Z..2026-12-20T00:00:00Z', [2, 3, 4, 6]],
            'the same day in Berlin (UTC+1)'       => ['2026-12-18T23:00:00Z..2026-12-19T23:00:00Z', [1, 2, 4, 6]],
            'the same day with an offset'          => ['2026-12-19T00:00:00+01:00..2026-12-20T00:00:00+01:00', [1, 2, 4, 6]],
            'the end is left out'                  => ['2026-12-19T12:00:00Z..2026-12-19T23:30:00Z', [2, 6]],
            'the start is kept'                    => ['2026-12-19T23:30:00Z..2026-12-20T00:00:00Z', [3]],
        ];
    }

    #[Test]
    #[DataProvider('rangeProvider')]
    public function filters_discussions_by_instants(string $range, array $expected): void
    {
        $this->assertSame($expected, $this->discussionIds(['filter' => ['createdRange' => $range]]));
    }

    #[Test]
    public function negated_range_leaves_the_range_out(): void
    {
        $this->assertSame([1, 3], $this->discussionIds(['filter' => ['-createdRange' => '2026-12-19T00:00:00Z..2026-12-19T23:00:00Z']]));
    }

    public static function invalidRangeProvider(): array
    {
        return [
            'days, not instants'       => ['2026-12-19..2026-12-20'],
            'no timezone'              => ['2026-12-19T00:00:00..2026-12-20T00:00:00'],
            'end before start'         => ['2026-12-20T00:00:00Z..2026-12-19T00:00:00Z'],
            'empty range'              => ['2026-12-19T00:00:00Z..2026-12-19T00:00:00Z'],
            'not a date'               => ['yesterday..today'],
            'impossible date'          => ['2026-02-31T00:00:00Z..2026-04-01T00:00:00Z'],
            'fractional seconds'       => ['2026-12-19T00:00:00.5Z..2026-12-20T00:00:00Z'],
            'offset minutes over 59'   => ['2026-12-19T00:00:00+01:75..2026-12-20T00:00:00Z'],
            'year 0'                   => ['0000-01-01T00:00:00Z..2026-01-01T00:00:00Z'],
            'offset into year 0'       => ['0001-01-01T00:00:00+01:00..2026-01-01T00:00:00Z'],
            'five-digit year'          => ['2026-01-01T00:00:00Z..9999-12-31T23:00:00-02:00'],
        ];
    }

    #[Test]
    #[DataProvider('invalidRangeProvider')]
    public function invalid_range_is_rejected(string $range): void
    {
        $response = $this->send(
            $this->request('GET', '/api/discussions', ['authenticatedAs' => 1])->withQueryParams(['filter' => ['createdRange' => $range]])
        );

        $this->assertEquals(422, $response->getStatusCode(), (string) $response->getBody());
    }

    #[Test]
    public function range_on_all_discussions_keeps_hidden_tags_and_ignored_discussions_out(): void
    {
        $this->assertSame(
            [2, 3, 4],
            $this->discussionIds(['filter' => ['createdRange' => '2026-12-19T00:00:00Z..2026-12-20T00:00:00Z']], 2)
        );
    }

    #[Test]
    public function range_on_all_discussions_pins_stickies(): void
    {
        $this->assertSame(
            [4, 3, 6, 2],
            $this->discussionIds(['filter' => ['createdRange' => '2026-12-19T00:00:00Z..2026-12-20T00:00:00Z']], 1, false)
        );
    }

    #[Test]
    public function range_on_a_tag_page_pins_stickies(): void
    {
        $ids = $this->discussionIds(['filter' => ['tag' => 'general', 'createdRange' => '2026-12-19T00:00:00Z..2026-12-20T00:00:00Z']], 1, false);

        $this->assertSame([4, 3, 6, 2], $ids);
    }

    /**
     * @return int[]
     */
    private function discussionIds(array $query, int $actorId = 1, bool $sort = true): array
    {
        $response = $this->send(
            $this->request('GET', '/api/discussions', ['authenticatedAs' => $actorId])->withQueryParams($query)
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        $ids = array_map(fn ($resource) => (int) $resource['id'], json_decode((string) $response->getBody(), true)['data']);

        if ($sort) {
            sort($ids);
        }

        return $ids;
    }
}
