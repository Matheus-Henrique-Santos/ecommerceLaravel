@foreach ($products as $product)
<article class="catalog-card">
    <a href="{{ route('site.product', $product->slug) }}">
        <img src="{{ $product->image_url }}" alt="">
        <h3>{{ $product->name }}</h3>
    </a>
    <p>{{ $product->category->name }}</p>
    <strong>{{ $product->formatted_price }}</strong>
    @unless ($product->isInStock())
        <span>Esgotado</span>
    @endunless
</article>
@endforeach
