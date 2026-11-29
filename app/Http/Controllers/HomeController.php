<?php

namespace App\Http\Controllers;

use App\Enums\ProductSort;
use App\Models\Product;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public const FEATURED_LIMIT = 8;

    /**
     * Home page with the newest products that are visible in the storefront.
     */
    public function __invoke(): View
    {
        $products = Product::query()
            ->active()
            ->with('category')
            ->sortedBy(ProductSort::Newest)
            ->limit(self::FEATURED_LIMIT)
            ->get();

        return view('site.principal', ['products' => $products]);
    }
}
