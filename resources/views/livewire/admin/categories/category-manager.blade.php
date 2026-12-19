<section class="admin-manager">
    @if ($notice !== '')
        <p class="admin-notice" role="status" tabindex="-1" wire:key="notice-{{ md5($notice) }}" x-data x-init="$el.focus()">{{ $notice }}</p>
    @endif

    <form wire:submit="save" class="admin-form" novalidate>
        <h2>{{ $editingId === null ? 'Nova categoria' : 'Renomear categoria' }}</h2>
        <label>
            Nome
            <input type="text" wire:model="name" wire:key="name-{{ $editingId ?? 'new' }}" @if ($editingId !== null) x-data x-init="$el.focus()" @endif maxlength="255" required @error('name') aria-invalid="true" aria-describedby="category-name-error" @enderror>
        </label>
        @error('name') <p class="form-error" id="category-name-error">{{ $message }}</p> @enderror
        <div class="admin-form-actions">
            <button type="submit" wire:loading.attr="disabled">Salvar</button>
            @if ($editingId !== null)
                <button type="button" class="cart-remove" wire:click="startOver">Desistir</button>
            @endif
        </div>
    </form>

    <div class="table-scroll">
    <table class="admin-table">
        <thead>
            <tr>
                <th scope="col">Categoria</th>
                <th scope="col">Produtos</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="sr-only">Ações</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($categories as $category)
                <tr wire:key="category-{{ $category->id }}">
                    <td>{{ $category->name }}</td>
                    <td>{{ $category->products_count }}</td>
                    <td><span @class(['admin-status', 'is-inactive' => ! $category->is_active])>{{ $category->is_active ? 'Visível' : 'Escondida' }}</span></td>
                    <td>
                        <div class="admin-actions">
                            <button type="button" wire:click="edit({{ $category->id }})" aria-label="Renomear {{ $category->name }}">Renomear</button>
                            <button type="button" wire:click="toggleActive({{ $category->id }})" aria-label="{{ $category->is_active ? 'Esconder' : 'Mostrar' }} {{ $category->name }}">{{ $category->is_active ? 'Esconder' : 'Mostrar' }}</button>
                            @if ($category->products_count === 0)
                                <button type="button" wire:click="delete({{ $category->id }})" wire:confirm="Remover a categoria &quot;{{ $category->name }}&quot;?" aria-label="Remover {{ $category->name }}">Remover</button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4">Nenhuma categoria ainda. Crie a primeira para poder cadastrar produtos.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</section>
