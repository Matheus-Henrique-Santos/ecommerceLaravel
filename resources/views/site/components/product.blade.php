@foreach ($products as $product)
<div class="product-box">
    <a class="product-description" href="{{ route('site.product', $product->slug) }}">
        <img src="{{ $product->image_url }}" alt="{{ $product->name }}">
        <h1>{{ $product->name }}</h1>
        <h3>{{ $product->category->name }}</h3>
        <span>{{ $product->formatted_price }}</span>
        @unless ($product->isInStock())
            <br>
            <span>Esgotado</span>
        @endunless
    </a>
</div>
@endforeach
