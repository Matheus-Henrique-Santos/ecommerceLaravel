<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ProductSort;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query string of GET /api/v1/products. Unlike the storefront, which falls
 * back to defaults on tampered URLs, the API rejects invalid values with 422
 * so client bugs surface early.
 */
class ListProductsRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 50;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'category' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort' => ['sometimes', Rule::enum(ProductSort::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function sort(): ProductSort
    {
        return ProductSort::from($this->validated('sort', ProductSort::Newest->value));
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', self::DEFAULT_PER_PAGE);
    }
}
