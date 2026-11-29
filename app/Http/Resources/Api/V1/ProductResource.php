<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Prices travel in cents (exact) together with the formatted value, so
 * clients never need floating point to compute totals.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'sku' => $this->sku,
            'description' => $this->description,
            'price' => $this->unitPrice()->toArray(),
            'stock' => $this->stock,
            'in_stock' => $this->isInStock(),
            'image_url' => $this->image_url,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'url' => route('site.product', $this->slug),
        ];
    }
}
