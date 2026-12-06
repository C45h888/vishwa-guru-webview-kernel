<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Campaigns;

use App\Campaigns\Contracts\CampaignsQueryContract;
use App\Cms\Services\PublicMediaPresentationService;
use App\Seo\Contracts\SeoMetaContract;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class IndexController
{
    private const ALLOWED_SORTS = ['featured', 'newest', 'ending'];

    public function __invoke(
        Request $request,
        CampaignsQueryContract $campaigns,
        PublicMediaPresentationService $media,
        SeoMetaContract $seo,
    ): Response {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = 12;

        $currentCategory = $this->normaliseCategory($request->query('category'));
        $currentSort = $this->normaliseSort($request->query('sort'));

        $paged = $campaigns->listDisplayable($page, $perPage);

        $enriched = $media->enrichMany(
            array_map(static fn ($dto) => $dto->toArray(), $paged->items),
            'cover_image_file_id',
            'cover_image',
        );

        $enriched = $this->enrichWithProgress($campaigns, $enriched, $currentSort);
        $categories = $this->resolveCategories($campaigns);

        return Inertia::render('campaigns/Index', [
            'campaigns' => $enriched,
            'pagination' => [
                'page' => $paged->page,
                'per_page' => $paged->perPage,
                'total' => $paged->total,
                'has_more' => $paged->hasMore,
            ],
            'categories' => $categories,
            'totalCampaigns' => $paged->total,
            'currentCategory' => $currentCategory,
            'currentSort' => $currentSort,
            'appName' => config('app.name', 'Temple Trust'),
            'appUrl' => config('app.url'),
            'seo' => $seo->forPage(
                title: 'Campaigns',
                description: 'Browse donation campaigns — the pooled fund for daily school support and the staged campus programme.',
            ),
        ]);
    }

    private function enrichWithProgress(
        CampaignsQueryContract $campaigns,
        array $items,
        string $sort,
    ): array {
        $now = Carbon::now()->getTimestamp();
        $out = [];

        foreach ($items as $item) {
            $id = is_string($item['id'] ?? null) ? $item['id'] : null;
            $raised = null;
            $donorCount = null;

            if ($id !== null) {
                $progress = $campaigns->progressFor($id);
                $raised = 0;
                foreach ($progress as $row) {
                    $raised += (int) ($row->raisedAmountMinor ?? 0);
                    $donorCount = ($donorCount ?? 0) + (int) ($row->distinctDonorCount ?? 0);
                }
            }

            $daysRemaining = null;
            if (is_string($item['ends_at'] ?? null)) {
                $ts = Carbon::parse($item['ends_at'])->getTimestamp();
                $daysRemaining = (int) ceil(($ts - $now) / 86400);
            }

            $item['raised_amount_minor'] = $raised;
            $item['donor_count'] = $donorCount;
            $item['days_remaining'] = $daysRemaining;
            $out[] = $item;
        }

        return $out;
    }

    private function resolveCategories(CampaignsQueryContract $campaigns): array
    {
        $paged = $campaigns->listDisplayable(1, 100);
        $seen = [];

        foreach ($paged->items as $dto) {
            $category = $dto->category;
            if (is_string($category) && $category !== '' && ! isset($seen[$category])) {
                $seen[$category] = true;
            }
        }

        return array_keys($seen);
    }

    private function normaliseCategory(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        return preg_match('/^[a-z0-9_-]{1,32}$/', $value) === 1 ? $value : null;
    }

    private function normaliseSort(mixed $raw): string
    {
        if (! is_string($raw)) {
            return 'featured';
        }

        return in_array($raw, self::ALLOWED_SORTS, true) ? $raw : 'featured';
    }
}
