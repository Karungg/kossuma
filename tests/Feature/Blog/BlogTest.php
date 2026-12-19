<?php

use Inertia\Testing\AssertableInertia as Assert;

test('blog index page renders categories and articles from BlogService', function () {
    $this->get(route('blog'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('blog/index')
            ->has('categories', 5)
            ->has('articles', 7)
            ->where('articles.0.slug', 'rahasia-ayam-ungkep-lengkuas-khas-bogor'));
});

test('blog show page renders article detail and excludes current article from related list', function () {
    $slug = 'rahasia-ayam-ungkep-lengkuas-khas-bogor';

    $this->get(route('blog.show', ['slug' => $slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('blog/show')
            ->where('article.slug', $slug)
            ->has('article.sections')
            ->has('relatedArticles', 3)
            ->where('relatedArticles.0.slug', fn (string $relatedSlug): bool => $relatedSlug !== $slug)
            ->where('relatedArticles.1.slug', fn (string $relatedSlug): bool => $relatedSlug !== $slug)
            ->where('relatedArticles.2.slug', fn (string $relatedSlug): bool => $relatedSlug !== $slug));
});

test('blog show page returns 404 for unknown slug', function () {
    $this->get(route('blog.show', ['slug' => 'artikel-tidak-ditemukan']))
        ->assertNotFound();
});
