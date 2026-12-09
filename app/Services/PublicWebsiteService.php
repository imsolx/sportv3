<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PublicWebsiteRepository;

final class PublicWebsiteService
{
    public function __construct(private PublicWebsiteRepository $website) {}

    public function getHomePage(): array
    {
        return [
            'banners' => $this->website->listBanners(8),
            'about' => $this->website->findPublishedPage('about'),
            'heritage' => $this->website->findPublishedPage('heritage'),
            'sports' => $this->website->listActiveSports(),
            'tournaments' => $this->website->listActiveTournaments(),
            'posts' => $this->website->listLatestPosts(),
        ];
    }
}
