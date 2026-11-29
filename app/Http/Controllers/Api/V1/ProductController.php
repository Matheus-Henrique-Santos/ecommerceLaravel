<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListProductsRequest;
use App\Http\Resources\Api\V1\ProductResource;
use App\Models\Product;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only catalog. Uses the same scopes as the storefront, so a product
 * hidden from the site is hidden from the API too.
 */
class ProductController extends Controller
{
    public function index(ListProductsRequest $request): AnonymousResourceCollection
    {
        $category = (string) $request->validated('category');

        $products = Product::query()
            ->active()
            ->with('category')
            ->when($category !== '', fn ($query) => $query->inCategory($category))
            ->search($request->validated('search'))
            ->sortedBy($request->sort())
            ->paginate($request->perPage())
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function show(string $slug): ProductResource
    {
        $product = Product::query()
            ->active()
            ->with('category')
            ->where('slug', $slug)
            ->firstOrFail();

        return new ProductResource($product);
    }
}
