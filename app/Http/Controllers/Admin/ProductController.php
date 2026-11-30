<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\MediaService;
use App\Services\ProductBarcodeService;
use App\Services\ProductSkuGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends Controller
{
    public function __construct(
        private MediaService $mediaService,
        private ProductSkuGenerator $skuGenerator,
        private ProductBarcodeService $barcodeService,
    ) {}

    public function index(Request $request): View
    {
        $products = Product::with(['category', 'thumbnail', 'images'])
            // Grouped, so a search keeps the low-stock filter
            ->when($request->q, fn ($q, $term) => $q->where(fn ($w) => $w->where('name_en', 'like', "%{$term}%")->orWhere('name_ar', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%")))
            ->when($request->low_stock, fn ($q) => $q->where('stock_quantity', '<', 50))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.products.index', compact('products'));
    }

    public function create(): View
    {
        return view('admin.products.form', [
            'product' => new Product,
            'categories' => Category::where('is_active', true)->orderBy('name_ar')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        
        // Handle main image upload
        if ($request->hasFile('image')) {
            $imagePath = $this->mediaService->upload($request->file('image'), 'products');
            if (! $imagePath) {
                return back()->withErrors(['image' => __('admin.banners.upload_failed')])->withInput();
            }
            $data['image_path'] = $imagePath;
        }

        $files = array_values($request->file('images', []) ?? []);

        $thumbnailIndex = (int) $request->input('thumbnail_index', 0);
        if ($thumbnailIndex < 0 || $thumbnailIndex >= count($files)) {
            $thumbnailIndex = 0;
        }

        DB::transaction(function () use ($request, $data, $files, $thumbnailIndex) {
            if (empty($data['sku'])) {
                $colorName = collect($request->input('colors', []))
                    ->pluck('name')
                    ->map(fn ($n) => trim((string) $n))
                    ->first(fn ($n) => $n !== '');

                $data['sku'] = $this->skuGenerator->makeFromProductData(
                    $data['name_en'],
                    $colorName,
                    Category::find($data['category_id']),
                );
            }

            if (empty($data['catalog_code'])) {
                $data['catalog_code'] = $data['sku'];
            }

            $product = Product::create($data);

            foreach ($files as $i => $file) {
                $path = $file->store('products/'.$product->id, 'public');
                $isThumb = $i === $thumbnailIndex;

                ProductImage::create([
                    'product_id' => $product->id,
                    'path' => $path,
                    'is_thumbnail' => $isThumb,
                    'sort_order' => $i,
                ]);

                if ($isThumb && empty($product->image_path)) {
                    $product->update(['image_path' => $path]);
                }
            }

            $this->syncColorsAndOptions($product, $request);
        });

        return redirect()->route('admin.products.index')->with('success', __('admin.commerce.product_saved'));
    }

    public function edit(Product $product): View
    {
        $product->load(['images', 'colors', 'options']);

        return view('admin.products.form', [
            'product' => $product,
            'categories' => Category::where('is_active', true)->orderBy('name_ar')->get(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);

        $oldMainPath = $product->image_path;
        $deleteMain = $request->boolean('delete_image');
        $newMainPath = null;

        // Upload the replacement main image first; the old file is only removed once the save succeeds
        if ($request->hasFile('image')) {
            $newMainPath = $this->mediaService->upload($request->file('image'), 'products');
            if (! $newMainPath) {
                return back()->withErrors(['image' => __('admin.banners.upload_failed')])->withInput();
            }
            $data['image_path'] = $newMainPath;
        } elseif ($deleteMain) {
            $data['image_path'] = null;
        }

        $newFiles = array_values($request->file('images', []) ?? []);
        $removeIds = collect($request->input('remove_images', []))->map(fn ($id) => (int) $id)->all();

        $thumbnailSource = $request->input('thumbnail_source', 'existing'); // existing|new
        $thumbnailExistingId = $request->integer('thumbnail_existing_id') ?: null;
        $thumbnailNewIndex = (int) $request->input('thumbnail_index', 0);

        $filesToDelete = [];

        DB::transaction(function () use ($request, $product, $data, $newFiles, $removeIds, $thumbnailSource, $thumbnailExistingId, $thumbnailNewIndex, $newMainPath, $deleteMain, &$filesToDelete, $oldMainPath) {
            $currentThumbId = $product->images()->where('is_thumbnail', true)->value('id');
            $removedPaths = [];

            if ($removeIds) {
                foreach ($product->images()->whereIn('id', $removeIds)->get() as $img) {
                    $removedPaths[] = $img->path;
                    $filesToDelete[] = $img->path;
                    $img->delete();
                }
            }

            $created = [];
            foreach ($newFiles as $i => $file) {
                $path = $file->store('products/'.$product->id, 'public');
                $created[] = ProductImage::create([
                    'product_id' => $product->id,
                    'path' => $path,
                    'is_thumbnail' => false,
                    'sort_order' => 1000 + $i,
                ]);
            }

            // The gallery picture the editor chose as the cover, if any
            $picked = null;
            if ($thumbnailSource === 'new' && isset($created[$thumbnailNewIndex])) {
                $picked = $created[$thumbnailNewIndex];
            } elseif ($thumbnailSource === 'existing' && $thumbnailExistingId && $thumbnailExistingId !== $currentThumbId) {
                $picked = $product->images()->where('id', $thumbnailExistingId)->first();
            }

            $mainPath = array_key_exists('image_path', $data) ? $data['image_path'] : $oldMainPath;

            if ($newMainPath || $deleteMain) {
                // An explicit main image upload / removal decides the cover by itself
                if ($deleteMain && ! $newMainPath) {
                    $mainPath = null;
                }
            } elseif ($picked) {
                $mainPath = $picked->path;
            }

            // The cover must never point at a file that was just removed
            if ($mainPath && in_array($mainPath, $removedPaths, true)) {
                $mainPath = null;
            }

            if (! $mainPath) {
                $fallback = $picked ?? $product->images()->orderBy('sort_order')->orderBy('id')->first();
                $mainPath = $fallback?->path;
            }

            $data['image_path'] = $mainPath;
            $product->update($data);

            $product->images()->update(['is_thumbnail' => false]);
            if ($mainPath) {
                $product->images()->where('path', $mainPath)->limit(1)->update(['is_thumbnail' => true]);
            }

            if ($oldMainPath && $oldMainPath !== $mainPath) {
                $filesToDelete[] = $oldMainPath;
            }

            $this->syncColorsAndOptions($product, $request);
        });

        // Delete old files only after the save, and never one that a gallery picture or the cover still uses
        foreach (array_unique($filesToDelete) as $file) {
            $stillUsed = $product->images()->where('path', $file)->exists() || $product->fresh()->image_path === $file;
            if (! $stillUsed) {
                $this->mediaService->delete($file);
            }
        }

        return redirect()->route('admin.products.index')->with('success', __('admin.commerce.product_saved'));
    }

    public function suggestSku(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:100'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
        ]);

        $sku = $this->skuGenerator->makeFromProductData(
            $data['name_en'],
            $data['color'] ?? null,
            null,
            isset($data['product_id']) ? (int) $data['product_id'] : null,
        );

        return response()->json([
            'sku' => $sku,
            'catalog_code' => $sku,
        ]);
    }

    public function barcodePreview(Request $request): Response
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
        ]);

        $png = $this->barcodeService->png($data['code']);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function barcode(Request $request, Product $product): Response
    {
        $png = $this->barcodeService->pngForProduct($product);
        $filename = ($product->sku ?: 'barcode').'.png';
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=60',
        ]);
    }

    public function exportBarcodes(): BinaryFileResponse
    {
        $zipPath = $this->barcodeService->exportAllZip();

        return response()->download(
            $zipPath,
            'maqam-product-barcodes-'.now()->format('Ymd').'.zip'
        )->deleteFileAfterSend(true);
    }

    public function destroy(Product $product): RedirectResponse
    {
        // Deleting a sold product would delete its lines from past orders: hide it instead
        if (\App\Models\OrderItem::where('product_id', $product->id)->exists()) {
            return back()->with('error', __('admin.delete_blocked.product'));
        }

        // Delete main image
        if ($product->image_path) {
            $this->mediaService->delete($product->image_path);
        }
        
        foreach ($product->images as $img) {
            Storage::disk('public')->delete($img->path);
        }
        $product->delete();

        return redirect()->route('admin.products.index')->with('success', __('admin.success'));
    }

    protected function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name_en' => ['required', 'string', 'max:255'],
            'name_ar' => ['required', 'string', 'max:255'],
            'description_en' => ['nullable', 'string'],
            'description_ar' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'sku' => ['nullable', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($product?->id)],
            'production_code' => ['nullable', 'string', 'max:50', Rule::unique('products', 'production_code')->ignore($product?->id)],
            'system_code' => ['nullable', 'integer', 'min:0'],
            'catalog_code' => ['nullable', 'string', 'max:100'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'dimensions' => ['nullable', 'string', 'max:100'],
            'image' => ['nullable', 'image', 'max:5120'], // 5MB max
            'is_active' => ['nullable', 'boolean'],
            'images' => ['nullable', 'array'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'thumbnail_index' => ['nullable', 'integer', 'min:0'],
            'thumbnail_source' => ['nullable', 'in:existing,new'],
            'thumbnail_existing_id' => ['nullable', 'integer'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
            'colors' => ['nullable', 'array'],
            'colors.*.name' => ['nullable', 'string', 'max:100'],
            'colors.*.hex' => ['nullable', 'string', 'max:7'],
            'options' => ['nullable', 'array'],
            'options.*.name' => ['nullable', 'string', 'max:100'],
            'options.*.value' => ['nullable', 'string', 'max:255'],
            'options.*.price' => ['nullable', 'numeric', 'min:0'],
        ]);

        // Checkbox not present in the request means unchecked, so boolean() must not fall back to true here
        $data['is_active'] = $request->boolean('is_active');
        unset(
            $data['image'],
            $data['images'],
            $data['thumbnail_index'],
            $data['thumbnail_source'],
            $data['thumbnail_existing_id'],
            $data['remove_images'],
            $data['colors'],
            $data['options'],
        );

        return $data;
    }

    protected function syncColorsAndOptions(Product $product, Request $request): void
    {
        $product->colors()->delete();

        $colorSort = 0;
        foreach ($request->input('colors', []) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $hex = trim((string) ($row['hex'] ?? ''));
            if ($hex !== '' && ! str_starts_with($hex, '#')) {
                $hex = '#'.$hex;
            }

            $product->colors()->create([
                'name' => $name,
                'hex' => $hex !== '' ? strtoupper($hex) : null,
                'sort_order' => $colorSort++,
            ]);
        }

        // Options are updated in place, matched by name and value: recreating them would cut the
        // link from carts holding them, and checkout would then charge the base price
        $existing = $product->options()->get()->keyBy(fn ($option) => $option->name."\0".$option->value);
        $kept = [];
        $optionSort = 0;

        foreach ($request->input('options', []) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            if ($name === '' || $value === '') {
                continue;
            }

            $price = isset($row['price']) && $row['price'] !== '' && is_numeric($row['price'])
                ? (float) $row['price']
                : null;

            $attributes = ['name' => $name, 'value' => $value, 'price' => $price, 'sort_order' => $optionSort++];
            $option = $existing->get($name."\0".$value);

            if ($option && ! in_array($option->id, $kept, true)) {
                $option->update($attributes);
            } else {
                $option = $product->options()->create($attributes);
            }

            $kept[] = $option->id;
        }

        $product->options()->whereNotIn('id', $kept)->delete();
    }

    public function export()
    {
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\ProductsExport, 'products-'.now()->format('Y-m-d').'.xlsx');
    }
}
