<?php

namespace App\Livewire\Admin\Categories;

use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Categories of the catalog on one screen: create, rename, hide and remove.
 * A category with products is hidden instead of removed, so no product is
 * left without one. Every action checks the permission again.
 */
class CategoryManager extends Component
{
    use ForgetsErrorsOfEditedFields;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $notice = '';

    public string $problem = '';

    public function mount(): void
    {
        Gate::authorize('access-admin');
    }

    public function edit(int $categoryId): void
    {
        Gate::authorize('access-admin');

        $category = Category::query()->findOrFail($categoryId);

        $this->startOver();
        $this->editingId = $category->id;
        $this->name = $category->name;
    }

    public function startOver(): void
    {
        $this->reset('editingId', 'name', 'notice', 'problem');
        $this->resetErrorBag();
    }

    public function save(): void
    {
        Gate::authorize('access-admin');

        $this->reset('notice', 'problem');
        $this->name = trim($this->name);

        $this->validate(
            ['name' => ['required', 'string', 'max:255',
                Rule::unique('categories', 'name')->ignore($this->editingId)->whereNull('deleted_at')]],
            attributes: ['name' => 'nome'],
        );

        $category = $this->editingId === null ? new Category : Category::query()->findOrFail($this->editingId);
        $category->fill(['name' => $this->name])->save();

        $done = $this->editingId === null ? "Categoria \"{$category->name}\" criada." : "Categoria \"{$category->name}\" atualizada.";
        $this->startOver();
        $this->notice = $done;
    }

    public function toggleActive(int $categoryId): void
    {
        Gate::authorize('access-admin');

        $category = Category::query()->findOrFail($categoryId);
        $category->update(['is_active' => ! $category->is_active]);

        $this->problem = '';
        $this->notice = $category->is_active
            ? "Categoria \"{$category->name}\" visível na loja."
            : "Categoria \"{$category->name}\" escondida. Os produtos dela também saem da loja.";
    }

    public function delete(int $categoryId): void
    {
        Gate::authorize('access-admin');

        $category = Category::query()->findOrFail($categoryId);

        if ($category->products()->withTrashed()->exists()) {
            $this->notice = '';
            $this->problem = "\"{$category->name}\" tem produtos (os removidos também contam) e não pode ser removida. Para tirá-la da loja, use Esconder.";

            return;
        }

        $category->delete();

        $this->startOver();
        $this->notice = "Categoria \"{$category->name}\" removida.";
    }

    public function render(): View
    {
        return view('livewire.admin.categories.category-manager', [
            'categories' => Category::query()->withCount(['products', 'products as all_products_count' => fn ($query) => $query->withTrashed()])->orderBy('name')->get(),
        ]);
    }
}
