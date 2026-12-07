<?php

namespace App\Http\Controllers\Home;

use App\Contracts\Product\ProductServiceInterface;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __construct(
        public readonly ProductServiceInterface $productService,
    ) {}

    public function index(Request $request): Response
    {
        $category = trim((string) $request->query('category', 'all'));
        $search = trim((string) $request->query('search', ''));
        $availability = trim((string) $request->query('availability', 'all'));
        $sort = trim((string) $request->query('sort', 'popular'));
        $minPrice = $request->query('min_price');
        $maxPrice = $request->query('max_price');
        $bestSeller = $request->boolean('best_seller');
        $onDiscount = $request->boolean('on_discount');
        $page = max(1, (int) $request->query('page', 1));

        $allowedAvailabilities = ['all', 'ready', 'preorder'];
        $resolvedAvailability = in_array($availability, $allowedAvailabilities, true) ? $availability : 'all';

        $allowedSorts = ['popular', 'newest', 'price_asc', 'price_desc', 'rating'];
        $resolvedSort = in_array($sort, $allowedSorts, true) ? $sort : 'popular';

        $resolvedMinPrice = is_numeric($minPrice) && (int) $minPrice >= 0 ? (int) $minPrice : null;
        $resolvedMaxPrice = is_numeric($maxPrice) && (int) $maxPrice >= 0 ? (int) $maxPrice : null;

        return Inertia::render('home/index', [
            'categories' => $this->productService->getStorefrontCategories(),
            'catalog' => $this->productService->getStorefrontCatalog(
                filters: [
                    'category' => $category,
                    'search' => $search,
                    'availability' => $resolvedAvailability,
                    'min_price' => $resolvedMinPrice,
                    'max_price' => $resolvedMaxPrice,
                    'best_seller' => $bestSeller,
                    'on_discount' => $onDiscount,
                    'sort' => $resolvedSort,
                ],
                page: $page,
                perPage: 18,
            ),
            'filters' => [
                'category' => $category !== '' ? $category : 'all',
                'search' => $search,
                'availability' => $resolvedAvailability,
                'min_price' => $resolvedMinPrice !== null ? (string) $resolvedMinPrice : '',
                'max_price' => $resolvedMaxPrice !== null ? (string) $resolvedMaxPrice : '',
                'best_seller' => $bestSeller,
                'on_discount' => $onDiscount,
                'sort' => $resolvedSort,
            ],
            'hasAnyProducts' => $this->productService->hasActiveStorefrontProducts(),
        ]);
    }
}
