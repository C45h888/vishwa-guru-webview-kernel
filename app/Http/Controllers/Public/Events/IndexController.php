<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Events;

use App\Cms\Services\PublicMediaPresentationService;
use App\Events\Contracts\EventsQueryContract;
use App\Seo\Contracts\SeoMetaContract;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Browse page for temple events.
 *
 * The surface is DB-driven and event banners are resolved through the
 * public media presentation service.
 */
final class IndexController
{
    public function __invoke(
        Request $request,
        EventsQueryContract $events,
        PublicMediaPresentationService $media,
        SeoMetaContract $seo,
    ): Response {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = 12;
        $upcomingLimit = 12;

        $upcoming = $media->enrichMany(array_map(
            static fn ($dto) => $dto->toArray(),
            $events->listUpcoming($upcomingLimit),
        ), 'banner_file_id', 'banner_image');

        $pastResult = $events->listPast($page, $perPage);
        $past = $media->enrichMany(array_map(
            static fn ($dto) => $dto->toArray(),
            $pastResult->items,
        ), 'banner_file_id', 'banner_image');

        return Inertia::render('events/Index', [
            'upcoming' => $upcoming,
            'past' => $past,
            'pagination' => [
                'page' => $pastResult->page,
                'per_page' => $pastResult->perPage,
                'total' => $pastResult->total,
                'has_more' => $pastResult->hasMore,
            ],
            'appName' => config('app.name', 'Temple Trust'),
            'appUrl' => config('app.url'),
            'seo' => $seo->forPage(
                title: 'Events',
                description: 'Upcoming poojas, festivals, and gatherings at the trust, plus past celebrations.',
            ),
        ]);
    }
}
