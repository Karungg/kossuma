<?php

namespace App\Contracts\Blog;

interface BlogServiceInterface
{
    public function getCategories(): array;

    public function getAllArticles(): array;

    public function findBySlug(string $slug): ?array;

    public function getRelatedArticles(string $currentSlug, int $limit = 3): array;
}
