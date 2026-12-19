<form wire:submit="save" class="admin-form" novalidate>
    <label>
        Nome
        <input type="text" wire:model="form.name" @error('form.name') aria-invalid="true" aria-describedby="product-name-error" @enderror maxlength="255" required>
    </label>
    @error('form.name') <p class="form-error" id="product-name-error">{{ $message }}</p> @enderror

    <label>
        Categoria
        <select wire:model="form.categoryId" @error('form.categoryId') aria-invalid="true" aria-describedby="product-category-error" @enderror required>
            <option value="">Selecione…</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}">
                    {{ $category->name }}@unless ($category->is_active) (inativa)@endunless
                </option>
            @endforeach
        </select>
    </label>
    @if ($categories->isEmpty())
        <p>Nenhuma categoria ainda. <a href="{{ route('admin.categories.index') }}">Crie a primeira</a> para cadastrar produtos.</p>
    @endif
    @error('form.categoryId') <p class="form-error" id="product-category-error">{{ $message }}</p> @enderror

    <div class="admin-form-row">
        <label>
            SKU
            <input type="text" wire:model="form.sku" @error('form.sku') aria-invalid="true" aria-describedby="product-sku-error" @enderror maxlength="64" required>
        </label>

        <label>
            Preço (R$)
            <input type="text" inputmode="decimal" wire:model="form.price" @error('form.price') aria-invalid="true" aria-describedby="product-price-error" @enderror placeholder="1.299,90" required>
        </label>

        <label>
            Estoque
            <input type="number" min="0" step="1" wire:model="form.stock" @error('form.stock') aria-invalid="true" aria-describedby="product-stock-error" @enderror required>
        </label>
    </div>
    @error('form.sku') <p class="form-error" id="product-sku-error">{{ $message }}</p> @enderror
    @error('form.price') <p class="form-error" id="product-price-error">{{ $message }}</p> @enderror
    @error('form.stock') <p class="form-error" id="product-stock-error">{{ $message }}</p> @enderror

    <label>
        Descrição
        <textarea wire:model="form.description" @error('form.description') aria-invalid="true" aria-describedby="product-description-error" @enderror rows="5" maxlength="5000"></textarea>
    </label>
    @error('form.description') <p class="form-error" id="product-description-error">{{ $message }}</p> @enderror

    <label>
        Imagem (JPG, PNG ou WebP, até 2 MB)
        <input type="file" wire:model="form.image" @error('form.image') aria-invalid="true" aria-describedby="product-image-error" @enderror accept="image/jpeg,image/png,image/webp">
    </label>
    <p wire:loading wire:target="form.image">Enviando imagem…</p>
    @error('form.image') <p class="form-error" id="product-image-error">{{ $message }}</p> @enderror

    @if ($form->product?->image_path)
        <figure class="admin-current-image">
            <img src="{{ $form->product->image_url }}" alt="Imagem atual de {{ $form->product->name }}" width="160">
            <figcaption>Imagem atual — envie outra para substituir.</figcaption>
        </figure>
    @endif

    <label class="checkbox">
        <input type="checkbox" wire:model="form.isActive">
        Visível na loja
    </label>

    <div class="admin-form-actions">
        <button type="submit" wire:loading.attr="disabled">Salvar</button>
        <a href="{{ route('admin.products.index') }}">Cancelar</a>
    </div>
</form>
