<?php

namespace App\Http\Controllers\Blog;

use App\Contracts\Blog\BlogServiceInterface;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class BlogController extends Controller
{
    public function __construct(
        public readonly BlogServiceInterface $blogService,
    ) {}

    public function index(): Response
    {
        return Inertia::render('blog/index', [
            'categories' => $this->blogService->getCategories(),
            'articles' => $this->blogService->getAllArticles(),
        ]);
    }

    public function show(string $slug): Response
    {
        $article = $this->blogService->findBySlug($slug);

        abort_if($article === null, 404);

        return Inertia::render('blog/show', [
            'article' => $article,
            'relatedArticles' => $this->blogService->getRelatedArticles($slug, 3),
        ]);
    }
}
